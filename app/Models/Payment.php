<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $table = 'ecommerce_payments';

    protected $fillable = ['order_id', 'gateway', 'reference', 'status', 'amount', 'redirect_url'];

    protected $casts = ['amount' => 'integer'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }
}
