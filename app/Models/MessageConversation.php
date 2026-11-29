<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MessageConversation extends Model
{
    protected $fillable = ['type', 'status', 'subject', 'customer_id', 'guest_token_hash', 'guest_name', 'guest_email', 'guest_phone', 'visitor_ip', 'visitor_country', 'visitor_region', 'visitor_city', 'visitor_isp', 'visitor_device', 'visitor_browser', 'visitor_os', 'visitor_user_agent', 'visitor_first_seen_at', 'visitor_last_seen_at', 'assigned_to', 'last_message_at'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'visitor_first_seen_at' => 'datetime', 'visitor_last_seen_at' => 'datetime'];
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(MessageMessage::class, 'conversation_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(MessageConversationParticipant::class, 'conversation_id');
    }
}
