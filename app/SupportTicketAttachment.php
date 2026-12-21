<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class SupportTicketAttachment extends Model
{
    protected $guarded = ['id'];

    /** Files sent before the private folder was added are still in the public one */
    public function download()
    {
        foreach (['support', 'local'] as $disk) {
            if (Storage::disk($disk)->exists($this->path)) {
                return Storage::disk($disk)->download($this->path, $this->original_name);
            }
        }
        abort(404);
    }

    public function message()
    {
        return $this->belongsTo(SupportTicketMessage::class, 'message_id');
    }
}
