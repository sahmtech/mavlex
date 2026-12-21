<?php

namespace App\Restaurant;

use App\User;
use Illuminate\Database\Eloquent\Model;

class TableOrder extends Model
{
    /** A cashier who left the payment screen without paying releases the order after this time */
    const CHECKOUT_MINUTES = 10;

    protected $guarded = ['id'];

    protected $casts = [
        'checkout_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function lines()
    {
        return $this->hasMany(TableOrderLine::class)->orderBy('id');
    }

    public function table()
    {
        return $this->belongsTo(ResTable::class, 'res_table_id')->withTrashed();
    }

    public function waiter()
    {
        return $this->belongsTo(User::class, 'waiter_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isInCheckout()
    {
        return $this->status === 'open'
            && ! empty($this->checkout_at)
            && $this->checkout_at->gt(now()->subMinutes(self::CHECKOUT_MINUTES));
    }
}
