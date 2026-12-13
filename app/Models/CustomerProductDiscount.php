<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CustomerProductDiscount extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'product_id',
        'discount_mode',
        'discount_value',
        'discount_type',
    ];

    protected $casts = [
        'discount_value' => 'decimal:2',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function product()
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
