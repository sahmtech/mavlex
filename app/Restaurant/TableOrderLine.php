<?php

namespace App\Restaurant;

use Illuminate\Database\Eloquent\Model;

class TableOrderLine extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'cancelled_at' => 'datetime',
        'billed_at' => 'datetime',
    ];
}
