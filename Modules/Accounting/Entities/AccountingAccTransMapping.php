<?php

namespace Modules\Accounting\Entities;

use App\Business;
use App\BusinessLocation;
use App\User;
use Illuminate\Database\Eloquent\Model;

class AccountingAccTransMapping extends Model
{
    protected $fillable = [];

    protected static function booted()
    {
        // Closed periods: an entry may not be created in, moved into / out of, or deleted from a locked month
        foreach (['creating', 'updating', 'deleting'] as $event) {
            static::$event(function ($mapping) use ($event) {
                \Modules\Accounting\Services\LedgerService::guardMapping($mapping, $event);
            });
        }

        // Audit trail of manual documents (automatic entries are logged when replaced or reversed)
        static::created(function ($mapping) {
            if (strpos((string) $mapping->type, 'auto_') !== 0) {
                \Modules\Accounting\Services\LedgerService::audit($mapping->business_id, empty($mapping->reversal_of_id) ? 'created' : 'reversal_created',
                    'entry', $mapping->id, $mapping->ref_no, $mapping->note, null,
                    ['type' => $mapping->type, 'operation_date' => (string) $mapping->operation_date]);
            }
        });
        static::deleted(function ($mapping) {
            if (strpos((string) $mapping->type, 'auto_') !== 0) {
                \Modules\Accounting\Services\LedgerService::audit($mapping->business_id, 'deleted', 'entry', $mapping->id, $mapping->ref_no, $mapping->note,
                    ['type' => $mapping->type, 'operation_date' => (string) $mapping->operation_date], null);
            }
        });
    }

    public function lines()
    {
        return $this->hasMany(AccountingAccountsTransaction::class, 'acc_trans_mapping_id');
    }

    public function reversal()
    {
        return $this->belongsTo(self::class, 'reversed_by_id');
    }

    public function reversalOf()
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function isReversed()
    {
        return ! empty($this->reversed_by_id);
    }

    public function isReversal()
    {
        return ! empty($this->reversal_of_id);
    }

    public function business()
    {
        return $this->belongsTo(Business::class, 'business_id');
    }
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}