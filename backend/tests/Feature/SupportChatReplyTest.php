<?php

namespace Tests\Feature;

use App\Filament\Resources\SupportQueryResource\Pages\ListSupportQueries;
use App\Models\Admin;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class SupportChatReplyTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_bot_asks_the_quick_model_without_the_key_in_the_address(): void
    {
        Setting::set('chatbot_gemini_api_key', 'test-key');
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'AI answer']]]]]])]);

        $this->postJson('/api/v1/support/chat', ['message' => 'Eligibility?'])->assertOk()->assertJson(['reply' => 'AI answer', 'source' => 'ai_gemini']);

        Http::assertSent(fn ($r) => str_contains($r->url(), 'gemini-flash-lite-latest') && ! str_contains($r->url(), 'test-key') && $r->hasHeader('x-goog-api-key', 'test-key'));
    }

    public function test_a_team_reply_reaches_the_students_chat(): void
    {
        Mail::fake();
        $sent = $this->postJson('/api/v1/support/query', ['name' => 'Asha', 'email' => 'asha@example.com', 'message' => 'Need help'])->assertOk();
        $admin = Admin::create(['name' => 'Priya', 'email' => Admin::SUPER_ADMIN_EMAIL, 'password' => 'x', 'role' => 'super_admin']);

        $this->actingAs($admin, 'admin');
        Livewire::test(ListSupportQueries::class)->call('selectQuery', $sent->json('query_id'))->set('chatMessage', 'Sure, tell me more')->call('sendReply');

        $chats = $sent->json('query_id').'.'.$sent->json('chat_key');
        $thread = $this->getJson("/api/v1/support/my-queries?chats={$chats}")->assertOk()->json('data.0.thread');
        $this->assertSame(['admin', 'Sure, tell me more'], [end($thread)['sender'], end($thread)['text']]);
    }
}
