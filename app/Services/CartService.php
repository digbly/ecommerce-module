<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Actions\PlaceOrder;
use Modules\Ecommerce\Models\Cart;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Models\Variant;
use Modules\Ecommerce\Support\CommerceException;

/**
 * Cart of a signed-in customer. Stock is only reserved when the order is placed.
 */
class CartService
{
    public function __construct(
        protected CouponService $coupons,
        protected PlaceOrder $placeOrder
    ) {}

    public function cart(Authenticatable $user): Cart
    {
        return Cart::query()->firstOrCreate(['user_id' => $user->getAuthIdentifier()]);
    }

    public function add(Authenticatable $user, string $variantId, int $quantity = 1): void
    {
        DB::transaction(function () use ($user, $variantId, $quantity): void {
            $item = $this->cart($user)->items()->firstOrNew(['variant_id' => $variantId]);
            $this->assertAvailable($variantId, $quantity, (int) $item->quantity + $quantity);

            $item->quantity = (int) $item->quantity + $quantity;
            $item->save();
        });
    }

    public function update(Authenticatable $user, string $variantId, int $quantity): void
    {
        if ($quantity === 0) {
            $this->remove($user, $variantId);

            return;
        }

        $this->assertAvailable($variantId, $quantity, $quantity);
        $this->cart($user)->items()->where('variant_id', $variantId)->update(['quantity' => $quantity]);
    }

    public function remove(Authenticatable $user, string $variantId): void
    {
        $this->cart($user)->items()->where('variant_id', $variantId)->delete();
    }

    public function applyCoupon(Authenticatable $user, ?string $code): void
    {
        $cart = $this->cart($user);

        if ($code !== null) {
            [$coupon] = $this->coupons->resolve($code, $this->subtotal($cart), $user->getAuthIdentifier());
            $code = $coupon->code;
        }

        $cart->update(['coupon_code' => $code]);
    }

    /**
     * Current prices of the purchasable lines. A coupon that stopped applying is
     * reported in `coupon_error` instead of failing the whole cart.
     *
     * @return array{subtotal: int, discount: int, total: int, coupon_error: ?string}
     */
    public function totals(Authenticatable $user): array
    {
        $cart = $this->cart($user);
        $subtotal = $this->subtotal($cart);
        $discount = 0;
        $error = null;

        if ($cart->coupon_code !== null) {
            try {
                [, $discount] = $this->coupons->resolve($cart->coupon_code, $subtotal, $user->getAuthIdentifier());
            } catch (CommerceException $exception) {
                $error = $exception->getMessage();
            }
        }

        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'total' => $subtotal - $discount,
            'coupon_error' => $error,
        ];
    }

    /**
     * @param  array<string, mixed>  $customer
     */
    public function checkout(Authenticatable $user, string $paymentMethodId, array $customer): Order
    {
        return DB::transaction(function () use ($user, $paymentMethodId, $customer): Order {
            $cart = $this->cart($user);
            $lines = $cart->items()->pluck('quantity', 'variant_id')->all();

            $order = $this->placeOrder->handle(
                $user->getAuthIdentifier(),
                $lines,
                $paymentMethodId,
                $customer,
                $cart->coupon_code
            );

            $cart->items()->delete();
            $cart->update(['coupon_code' => null]);

            return $order;
        });
    }

    protected function subtotal(Cart $cart): int
    {
        return (int) $cart->items()->with('variant.product')->get()
            ->filter(fn ($item) => $item->variant?->isPurchasable())
            ->sum(fn ($item) => $item->variant->price * $item->quantity);
    }

    protected function assertAvailable(string $variantId, int $added, int $wanted): void
    {
        if ($added < 1) {
            throw CommerceException::make('quantity_invalid');
        }

        $variant = Variant::query()->with('product.translations')->find($variantId);

        if (! $variant || ! $variant->isPurchasable()) {
            throw CommerceException::make('variant_unavailable');
        }

        if ($wanted > $variant->stock) {
            throw CommerceException::make('out_of_stock', ['name' => $variant->product->displayName()]);
        }
    }
}
