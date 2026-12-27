<?php

namespace Modules\Ecommerce\Http\Controllers;

use Digbly\Core\Admin\Http\Controllers\Admin\Concerns\AuthorizesAdmin;
use Digbly\Core\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Actions\ChangeOrderStatus;
use Modules\Ecommerce\Actions\MarkOrderPaid;
use Modules\Ecommerce\Actions\PlaceOrder;
use Modules\Ecommerce\Enums\OrderStatus;
use Modules\Ecommerce\Enums\PaymentStatus;
use Modules\Ecommerce\Enums\Permission;
use Modules\Ecommerce\Http\Requests\OrderRequest;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Models\Variant;
use Modules\Ecommerce\Payments\PaymentManager;
use Modules\Ecommerce\Support\CommerceException;
use Modules\Ecommerce\Support\Money;

class OrderController extends Controller
{
    use AuthorizesAdmin;

    public function __construct(
        protected PaymentManager $payments
    ) {}

    public function index(Request $request): View
    {
        $filters = [
            'search' => trim((string) $request->query('search')),
            'status' => OrderStatus::tryFrom((string) $request->query('status'))?->value,
            'payment_status' => PaymentStatus::tryFrom((string) $request->query('payment_status'))?->value,
        ];

        return view('ecommerce::orders.index', [
            'title' => __('ecommerce.orders.title'),
            'filters' => $filters,
            'orders' => Order::query()
                ->when($filters['search'] !== '', fn ($query) => $query->where(fn ($query) => $query
                    ->where('number', 'like', "%{$filters['search']}%")
                    ->orWhere('customer_name', 'like', "%{$filters['search']}%")
                    ->orWhere('customer_email', 'like', "%{$filters['search']}%")))
                ->when($filters['status'], fn ($query, $status) => $query->where('status', $status))
                ->when($filters['payment_status'], fn ($query, $status) => $query->where('payment_status', $status))
                ->latest()
                ->paginate(20)
                ->withQueryString(),
            'canCreate' => $this->allows($request, Permission::OrdersCreate->value),
        ]);
    }

    public function show(Request $request, Order $order): View
    {
        return view('ecommerce::orders.show', [
            'title' => __('ecommerce.orders.heading', ['number' => $order->number]),
            'order' => $order->load(['items', 'payments']),
            'canUpdate' => $this->allows($request, Permission::OrdersUpdate->value),
        ]);
    }

    public function create(): View
    {
        $variants = Variant::query()
            ->with('product.translations')
            ->where('is_active', true)
            ->where('stock', '>', 0)
            ->whereHas('product', fn ($query) => $query->published())
            ->orderBy('product_id')
            ->orderBy('position')
            ->limit(1000)
            ->get()
            ->map(fn (Variant $variant) => [
                'id' => $variant->id,
                'label' => trim($variant->product->displayName().' '.$variant->label())
                    .' — '.Money::format($variant->price)
                    .' ('.__('ecommerce.orders.in_stock', ['count' => $variant->stock]).')',
            ]);

        return view('ecommerce::orders.create', [
            'title' => __('ecommerce.orders.create'),
            'variants' => $variants,
            'customers' => config('auth.providers.users.model')::query()
                ->orderBy('name')
                ->limit(1000)
                ->get(['id', 'name', 'email']),
            'methods' => $this->payments->available(),
        ]);
    }

    public function store(OrderRequest $request, PlaceOrder $placeOrder): RedirectResponse
    {
        try {
            $order = $placeOrder->handle(
                $request->validated('user_id'),
                $request->lines(),
                $request->validated('payment_method_id'),
                $request->validated(),
                $request->validated('coupon_code')
            );
        } catch (CommerceException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.ecommerce.orders.show', $order)
            ->with('success', __('ecommerce.notices.created'));
    }

    public function status(Request $request, Order $order, ChangeOrderStatus $changeStatus): RedirectResponse
    {
        $status = OrderStatus::tryFrom((string) $request->input('status'));

        try {
            $changeStatus->handle($order, $status ?? throw CommerceException::make('status_transition'));
        } catch (CommerceException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $response = back()->with('success', __('ecommerce.notices.updated'));

        if ($status === OrderStatus::Cancelled && $this->payments->hasOpenPayment($order)) {
            $response->with('warning', __('ecommerce.orders.session_open'));
        }

        return $response;
    }

    public function payment(Request $request, Order $order, MarkOrderPaid $markPaid): RedirectResponse
    {
        $status = $request->input('payment_status');

        if ($status === PaymentStatus::Paid->value
            && $order->payment_status === PaymentStatus::Unpaid
            && $order->status !== OrderStatus::Cancelled) {
            $markPaid->handle($order);
        } elseif ($status === PaymentStatus::Refunded->value && $order->payment_status === PaymentStatus::Paid) {
            $order->update(['payment_status' => PaymentStatus::Refunded]);
        } else {
            return back()->with('error', __('ecommerce.errors.status_transition'));
        }

        $response = back()->with('success', __('ecommerce.notices.updated'));

        if ($status === PaymentStatus::Paid->value && $this->payments->hasOpenPayment($order)) {
            $response->with('warning', __('ecommerce.orders.session_open'));
        }

        return $response;
    }

    public function paymentLink(Order $order): RedirectResponse
    {
        try {
            $intent = $this->payments->pay($order, url('/'), url('/'));
        } catch (CommerceException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('payment_link', $intent->redirectUrl)->with('payment_instructions', $intent->instructions);
    }
}
