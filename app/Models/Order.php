<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Ecommerce\Enums\OrderStatus;
use Modules\Ecommerce\Enums\PaymentStatus;

class Order extends Model
{
    use HasUuids;

    protected $table = 'ecommerce_orders';

    protected $fillable = [
        'number', 'user_id', 'status', 'payment_status', 'payment_method_id', 'payment_method', 'payment_method_name', 'currency',
        'subtotal', 'discount', 'total', 'coupon_id', 'coupon_code', 'customer_name',
        'customer_email', 'customer_phone', 'customer_address', 'note', 'paid_at', 'cancelled_at',
    ];

    protected $casts = [
        'status' => OrderStatus::class,
        'payment_status' => PaymentStatus::class,
        'subtotal' => 'integer',
        'discount' => 'integer',
        'total' => 'integer',
        'paid_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'order_id');
    }

    public function method(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    /** Kept on the order, so it survives the method being renamed or deleted. */
    public function paymentLabel(): string
    {
        return $this->payment_method_name ?? $this->payment_method;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'user_id');
    }
}
