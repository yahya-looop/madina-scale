<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MessageConversationParticipant extends Model
{
    protected $fillable = ['conversation_id', 'user_id', 'participant_type', 'participant_id', 'last_read_at'];

    protected function casts(): array
    {
        return ['last_read_at' => 'datetime'];
    }
}
