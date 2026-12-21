<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class SupportTicket extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'last_reply_at' => 'datetime',
        'resolved_at' => 'datetime',
        'awaiting_support' => 'boolean',
        'context' => 'array',
    ];

    public static function numberFor(int $id): string
    {
        return 'ST-'.(9000 + $id);
    }

    public function business()
    {
        return $this->belongsTo(Business::class);
    }

    public function location()
    {
        return $this->belongsTo(BusinessLocation::class, 'location_id');
    }

    public function department()
    {
        return $this->belongsTo(SupportDepartment::class, 'department_id');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function messages()
    {
        return $this->hasMany(SupportTicketMessage::class, 'ticket_id');
    }

    public function lastMessage()
    {
        return $this->hasOne(SupportTicketMessage::class, 'ticket_id')->ofMany(['id' => 'max'], function ($query) {
            $query->where('is_note', 0);
        });
    }
}
