<?php

namespace Modules\Accounting\Entities;

use App\User;
use Illuminate\Database\Eloquent\Model;

class AccountingAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'accounting_audit_logs';

    protected $guarded = ['id'];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
