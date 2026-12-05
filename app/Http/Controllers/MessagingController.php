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
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\QueryException;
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
            ->with(['assignedTo:id,name', 'messages' => fn ($q) => $q->latest('id')->limit(1)])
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

    public function staffUsers(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->can('system.messaging.internal'), 403);
        $users = \App\Models\User::query()->where('status', 'active')->orderBy('name')->get(['id', 'name', 'email']);
        return response()->json(['data' => $users->map(fn ($member) => ['id' => $member->id, 'name' => $member->name, 'email' => $member->email])]);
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

    public function assignToMe(Request $request, MessageConversation $conversation): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->can('system.messaging.view') && $user->can('system.messaging.support'), 403);
        abort_unless($conversation->type === 'website', 422, 'Only website support conversations can be assigned.');

        DB::transaction(function () use ($conversation, $user, $request): void {
            $locked = MessageConversation::query()->lockForUpdate()->findOrFail($conversation->id);
            $previous = $locked->assigned_to;
            if ((int) $previous === (int) $user->id) {
                return;
            }
            abort_if($previous !== null, 409, 'This conversation is already assigned to another agent.');
            $locked->forceFill(['assigned_to' => $user->id])->save();
            DB::table('message_conversation_assignment_logs')->insert([
                'conversation_id' => $locked->id,
                'assigned_to' => $user->id,
                'assigned_by' => $user->id,
                'previous_assignee' => $previous,
                'assigned_to_name' => $user->name, 'assigned_by_name' => $user->name,
                'previous_assignee_name' => $previous ? \App\Models\User::query()->whereKey($previous)->value('name') : null,
                'action' => $previous ? 'reassigned' : 'claimed',
                'ip_address' => $request->ip(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return response()->json(['data' => $this->conversationData($conversation->fresh(['assignedTo']))]);
    }

    public function updateConversationStatus(Request $request, MessageConversation $conversation): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->can('system.messaging.view') && $user->can('system.messaging.support'), 403);
        abort_unless($conversation->type === 'website', 422, 'Only website support conversations have a lifecycle status.');

        $data = $request->validate(['status' => ['required', 'in:open,closed']]);
        $updated = DB::transaction(function () use ($conversation, $user, $data): MessageConversation {
            $locked = MessageConversation::query()->lockForUpdate()->findOrFail($conversation->id);
            $locked->forceFill(['status' => $data['status']])->save();
            return $locked->fresh(['assignedTo']);
        });

        return response()->json(['data' => $this->conversationData($updated)]);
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

        // Audit-only access must never change operational read receipts.
        $auditOnly = $conversation->type === 'website' && $privileged;
        if (! $auditOnly) {
            if ($conversation->type === 'internal') {
                $conversation->messages()->where('sender_type', 'staff')->where('sender_id', '!=', $user->id)->whereNull('read_at')->update(['read_at' => now()]);
            } else {
                $conversation->messages()->whereIn('sender_type', ['customer', 'guest'])->whereNull('read_at')->update(['read_at' => now()]);
            }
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

        $data = $request->validate([
            'message' => ['required', 'string', 'max:5000'],
            'request_id' => ['required', 'uuid'],
        ]);

        // Resolve retries before lifecycle/assignment checks. The original request may
        // have committed even when its HTTP response was lost and the thread later closed.
        $existing = MessageMessage::query()->where('client_request_id', $data['request_id'])->first();
        if ($existing) {
            $this->assertIdempotentMessageMatches($existing, $conversation, 'staff', (int) $user->id, $data['message']);
            return response()->json(['data' => $this->messageData($existing)], 200);
        }

        $message = DB::transaction(function () use ($conversation, $user, $request, $data): MessageMessage {
            $locked = MessageConversation::query()->lockForUpdate()->findOrFail($conversation->id);
            if ($locked->type === 'website') {
                abort_if($locked->status === 'closed', 409, 'This conversation is closed. Reopen it before sending a reply.');
                if ((int) $locked->assigned_to !== (int) $user->id) {
                    abort_if($locked->assigned_to !== null, 409, 'This conversation is assigned to another agent.');
                    $locked->forceFill(['assigned_to' => $user->id])->save();
                    DB::table('message_conversation_assignment_logs')->insert([
                        'conversation_id' => $locked->id,
                        'assigned_to' => $user->id,
                        'assigned_by' => $user->id,
                        'previous_assignee' => null,
                        'assigned_to_name' => $user->name,
                        'assigned_by_name' => $user->name,
                        'previous_assignee_name' => null,
                        'action' => 'claimed_on_reply',
                        'ip_address' => $request->ip(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            return $this->storeMessage($locked, 'staff', (int) $user->id, $user->name, $data['message'], $data['request_id']);
        });

        return response()->json(['data' => $this->messageData($message)], 201);
    }

    public function publicStart(Request $request): JsonResponse
    {
        $customer = Auth::guard('customer')->user();
        $data = $customer ? [] : $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'phone' => ['required', 'string', 'min:8', 'max:32', 'regex:/^\\+?[0-9][0-9\\s()\\-]{7,30}$/'],
        ]);

        $guestToken = $request->session()->get('support_guest_token');
        if (! $customer && ! is_string($guestToken)) {
            $guestToken = Str::random(64);
            $request->session()->put('support_guest_token', $guestToken);
        }

        $query = MessageConversation::query()->where('type', 'website')->where('status', '!=', 'closed');
        $customer ? $query->where('customer_id', $customer->id) : $query->where('guest_token_hash', hash('sha256', (string) $guestToken));
        $conversation = $query->latest('id')->first();

        $agent = $this->visitorAgent($request->userAgent());
        $visitor = [
            'visitor_ip' => $request->ip(),
            'visitor_country' => (($request->header('CF-IPCountry') && $request->header('CF-IPCountry') !== 'XX') ? $request->header('CF-IPCountry') : $request->header('x-vercel-ip-country')) ? Str::limit((string) (($request->header('CF-IPCountry') && $request->header('CF-IPCountry') !== 'XX') ? $request->header('CF-IPCountry') : $request->header('x-vercel-ip-country')), 100) : null,
            'visitor_region' => $request->header('x-vercel-ip-country-region') ? Str::limit((string) $request->header('x-vercel-ip-country-region'), 120) : null,
            'visitor_city' => $request->header('x-vercel-ip-city') ? Str::limit(urldecode((string) $request->header('x-vercel-ip-city')), 120) : null,
            'visitor_user_agent' => Str::limit((string) $request->userAgent(), 2000),
            'visitor_device' => $agent['device'],
            'visitor_browser' => $agent['browser'],
            'visitor_os' => $agent['os'],
            'visitor_last_seen_at' => now(),
        ];
        $visitor = array_filter($visitor, fn ($value) => $value !== null);

        if (! $conversation) {
            $conversation = MessageConversation::create(array_merge([
                'type' => 'website',
                'status' => 'open',
                'customer_id' => $customer?->id,
                'guest_token_hash' => $customer ? null : hash('sha256', (string) $guestToken),
                'guest_name' => $customer?->name ?? trim($data['name']),
                'guest_phone' => $customer?->phone ?? ($data['phone'] ?? null),
                'guest_email' => $customer?->email,
                'subject' => 'Website support',
                'visitor_first_seen_at' => now(),
            ], $visitor));
            MessageConversationParticipant::create([
                'conversation_id' => $conversation->id,
                'participant_type' => $customer ? 'customer' : 'guest',
                'participant_id' => $customer?->id,
            ]);
            $this->storeMessage($conversation, 'system', null, 'MADINA Support', 'Welcome! Tell us how we can help. A support agent will reply here.');
        } else {
            $conversation->forceFill(array_merge($visitor, [
                'guest_name' => $customer?->name ?? trim($data['name']),
                'guest_phone' => $customer?->phone ?? ($data['phone'] ?? null),
                'guest_email' => $customer?->email,
            ]))->save();
        }

        return response()->json(['data' => [
            'conversation_id' => $conversation->id,
            'customer_name' => $conversation->guest_name,
            'customer_phone' => $conversation->guest_phone,
            'messages' => $conversation->messages()->whereNull('deleted_at')->orderBy('id')->limit(100)->get()->map(fn ($m) => $this->messageData($m)),
        ]]);
    }

    private function matchedCustomer(MessageConversation $conversation): ?array
    {
        if ($conversation->customer_id) {
            $customer = Customer::query()->find($conversation->customer_id);
        } else {
            $digits = preg_replace('/\D+/', '', (string) $conversation->guest_phone);
            $customer = null;
            if (strlen((string) $digits) >= 10) {
                $suffix = substr($digits, -4);
                $customer = Customer::query()->where('phone', 'like', '%' . $suffix . '%')->limit(100)->get(['id', 'phone'])
                    ->first(fn ($candidate) => substr(preg_replace('/\D+/', '', (string) $candidate->phone), -10) === substr($digits, -10));
                if ($customer) $customer = Customer::query()->find($customer->id);
            }
        }
        if (! $customer) return null;
        return [
            'id' => $customer->id, 'customer_code' => $customer->customer_code,
            'name' => $customer->name, 'phone' => $customer->phone, 'email' => $customer->email,
            'company_name' => $customer->company_name, 'status' => $customer->status,
            'address' => collect([$customer->address_line, $customer->area, $customer->district, $customer->division])->filter()->implode(', '),
            'orders_count' => method_exists($customer, 'orders') ? $customer->orders()->count() : 0,
        ];
    }

    public function publicRead(Request $request): JsonResponse
    {
        $conversation = $this->ownedPublicConversation($request);
        $conversation->messages()->where('sender_type', 'staff')->whereNull('read_at')->update(['read_at' => now()]);
        return response()->json(['ok' => true]);
    }

    public function publicTyping(Request $request): JsonResponse
    {
        $conversation = $this->ownedPublicConversation($request);
        $data = $request->validate(['typing' => ['required', 'boolean']]);
        $key = 'messaging:typing:' . $conversation->id . ':customer';
        $data['typing'] ? Cache::put($key, now()->timestamp, 8) : Cache::forget($key);
        return response()->json(['ok' => true]);
    }

    public function staffRead(Request $request, MessageConversation $conversation): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->can('system.messaging.view'), 403);
        if ($conversation->type === 'internal') {
            abort_unless($user->can('system.messaging.internal') && $conversation->participants()->where('participant_type', 'staff')->where('participant_id', $user->id)->exists(), 403);
        } else abort_unless($user->can('system.messaging.support'), 403);
        if ($conversation->type === 'internal') {
            $conversation->messages()->where('sender_type', 'staff')->where('sender_id', '!=', $user->id)->whereNull('read_at')->update(['read_at' => now()]);
        } else {
            $conversation->messages()->whereIn('sender_type', ['customer', 'guest'])->whereNull('read_at')->update(['read_at' => now()]);
        }
        return response()->json(['ok' => true]);
    }

    public function staffTyping(Request $request, MessageConversation $conversation): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->can('system.messaging.view'), 403);
        if ($conversation->type === 'internal') {
            abort_unless($user->can('system.messaging.internal') && $conversation->participants()->where('participant_type', 'staff')->where('participant_id', $user->id)->exists(), 403);
        } else abort_unless($user->can('system.messaging.support'), 403);
        $data = $request->validate(['typing' => ['required', 'boolean']]);
        $key = 'messaging:typing:' . $conversation->id . ':staff';
        $data['typing'] ? Cache::put($key, now()->timestamp, 8) : Cache::forget($key);
        return response()->json(['ok' => true]);
    }

    public function publicStatus(Request $request): JsonResponse
    {
        $conversation = $this->ownedPublicConversation($request);
        $typing = Cache::get('messaging:typing:' . $conversation->id . ':staff');
        $readIds = $conversation->messages()->whereIn('sender_type', ['guest', 'customer'])->whereNotNull('read_at')->pluck('id');
        return response()->json(['staff_typing' => is_int($typing) && $typing >= now()->subSeconds(8)->timestamp, 'read_message_ids' => $readIds]);
    }

    public function staffStatus(Request $request, MessageConversation $conversation): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->can('system.messaging.view'), 403);
        if ($conversation->type === 'internal') {
            abort_unless($user->can('system.messaging.internal') && $conversation->participants()->where('participant_type', 'staff')->where('participant_id', $user->id)->exists(), 403);
        } else abort_unless($user->can('system.messaging.support'), 403);
        $typing = Cache::get('messaging:typing:' . $conversation->id . ':customer');
        $readIds = $conversation->messages()->where('sender_type', 'staff')->whereNotNull('read_at')->pluck('id');
        return response()->json(['customer_typing' => is_int($typing) && $typing >= now()->subSeconds(8)->timestamp, 'read_message_ids' => $readIds]);
    }

    private function visitorAgent(?string $userAgent): array
    {
        $ua = strtolower((string) $userAgent);
        $browser = str_contains($ua, 'edg/') ? 'Edge' : (str_contains($ua, 'firefox/') ? 'Firefox' : (str_contains($ua, 'chrome/') ? 'Chrome' : (str_contains($ua, 'safari/') ? 'Safari' : 'Other')));
        $os = str_contains($ua, 'windows') ? 'Windows' : (str_contains($ua, 'android') ? 'Android' : (str_contains($ua, 'iphone') || str_contains($ua, 'ipad') ? 'iOS' : (str_contains($ua, 'mac os') ? 'macOS' : (str_contains($ua, 'linux') ? 'Linux' : 'Other'))));
        $device = str_contains($ua, 'ipad') || str_contains($ua, 'tablet') ? 'Tablet' : (str_contains($ua, 'mobile') || str_contains($ua, 'iphone') || str_contains($ua, 'android') ? 'Mobile' : 'Desktop');
        return ['browser' => $browser, 'os' => $os, 'device' => $device];
    }

    public function publicMessages(Request $request): JsonResponse
    {
        $conversation = $this->ownedPublicConversation($request);
        $conversation->messages()->where('sender_type', 'staff')->whereNull('read_at')->update(['read_at' => now()]);
        $after = max(0, (int) $request->query('after', 0));
        return response()->json(['data' => $conversation->messages()->whereNull('deleted_at')->where('id', '>', $after)->orderBy('id')->limit(100)->get()->map(fn ($m) => $this->messageData($m))]);
    }

    public function publicSend(Request $request): JsonResponse
    {
        $conversation = $this->ownedPublicConversation($request);
        $data = $request->validate(['message' => ['required', 'string', 'max:3000'], 'request_id' => ['required', 'uuid']]);
        $customer = Auth::guard('customer')->user();
        $senderType = $customer ? 'customer' : 'guest';
        $senderId = $customer?->id;
        $senderName = $customer?->name ?? ($conversation->guest_name ?: 'Website Visitor');

        // Idempotent retries must succeed after a later close operation too.
        $existing = MessageMessage::query()->where('client_request_id', $data['request_id'])->first();
        if ($existing) {
            $this->assertIdempotentMessageMatches($existing, $conversation, $senderType, $senderId, $data['message']);
            return response()->json(['data' => $this->messageData($existing)], 200);
        }

        $message = DB::transaction(function () use ($conversation, $senderType, $senderId, $senderName, $data): MessageMessage {
            $locked = MessageConversation::query()->lockForUpdate()->findOrFail($conversation->id);
            abort_if($locked->status === 'closed', 409, 'This conversation is closed.');
            return $this->storeMessage($locked, $senderType, $senderId, $senderName, $data['message'], $data['request_id']);
        });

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

    private function storeMessage(MessageConversation $conversation, string $senderType, ?int $senderId, string $senderName, string $body, ?string $requestId = null): MessageMessage
    {
        if ($requestId) {
            $existing = MessageMessage::query()->where('client_request_id', $requestId)->first();
            if ($existing) {
                $this->assertIdempotentMessageMatches($existing, $conversation, $senderType, $senderId, $body);
                return $existing;
            }
        }

        $message = new MessageMessage(['sender_type' => $senderType, 'sender_id' => $senderId, 'sender_name' => $senderName, 'client_request_id' => $requestId]);
        $message->body = trim($body);
        $message->delivered_at = now();
        try {
            $conversation->messages()->save($message);
        } catch (QueryException $exception) {
            // A concurrent retry may win the unique client_request_id insert.
            if (! $requestId) {
                throw $exception;
            }
            $existing = MessageMessage::query()->where('client_request_id', $requestId)->first();
            if (! $existing) {
                throw $exception;
            }
            $this->assertIdempotentMessageMatches($existing, $conversation, $senderType, $senderId, $body);
            return $existing;
        }
        $conversation->forceFill(['last_message_at' => now()])->save();
        $message->refresh();
        MessageCreated::dispatch($message);

        return $message;
    }

    private function assertIdempotentMessageMatches(
        MessageMessage $existing,
        MessageConversation $conversation,
        string $senderType,
        ?int $senderId,
        string $body,
    ): void {
        abort_unless(
            (int) $existing->conversation_id === (int) $conversation->id
                && $existing->sender_type === $senderType
                && (int) $existing->sender_id === (int) $senderId,
            409,
            'This request ID has already been used.',
        );

        $expectedBodyHash = hash_hmac(
            'sha256',
            mb_strtolower(trim($body)),
            (string) config('app.key'),
        );

        abort_unless(
            hash_equals((string) $existing->body_hash, $expectedBodyHash),
            409,
            'This request ID has already been used for a different message.',
        );
    }

    private function messageData(MessageMessage $message): array
    {
        return [
            'id' => $message->id, 'sender_type' => $message->sender_type,
            'sender_id' => $message->sender_id, 'sender_name' => $message->sender_name,
            'message' => $message->body, 'created_at' => $message->created_at?->toISOString(),
            'delivered_at' => $message->delivered_at?->toISOString(), 'read_at' => $message->read_at?->toISOString(),
        ];
    }

    private function conversationData(MessageConversation $conversation): array
    {
        $last = $conversation->messages->first();
        $staffActivity = $conversation->type === 'website' ? $conversation->messages()->where('sender_type', 'staff')->latest('id')->limit(5)->get(['sender_id', 'sender_name', 'created_at'])->map(fn ($message) => ['staff_id' => $message->sender_id, 'staff_name' => $message->sender_name, 'sent_at' => $message->created_at?->toISOString()])->values() : collect();
        $participantIds = $conversation->type === 'internal'
            ? $conversation->participants()->where('participant_type', 'staff')->pluck('participant_id')->all()
            : [];
        $participantNames = $participantIds
            ? \App\Models\User::query()->whereIn('id', $participantIds)->orderBy('name')->pluck('name')->values()
            : collect();
        $unreadCount = $conversation->type === 'website'
            ? $conversation->messages()->whereIn('sender_type', ['customer', 'guest'])->whereNull('read_at')->count()
            : $conversation->messages()->where('sender_type', 'staff')->where('sender_id', '!=', Auth::id())->whereNull('read_at')->count();
        return [
            'id' => $conversation->id, 'type' => $conversation->type, 'status' => $conversation->status,
            'subject' => $conversation->subject, 'customer_name' => $conversation->guest_name, 'customer_phone' => $conversation->guest_phone,
            'participant_names' => $participantNames,
            'visitor_ip' => $conversation->visitor_ip, 'visitor_country' => $conversation->visitor_country,
            'visitor_region' => $conversation->visitor_region, 'visitor_city' => $conversation->visitor_city,
            'visitor_isp' => $conversation->visitor_isp, 'visitor_device' => $conversation->visitor_device,
            'visitor_browser' => $conversation->visitor_browser, 'visitor_os' => $conversation->visitor_os,
            'visitor_first_seen_at' => $conversation->visitor_first_seen_at?->toISOString(),
            'visitor_last_seen_at' => $conversation->visitor_last_seen_at?->toISOString(),
            'customer_match' => $this->matchedCustomer($conversation),
            'assigned_to' => $conversation->assigned_to,
            'assigned_to_name' => $conversation->assignedTo?->name,
            'last_staff_sender_name' => $staffActivity->first()['staff_name'] ?? null,
            'staff_activity' => $staffActivity,
            'last_message_at' => $conversation->last_message_at?->toISOString(),
            'last_message' => $last ? $last->body : null, 'messages_count' => $conversation->messages_count ?? 0,
            'unread_count' => $unreadCount,
        ];
    }
}
