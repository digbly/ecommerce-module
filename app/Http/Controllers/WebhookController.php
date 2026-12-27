<?php

namespace Modules\Ecommerce\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Modules\Ecommerce\Actions\ChangeOrderStatus;
use Modules\Ecommerce\Actions\MarkOrderPaid;
use Modules\Ecommerce\Enums\OrderStatus;
use Modules\Ecommerce\Enums\PaymentStatus;
use Modules\Ecommerce\Models\Payment;
use Modules\Ecommerce\Models\PaymentMethod;
use Modules\Ecommerce\Payments\Gateways\PayPal;
use Modules\Ecommerce\Payments\Gateways\Stripe;

/**
 * Gateway callbacks. They answer 200 for events that need no action so the
 * gateway stops retrying, and accept the same event any number of times.
 */
class WebhookController
{
    public function __construct(
        protected MarkOrderPaid $markPaid,
        protected ChangeOrderStatus $changeStatus
    ) {}

    public function stripe(Request $request, string $method, Stripe $stripe): Response
    {
        $method = $this->method($stripe->key(), $method);

        abort_unless($stripe->verifySignature($request, $method), 400);

        $session = (array) $request->json('data.object');
        $payment = $stripe->findPayment((string) ($session['id'] ?? ''), $method);

        if (! $payment) {
            return response()->noContent(200);
        }

        match ($request->json('type')) {
            'checkout.session.completed', 'checkout.session.async_payment_succeeded' => ($session['payment_status'] ?? null) === 'paid'
                ? $this->settle($payment, (int) ($session['amount_total'] ?? -1), (string) ($session['currency'] ?? ''))
                : null,
            'checkout.session.expired', 'checkout.session.async_payment_failed' => $this->abandon($payment),
            default => null,
        };

        return response()->noContent(200);
    }

    public function paypal(Request $request, string $method, PayPal $paypal): Response
    {
        $method = $this->method($paypal->key(), $method);

        abort_unless($paypal->isConfigured($method) && $paypal->verifySignature($request, $method), 400);

        $resource = (array) $request->json('resource');

        if ($request->json('event_type') === 'CHECKOUT.ORDER.APPROVED') {
            $payment = $paypal->findPayment($resource['id'] ?? null, $method);

            // Never capture money for an order that can no longer be fulfilled.
            if ($payment && $payment->order->status !== OrderStatus::Cancelled
                && $payment->order->payment_status === PaymentStatus::Unpaid) {
                $paypal->capture($payment->reference, $method);
            }
        }

        if ($request->json('event_type') === 'PAYMENT.CAPTURE.COMPLETED') {
            $payment = $paypal->findPayment(data_get($resource, 'supplementary_data.related_ids.order_id'), $method);
            $value = (string) data_get($resource, 'amount.value', '');

            if ($payment && preg_match('/^\d+(\.\d{1,2})?$/', $value)) {
                [$units, $cents] = array_pad(explode('.', $value), 2, '');

                $this->settle(
                    $payment,
                    (int) $units * 100 + (int) str_pad($cents, 2, '0'),
                    (string) data_get($resource, 'amount.currency_code')
                );
            }
        }

        return response()->noContent(200);
    }

    /** An inactive method still receives callbacks for payments already started. */
    protected function method(string $driver, string $id): PaymentMethod
    {
        return PaymentMethod::query()->where('driver', $driver)->findOrFail($id);
    }

    protected function settle(Payment $payment, int $amount, string $currency): void
    {
        if ($amount !== $payment->order->total || strcasecmp($currency, $payment->order->currency) !== 0) {
            Log::warning('Payment amount mismatch.', [
                'order' => $payment->order->number,
                'amount' => $amount,
                'currency' => $currency,
            ]);

            return;
        }

        $payment->update(['status' => 'paid']);
        $this->markPaid->handle($payment->order);
    }

    protected function abandon(Payment $payment): void
    {
        $payment->update(['status' => 'expired']);
        $order = $payment->order->fresh();

        if ($order->status === OrderStatus::Pending && $order->payment_status === PaymentStatus::Unpaid) {
            $this->changeStatus->handle($order, OrderStatus::Cancelled);
        }
    }
}
