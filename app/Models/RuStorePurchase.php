<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RuStorePurchase extends Model
{
    protected $fillable = [
        'invoice_id',
        'purchase_id',
        'order_id',
        'user_id',
        'product_id',
        'purpose',
        'target_id',
        'status',
        'processed_at',
    ];

    protected $casts = [
        'processed_at' => 'datetime',
    ];
}
