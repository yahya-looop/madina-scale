<?php

namespace App\Http\Controllers;

use App\Events\MessageCreated;
use App\Models\Customer;
use App\Models\MessageConversation;
use App\Models\MessageConversationParticipant;
use App\Models\MessageMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MessagingController extends Controller
{
    public function page(Request $request): Response
    {
        abort_unless($request->user()?->can('system.messaging.view'), 403);

        return Inertia::render('Messaging/Index', [
            'user' => ['id' => $request->user()->id, 'name' => $request->user()->name],
        ]);
    }

    public function staffIndex(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->can('system.messaging.view'), 403);

        $canSupport = $user->can('system.messaging.support') || $user->can('system.messaging.audit.read');
        $canInternal = $user->can('system.messaging.internal');
        $query = MessageConversation::query()
            ->with(['messages' => fn ($q) => $q->latest('id')->limit(1)])
            ->withCount('messages')
            ->where(function ($scope) use ($user, $canSupport, $canInternal): void {
                if ($canSupport) {
                    $scope->where('type', 'website');
                }
                if ($canInternal) {
                    $scope->orWhere(function ($internal) use ($user): void {
                        $internal->where('type', 'internal')
                            ->whereHas('participants', fn ($q) => $q->where('participant_type', 'staff')->where('participant_id', $user->id));
                    });
                }
                if (! $canSupport && ! $canInternal) {
                    $scope->whereRaw('1 = 0');
                }
            })
            ->orderByDesc('last_message_at');

        $type = $request->string('type')->toString();
        if (in_array($type, ['website', 'internal'], true)) {
            $query->where('type', $type);
        }

        return response()->json(['data' => $query->limit(100)->get()->map(function ($conversation) use ($canSupport): array {
            $data = $this->conversationData($conversation);
            if ($conversation->type === 'website' && ! $canSupport) {
                $data['last_message'] = null;
            }
            return $data;
        })]);
    }

    public function staffCreateInternal(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->can('system.messaging.internal'), 403);
        $data = $request->validate([
            'recipient_id' => ['required', 'integer', 'exists:users,id'],
            'message' => ['required', 'string', 'max:5000'],
        ]);
        abort_if((int) $data['recipient_id'] === $user->id, 422, 'Choose another team member.');
        abort_unless(\App\Models\User::query()->whereKey($data['recipient_id'])->where('status', 'active')->exists(), 422, 'The selected team member is not active.');

        $conversation = DB::transaction(function () use ($user, $data): MessageConversation {
            $conversation = MessageConversation::create(['type' => 'internal', 'status' => 'open', 'subject' => 'Direct message']);
            foreach ([$user->id, (int) $data['recipient_id']] as $id) {
                MessageConversationParticipant::create([
                    'conversation_id' => $conversation->id, 'user_id' => $id,
                    'participant_type' => 'staff', 'participant_id' => $id,
                ]);
            }
            $this->storeMessage($conversation, 'staff', $user->id, $user->name, $data['message']);
            return $conversation->fresh();
        });

        return response()->json(['data' => $this->conversationData($conversation)], 201);
    }

    public function staffMessages(Request $request, MessageConversation $conversation): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->can('system.messaging.view'), 403);
        $privileged = $request->boolean('privileged');
        if ($conversation->type === 'internal') {
            abort_unless($user->can('system.messaging.internal'), 403);
            abort_unless($conversation->participants()->where('participant_type', 'staff')->where('participant_id', $user->id)->exists(), 403);
        } elseif (! $privileged) {
            abort_unless($user->can('system.messaging.support'), 403);
        } else {
            abort_unless($user->can('system.messaging.audit.read'), 403);
            $data = $request->validate(['reason' => ['required', 'string', 'min:12', 'max:500']]);
            DB::table('message_privileged_access_logs')->insert([
                'conversation_id' => $conversation->id, 'user_id' => $user->id,
                'action' => 'read_content', 'reason' => $data['reason'],
                'ip_address' => $request->ip(), 'user_agent' => Str::limit((string) $request->userAgent(), 500),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $messages = $conversation->messages()->whereNull('deleted_at')->orderBy('id')->limit(500)->get();
        return response()->json(['data' => $messages->map(fn ($m) => $this->messageData($m))]);
    }

    public function staffSend(Request $request, MessageConversation $conversation): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->can('system.messaging.view'), 403);
        if ($conversation->type === 'internal') {
            abort_unless($user->can('system.messaging.internal'), 403);
            abort_unless($conversation->participants()->where('participant_type', 'staff')->where('participant_id', $user->id)->exists(), 403);
        } else {
            abort_unless($user->can('system.messaging.support'), 403);
        }
        $data = $request->validate(['message' => ['required', 'string', 'max:5000']]);
        $message = $this->storeMessage($conversation, 'staff', $user->id, $user->name, $data['message']);
        return response()->json(['data' => $this->messageData($message)], 201);
    }

    public function publicStart(Request $request): JsonResponse
    {
        $customer = Auth::guard('customer')->user();
        $guestToken = $request->session()->get('support_guest_token');
        $query = MessageConversation::query()->where('type', 'website')->where('status', '!=', 'closed');
        if ($customer instanceof Customer) {
            $query->where('customer_id', $customer->id);
        } elseif (is_string($guestToken)) {
            $query->where('guest_token_hash', hash('sha256', $guestToken));
        } else {
            $guestToken = Str::random(64);
            $request->session()->put('support_guest_token', $guestToken);
            $query->whereRaw('1 = 0');
        }

        $conversation = $query->latest('id')->first();
        if (! $conversation) {
            $conversation = MessageConversation::create([
                'type' => 'website', 'status' => 'open',
                'customer_id' => $customer?->id,
                'guest_token_hash' => $customer ? null : hash('sha256', (string) $guestToken),
                'guest_name' => $customer?->name ?? 'Website Visitor',
                'guest_email' => $customer?->email,
                'subject' => 'Website support',
            ]);
            MessageConversationParticipant::create([
                'conversation_id' => $conversation->id,
                'participant_type' => $customer ? 'customer' : 'guest',
                'participant_id' => $customer?->id,
            ]);
            $this->storeMessage($conversation, 'system', null, 'MADINA Support', 'Welcome! Tell us how we can help. A support agent will reply here.');
        }

        return response()->json(['data' => ['conversation_id' => $conversation->id, 'messages' => $conversation->messages()->whereNull('deleted_at')->orderBy('id')->limit(100)->get()->map(fn ($m) => $this->messageData($m))]]);
    }

    public function publicMessages(Request $request): JsonResponse
    {
        $conversation = $this->ownedPublicConversation($request);
        $after = max(0, (int) $request->query('after', 0));
        return response()->json(['data' => $conversation->messages()->whereNull('deleted_at')->where('id', '>', $after)->orderBy('id')->limit(100)->get()->map(fn ($m) => $this->messageData($m))]);
    }

    public function publicSend(Request $request): JsonResponse
    {
        $conversation = $this->ownedPublicConversation($request);
        abort_if($conversation->status === 'closed', 409, 'This conversation is closed.');
        $data = $request->validate(['message' => ['required', 'string', 'max:3000']]);
        $customer = Auth::guard('customer')->user();
        $message = $this->storeMessage($conversation, $customer ? 'customer' : 'guest', $customer?->id, $customer?->name ?? 'Website Visitor', $data['message']);
        return response()->json(['data' => $this->messageData($message)], 201);
    }

    private function ownedPublicConversation(Request $request): MessageConversation
    {
        $customer = Auth::guard('customer')->user();
        $query = MessageConversation::query()->where('type', 'website');
        if ($customer instanceof Customer) {
            $query->where('customer_id', $customer->id);
        } else {
            $token = $request->session()->get('support_guest_token');
            abort_unless(is_string($token), 403);
            $query->where('guest_token_hash', hash('sha256', $token));
        }
        return $query->findOrFail((int) $request->input('conversation_id', $request->query('conversation_id')));
    }

    private function storeMessage(MessageConversation $conversation, string $senderType, ?int $senderId, string $senderName, string $body): MessageMessage
    {
        $message = new MessageMessage(['sender_type' => $senderType, 'sender_id' => $senderId, 'sender_name' => $senderName]);
        $message->body = trim($body);
        $conversation->messages()->save($message);
        $conversation->forceFill(['last_message_at' => now()])->save();
        $message->refresh();
        MessageCreated::dispatch($message);

        return $message;
    }

    private function messageData(MessageMessage $message): array
    {
        return [
            'id' => $message->id, 'sender_type' => $message->sender_type,
            'sender_id' => $message->sender_id, 'sender_name' => $message->sender_name,
            'message' => $message->body, 'created_at' => $message->created_at?->toISOString(),
        ];
    }

    private function conversationData(MessageConversation $conversation): array
    {
        $last = $conversation->messages->first();
        return [
            'id' => $conversation->id, 'type' => $conversation->type, 'status' => $conversation->status,
            'subject' => $conversation->subject, 'customer_name' => $conversation->guest_name,
            'assigned_to' => $conversation->assigned_to, 'last_message_at' => $conversation->last_message_at?->toISOString(),
            'last_message' => $last ? $last->body : null, 'messages_count' => $conversation->messages_count ?? 0,
        ];
    }
}
