<?php

use App\Models\Customer;
use App\Models\MessageConversation;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('messaging.conversation.{conversationId}', function (User|Customer $user, int $conversationId): bool {
    $conversation = MessageConversation::query()->find($conversationId);

    if (! $conversation) {
        return false;
    }

    if ($user instanceof Customer) {
        // Customer sessions may subscribe only to their own website conversation.
        return $conversation->type === 'website'
            && (int) $conversation->customer_id === (int) $user->id;
    }

    if (! $user->can('system.messaging.view')) {
        return false;
    }

    if ($conversation->type === 'internal') {
        return $user->can('system.messaging.internal')
            && $conversation->participants()
                ->where('participant_type', 'staff')
                ->where('participant_id', $user->id)
                ->exists();
    }

    // Support staff may join the shared website inbox. Audit permission alone is insufficient.
    return $user->can('system.messaging.support');
}, ['guards' => ['web', 'customer']]);
