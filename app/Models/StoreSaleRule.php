<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One rule of a StoreSale.
 *  scope:  store (target_id null) | category (target_id = category id) | product (target_id = product id)
 *  type:   percent (value = percent off) | fixed_price (value = sale price, product scope only) | exclude
 */
class StoreSaleRule extends Model
{
    public const SCOPES = ['store', 'category', 'product'];
    public const TYPES = ['percent', 'fixed_price', 'exclude'];

    protected $fillable = [
        'sale_id',
        'scope',
        'target_id',
        'type',
        'value',
    ];

    protected $casts = [
        'target_id' => 'integer',
        'value' => 'decimal:2',
    ];

    public function sale()
    {
        return $this->belongsTo(StoreSale::class, 'sale_id');
    }
}
