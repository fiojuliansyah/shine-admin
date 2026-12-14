<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Timeline tiket: komentar dan/atau perubahan status. */
class SupportTicketUpdate extends Model
{
    protected $guarded = [];

    public function ticket()
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
