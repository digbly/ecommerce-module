<?php

namespace Modules\Ecommerce\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Enums\OrderStatus;
use Modules\Ecommerce\Models\Coupon;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Models\Variant;
use Modules\Ecommerce\Payments\PaymentManager;
use Modules\Ecommerce\Support\CommerceException;

class ChangeOrderStatus
{
    public function __construct(
        protected PaymentManager $payments
    ) {}

    /**
     * Cancelling returns stock and coupon usage. The row lock plus the
     * transition check guarantee that happens only once.
     */
    public function handle(Order $order, OrderStatus $status): Order
    {
        return DB::transaction(function () use ($order, $status): Order {
            $order = Order::query()->with('items')->lockForUpdate()->findOrFail($order->getKey());

            if (! $order->status->canBecome($status)) {
                throw CommerceException::make('status_transition');
            }

            $order->status = $status;

            if ($status === OrderStatus::Cancelled) {
                $order->cancelled_at = now();

                foreach ($order->items as $item) {
                    if ($item->variant_id !== null) {
                        Variant::query()->whereKey($item->variant_id)->increment('stock', $item->quantity);
                    }
                }

                // Outside the transaction, so no row stays locked during the request.
                DB::afterCommit(fn () => $this->payments->closePending($order));

                if ($order->coupon_id !== null) {
                    Coupon::query()->whereKey($order->coupon_id)->where('used_count', '>', 0)->decrement('used_count');
                }
            }

            $order->save();

            do_action('ecommerce.order.status_changed', $order);

            return $order;
        });
    }
}
