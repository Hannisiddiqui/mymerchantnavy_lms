<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Support\Exceptions\Halt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AccountWipeTest extends TestCase
{
    use RefreshDatabase;

    private function student(): User
    {
        $user = User::create(['email' => 'gone@example.com', 'phone' => '9876543210', 'name' => 'Gone']);
        DB::table('support_queries')->insert(['name' => 'Gone', 'email' => 'GONE@example.com', 'message' => 'hi', 'created_at' => now()]);
        DB::table('student_funnels')->insert(['phone' => '919876543210', 'course_slug' => 'x']);
        DB::table('otp_codes')->insert(['email' => 'gone@example.com', 'code_hash' => 'x', 'expires_at' => now()]);
        DB::table('payments')->insert(['user_id' => $user->id, 'customer_email' => 'gone@example.com', 'item_title' => 'Mock', 'amount_original_paise' => 100, 'amount_paise' => 100]);
        DB::table('support_queries')->insert(['name' => 'Other', 'email' => 'other@example.com', 'message' => 'hi', 'created_at' => now()]);

        return $user;
    }

    public function test_delete_removes_the_student_everywhere(): void
    {
        config(['lms.wipe_external' => true, 'lms.wordpress.secret' => str_repeat('s', 40)]);
        Http::fake([
            '*wipe-student' => Http::response(['ok' => true]),
            '*jsonrpc' => Http::response(['result' => [7]]),
        ]);

        $this->student()->delete();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('student_funnels', 0);
        $this->assertDatabaseCount('otp_codes', 0);
        $this->assertSame(['other@example.com'], DB::table('support_queries')->pluck('email')->all());
        $this->assertNull(DB::table('payments')->value('customer_email'));
        $this->assertSame(0, DB::table('activity_logs')->where('description', 'like', '%gone@%')->count());
        Http::assertSent(fn ($r) => str_contains($r->body(), 'unlink'));
    }

    public function test_nothing_is_deleted_when_the_website_cannot_be_cleared(): void
    {
        config(['lms.wipe_external' => true, 'lms.wordpress.secret' => str_repeat('s', 40)]);
        Http::fake(['*' => Http::response('down', 500)]);
        $user = $this->student();

        try {
            $user->delete();
            $this->fail('the delete should have stopped');
        } catch (Halt) {
        }

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('student_funnels', 1);
    }
}
