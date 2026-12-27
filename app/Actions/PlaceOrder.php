<?php

namespace Modules\Ecommerce\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Ecommerce\Enums\OrderStatus;
use Modules\Ecommerce\Enums\PaymentStatus;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Models\Variant;
use Modules\Ecommerce\Payments\PaymentManager;
use Modules\Ecommerce\Services\CouponService;
use Modules\Ecommerce\Support\CommerceException;

class PlaceOrder
{
    public function __construct(
        protected CouponService $coupons,
        protected PaymentManager $payments
    ) {}

    /**
     * Reserve stock and coupon usage and snapshot the order in one transaction.
     * Prices always come from the database, never from the caller.
     *
     * @param  array<string, int>  $lines  quantity keyed by variant id
     * @param  array<string, mixed>  $customer
     */
    public function handle(
        string $userId,
        array $lines,
        string $paymentMethodId,
        array $customer,
        ?string $couponCode = null
    ): Order {
        if ($lines === []) {
            throw CommerceException::make('cart_empty');
        }

        $method = $this->payments->findAvailable($paymentMethodId);

        return DB::transaction(function () use ($userId, $lines, $method, $customer, $couponCode): Order {
            // A stable lock order keeps two concurrent orders from deadlocking.
            ksort($lines);

            $variants = Variant::query()
                ->with('product.translations')
                ->whereIn('id', array_keys($lines))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $items = [];
            $subtotal = 0;

            foreach ($lines as $variantId => $quantity) {
                $variant = $variants->get($variantId);

                if ($quantity < 1) {
                    throw CommerceException::make('quantity_invalid');
                }

                if (! $variant || ! $variant->isPurchasable()) {
                    throw CommerceException::make('variant_unavailable');
                }

                $reserved = Variant::query()
                    ->whereKey($variantId)
                    ->where('stock', '>=', $quantity)
                    ->decrement('stock', $quantity);

                if ($reserved === 0) {
                    throw CommerceException::make('out_of_stock', ['name' => $variant->product->displayName()]);
                }

                $total = $variant->price * $quantity;
                $subtotal += $total;

                $items[] = [
                    'variant_id' => $variant->id,
                    'product_name' => $variant->product->displayName(),
                    'variant_label' => $variant->label() ?: null,
                    'sku' => $variant->sku,
                    'unit_price' => $variant->price,
                    'quantity' => $quantity,
                    'total' => $total,
                ];
            }

            $coupon = null;
            $discount = 0;

            if (filled($couponCode)) {
                [$coupon, $discount] = $this->coupons->resolve($couponCode, $subtotal, $userId, lock: true);
                $coupon->increment('used_count');
            }

            $free = $subtotal - $discount === 0;

            $order = Order::query()->create([
                'number' => 'ORD-'.now()->format('ymd').'-'.Str::upper(Str::random(8)),
                'user_id' => $userId,
                'status' => OrderStatus::Pending,
                'payment_status' => $free ? PaymentStatus::Paid : PaymentStatus::Unpaid,
                'paid_at' => $free ? now() : null,
                'payment_method_id' => $method->id,
                'payment_method' => $method->driver,
                'payment_method_name' => $method->displayName(),
                'currency' => config('ecommerce.currency'),
                'subtotal' => $subtotal,
                'discount' => $discount,
                'total' => $subtotal - $discount,
                'coupon_id' => $coupon?->id,
                'coupon_code' => $coupon?->code,
                'customer_name' => $customer['customer_name'],
                'customer_email' => $customer['customer_email'],
                'customer_phone' => $customer['customer_phone'] ?? null,
                'customer_address' => $customer['customer_address'] ?? null,
                'note' => $customer['note'] ?? null,
            ]);

            $order->items()->createMany($items);

            do_action('ecommerce.order.placed', $order);

            return $order;
        });
    }
}
