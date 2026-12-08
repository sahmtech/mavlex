<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class SupportTicketAttachment extends Model
{
    protected $guarded = ['id'];

    public function message()
    {
        return $this->belongsTo(SupportTicketMessage::class, 'message_id');
    }
}
