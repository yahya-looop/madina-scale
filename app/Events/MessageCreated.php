<?php

namespace App\Events;

use App\Models\MessageMessage;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageCreated implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public MessageMessage $message)
    {
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('messaging.conversation.'.$this->message->conversation_id)];
    }

    public function broadcastAs(): string
    {
        return 'message.created';
    }

    /**
     * Broadcast only a notification, never message content or personal data.
     * Authorized clients retrieve the message through the authenticated API.
     */
    public function broadcastWith(): array
    {
        return [
            'conversation_id' => (int) $this->message->conversation_id,
            'message_id' => (int) $this->message->id,
        ];
    }
}
