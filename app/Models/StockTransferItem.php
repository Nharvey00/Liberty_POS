<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockTransferItem extends Model
{
    protected $fillable = [
        'stock_transfer_id',
        'product_id',
        'filled_quantity_sent',
        'empty_quantity_sent',
        'filled_quantity_received',
        'empty_quantity_received',
    ];

    protected $casts = [
        'stock_transfer_id'        => 'integer',
        'product_id'               => 'integer',
        'filled_quantity_sent'     => 'integer',
        'empty_quantity_sent'      => 'integer',
        'filled_quantity_received' => 'integer',
        'empty_quantity_received'  => 'integer',
    ];

    public function transfer()
    {
        return $this->belongsTo(StockTransfer::class, 'stock_transfer_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
