<?php

namespace Tests\Feature;

use App\Models\MessageConversation;
use App\Models\MessageMessage;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LiveChatReliabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The application routes system.* permissions through AuthorizationService.
        // Gate::define() cannot override that central database-backed contract.
        $module = Module::query()->create([
            'name' => 'Messaging Test Module',
            'slug' => 'messaging-test-module',
            'description' => 'Feature-test permissions for Live Chat.',
            'sort_order' => 999,
            'is_system' => false,
            'is_active' => true,
            'state' => 'enabled',
        ]);

        $permissions = collect([
            'system.messaging.view',
            'system.messaging.support',
            'system.messaging.audit.read',
            'system.messaging.internal',
        ])->map(fn (string $slug) => Permission::query()->create([
            'module_id' => $module->id,
            'name' => $slug,
            'slug' => $slug,
            'description' => 'Live Chat feature-test permission.',
        ]));

        $this->staffRole = Role::query()->create([
            'name' => 'Live Chat Test Staff',
            'slug' => 'live-chat-test-staff',
            'description' => 'Role used by Live Chat feature tests.',
            'is_system' => false,
            'is_active' => true,
        ]);
        $this->staffRole->permissions()->attach($permissions->pluck('id')->all());
    }

    private Role $staffRole;

    private function staffUser(): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->roles()->attach($this->staffRole->id);

        return $user;
    }

    private function websiteConversation(array $overrides = []): MessageConversation
    {
        return MessageConversation::query()->create(array_merge([
            'type' => 'website', 'status' => 'open', 'subject' => 'Website support',
            'guest_token_hash' => hash('sha256', Str::random(64)),
            'guest_name' => 'Test Visitor', 'guest_phone' => '01711111111',
        ], $overrides));
    }

    public function test_staff_reply_claims_unassigned_conversation_and_records_assignment(): void
    {
        $staff = $this->staffUser();
        $conversation = $this->websiteConversation();
        $requestId = (string) Str::uuid();

        $this->actingAs($staff)->postJson("/api/v1/backend/messaging/conversations/{$conversation->id}/messages", [
            'message' => 'We are checking this for you.', 'request_id' => $requestId,
        ])->assertCreated();

        $this->assertDatabaseHas('message_conversations', ['id' => $conversation->id, 'assigned_to' => $staff->id]);
        $this->assertDatabaseHas('message_conversation_assignment_logs', [
            'conversation_id' => $conversation->id, 'assigned_to' => $staff->id,
            'assigned_by' => $staff->id, 'action' => 'claimed_on_reply',
        ]);
        $this->assertDatabaseHas('message_messages', [
            'conversation_id' => $conversation->id, 'sender_type' => 'staff',
            'sender_id' => $staff->id, 'client_request_id' => $requestId,
        ]);
    }

    public function test_closed_conversation_rejects_new_messages_but_allows_exact_retry(): void
    {
        $staff = $this->staffUser();
        $conversation = $this->websiteConversation(['assigned_to' => $staff->id]);
        $requestId = (string) Str::uuid();
        $url = "/api/v1/backend/messaging/conversations/{$conversation->id}/messages";

        $this->actingAs($staff)->postJson($url, ['message' => 'Accepted before closure.', 'request_id' => $requestId])->assertCreated();
        $conversation->forceFill(['status' => 'closed'])->save();
        $this->actingAs($staff)->postJson($url, ['message' => 'Accepted before closure.', 'request_id' => $requestId])->assertOk();
        $this->actingAs($staff)->postJson($url, ['message' => 'New message after closure.', 'request_id' => (string) Str::uuid()])->assertStatus(409);

        $this->assertSame(1, MessageMessage::query()->where('conversation_id', $conversation->id)->where('sender_type', 'staff')->count());
    }

    public function test_staff_idempotency_key_cannot_be_reused_for_different_content(): void
    {
        $staff = $this->staffUser();
        $conversation = $this->websiteConversation(['assigned_to' => $staff->id]);
        $requestId = (string) Str::uuid();
        $url = "/api/v1/backend/messaging/conversations/{$conversation->id}/messages";

        $this->actingAs($staff)->postJson($url, ['message' => 'Original message.', 'request_id' => $requestId])->assertCreated();
        $this->actingAs($staff)->postJson($url, ['message' => 'Altered message.', 'request_id' => $requestId])->assertStatus(409);
        $this->assertSame(1, MessageMessage::query()->where('conversation_id', $conversation->id)->where('sender_type', 'staff')->count());
    }

    public function test_privileged_audit_read_does_not_mark_customer_message_as_read(): void
    {
        $auditor = $this->staffUser();
        $conversation = $this->websiteConversation();
        $message = new MessageMessage(['sender_type' => 'guest', 'sender_id' => null, 'sender_name' => 'Test Visitor']);
        $message->body = 'A private customer message.';
        $message->delivered_at = now();
        $conversation->messages()->save($message);

        $this->actingAs($auditor)->getJson("/api/v1/backend/messaging/conversations/{$conversation->id}/messages?privileged=1&reason=Security%20investigation%20ticket")->assertOk();
        $this->assertDatabaseHas('message_privileged_access_logs', [
            'conversation_id' => $conversation->id, 'user_id' => $auditor->id,
            'action' => 'read_content', 'reason' => 'Security investigation ticket',
        ]);
        $this->assertDatabaseHas('message_messages', ['id' => $message->id, 'read_at' => null]);
    }

    public function test_staff_cannot_reply_to_conversation_assigned_to_another_agent(): void
    {
        $staff = $this->staffUser();
        $otherStaff = $this->staffUser();
        $conversation = $this->websiteConversation(['assigned_to' => $otherStaff->id]);

        $this->actingAs($staff)->postJson("/api/v1/backend/messaging/conversations/{$conversation->id}/messages", [
            'message' => 'Attempted assignment bypass.', 'request_id' => (string) Str::uuid(),
        ])->assertStatus(409);
        $this->assertDatabaseMissing('message_messages', [
            'conversation_id' => $conversation->id, 'sender_type' => 'staff', 'sender_id' => $staff->id,
        ]);
    }

    public function test_guest_session_cannot_read_another_visitors_conversation(): void
    {
        $ownerToken = Str::random(64);
        $conversation = $this->websiteConversation(['guest_token_hash' => hash('sha256', $ownerToken)]);

        $this->withSession(['support_guest_token' => $ownerToken])
            ->getJson("/api/v1/storefront/support-chat/messages?conversation_id={$conversation->id}")
            ->assertOk();

        $this->withSession(['support_guest_token' => Str::random(64)])
            ->getJson("/api/v1/storefront/support-chat/messages?conversation_id={$conversation->id}")
            ->assertNotFound();
    }

    public function test_guest_message_retry_is_idempotent_and_payload_reuse_is_rejected(): void
    {
        $guestToken = Str::random(64);
        $conversation = $this->websiteConversation(['guest_token_hash' => hash('sha256', $guestToken)]);
        $requestId = (string) Str::uuid();
        $url = '/api/v1/storefront/support-chat/messages';
        $payload = ['conversation_id' => $conversation->id, 'message' => 'Please help with my order.', 'request_id' => $requestId];

        $this->withSession(['support_guest_token' => $guestToken])->postJson($url, $payload)->assertCreated();
        $this->withSession(['support_guest_token' => $guestToken])->postJson($url, $payload)->assertOk();
        $this->withSession(['support_guest_token' => $guestToken])->postJson($url, array_merge($payload, ['message' => 'A different message.']))->assertStatus(409);

        $this->assertSame(1, MessageMessage::query()->where('conversation_id', $conversation->id)->where('sender_type', 'guest')->count());
    }

}
