<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class StockCountLine extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'counted_at' => 'datetime',
    ];

    public function stockCount()
    {
        return $this->belongsTo(StockCount::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function variation()
    {
        return $this->belongsTo(Variation::class);
    }

    public function isCounted()
    {
        return $this->counted_qty !== null;
    }
}
