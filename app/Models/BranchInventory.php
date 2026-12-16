<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BranchInventory extends Model
{
    protected $table = 'branch_inventory';

    protected $fillable = [
        'branch_id',
        'product_id',
        'stock_quantity',
        'empty_quantity',
        'reorder_level',
    ];

    protected $casts = [
        'branch_id'      => 'integer',
        'product_id'     => 'integer',
        'stock_quantity' => 'integer',
        'empty_quantity' => 'integer',
        'reorder_level'  => 'integer',
    ];

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
