<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'product_id', 
        'product_name',
        'price',
        'original_price',
        'discount_percent',
        'sale_id',
        'qty_units',
        'total_qty',
        'claimed',
        'claimed_at',
        'claim_ip'
    ];

    protected $casts = [
        'price'       => 'decimal:2',
        'original_price' => 'decimal:2',
        'discount_percent' => 'decimal:2',
        'sale_id'     => 'integer',
        'qty_units'   => 'integer',
        'total_qty'   => 'integer',
        'product_id'  => 'integer',
        'claimed'     => 'boolean',
        'claimed_at'  => 'datetime'
    ];


    protected $attributes = [
        'product_id' => null
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function scopeNotClaimed($query)
    {
        return $query->where('claimed', false);
    }

    public function scopeClaimed($query)
    {
        return $query->where('claimed', true);
    }

    public function markAsClaimed()
    {
        $this->update(['claimed' => true]);
    }
}