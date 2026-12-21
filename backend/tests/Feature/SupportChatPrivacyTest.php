<?php

namespace Tests\Feature;

use App\Models\SupportQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SupportChatPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_chat_is_readable_only_with_its_key(): void
    {
        Mail::fake();
        $sent = $this->postJson('/api/v1/support/query', ['name' => 'Asha', 'email' => 'asha@example.com', 'message' => 'hello'])->assertOk();
        [$id, $key] = [$sent->json('query_id'), $sent->json('chat_key')];

        $this->getJson('/api/v1/support/my-queries?email=asha@example.com')->assertExactJson(['data' => []]);
        $this->getJson("/api/v1/support/my-queries?chats={$id}.wrong")->assertExactJson(['data' => []]);
        $this->getJson("/api/v1/support/my-queries?chats={$id}.{$key}")->assertJsonPath('data.0.id', $id);

        // a stranger who knows the email and number cannot write into the chat
        $this->postJson('/api/v1/support/query', ['query_id' => $id, 'name' => 'X', 'email' => 'asha@example.com', 'message' => 'intruder'])->assertOk();
        $this->assertStringNotContainsString('intruder', (string) SupportQuery::find($id)->message);

        $this->postJson('/api/v1/support/query', ['query_id' => $id, 'chat_key' => $key, 'name' => 'Asha', 'email' => 'asha@example.com', 'message' => 'more'])->assertOk();
        $this->assertStringContainsString('more', (string) SupportQuery::find($id)->message);
    }
}
