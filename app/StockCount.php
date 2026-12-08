<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class StockCount extends Model
{
    const STATUS_COUNTING = 'counting';

    const STATUS_APPROVED = 'approved';

    const STATUS_CANCELLED = 'cancelled';

    const SCOPES = ['all', 'category', 'brand', 'manual'];

    const REASONS = ['damaged', 'lost', 'entry_error', 'expired', 'found', 'other'];

    protected $guarded = ['id'];

    protected $casts = [
        'count_date' => 'datetime',
        'approved_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function lines()
    {
        return $this->hasMany(StockCountLine::class);
    }

    public function location()
    {
        return $this->belongsTo(BusinessLocation::class, 'location_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function shortageTransaction()
    {
        return $this->belongsTo(Transaction::class, 'shortage_transaction_id');
    }

    public function surplusTransaction()
    {
        return $this->belongsTo(Transaction::class, 'surplus_transaction_id');
    }

    public function isCounting()
    {
        return $this->status == self::STATUS_COUNTING;
    }

    public function isApproved()
    {
        return $this->status == self::STATUS_APPROVED;
    }
}
