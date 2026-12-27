<?php

namespace Modules\Ecommerce\Services;

use Modules\Ecommerce\Enums\OrderStatus;
use Modules\Ecommerce\Models\Coupon;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Support\CommerceException;
use Modules\Ecommerce\Support\Money;

class CouponService
{
    /**
     * Resolve a code for a subtotal and return the coupon with its discount.
     *
     * @return array{0: Coupon, 1: int}
     */
    public function resolve(string $code, int $subtotal, ?string $userId, bool $lock = false): array
    {
        $coupon = Coupon::query()
            ->where('code', mb_strtoupper(trim($code)))
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first();

        if (! $coupon || ! $coupon->is_active) {
            throw CommerceException::make('coupon_invalid');
        }

        if ($coupon->starts_at?->isFuture()) {
            throw CommerceException::make('coupon_not_started');
        }

        if ($coupon->expires_at?->isPast()) {
            throw CommerceException::make('coupon_expired');
        }

        if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
            throw CommerceException::make('coupon_exhausted');
        }

        if ($subtotal < $coupon->min_subtotal) {
            throw CommerceException::make('coupon_min_subtotal', ['amount' => Money::format($coupon->min_subtotal)]);
        }

        if ($coupon->per_user_limit !== null && $userId !== null) {
            $used = Order::query()
                ->where('user_id', $userId)
                ->where('coupon_id', $coupon->id)
                ->where('status', '!=', OrderStatus::Cancelled->value)
                ->count();

            if ($used >= $coupon->per_user_limit) {
                throw CommerceException::make('coupon_user_limit');
            }
        }

        return [$coupon, $this->discount($coupon, $subtotal)];
    }

    public function discount(Coupon $coupon, int $subtotal): int
    {
        $discount = $coupon->type === Coupon::TYPE_PERCENT
            ? intdiv($subtotal * $coupon->value, 100)
            : $coupon->value;

        if ($coupon->max_discount !== null) {
            $discount = min($discount, $coupon->max_discount);
        }

        return min($discount, $subtotal);
    }
}
