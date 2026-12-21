<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\User;
use App\Services\WordPress\WordPressLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaidStudentAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_phone_held_by_another_account_does_not_block_the_new_one(): void
    {
        User::create(['email' => 'first@example.com', 'name' => 'First', 'phone' => '9876543210']);
        $new = app(WordPressLink::class)->student('second@example.com', 'Second', '9876543210');

        $this->assertTrue($new->exists);
        $this->assertNull($new->phone);
    }

    public function test_an_empty_phone_only_record_becomes_the_buyers_account(): void
    {
        $shell = User::create(['phone' => '9876543210', 'name' => 'Student 3210']);
        $user = app(WordPressLink::class)->student('buyer@example.com', 'Buyer', '9876543210');

        $this->assertSame($shell->id, $user->id);
        $this->assertSame(['buyer@example.com', 'Buyer'], [$user->email, $user->name]);
    }

    public function test_a_captured_payment_nobody_confirmed_gives_the_course(): void
    {
        config(['lms.billing.razorpay_key_id' => 'rzp_test_x', 'lms.billing.razorpay_key_secret' => 'y']);
        $student = User::create(['email' => 'paid@example.com', 'name' => 'Paid']);
        $course = Course::create(['title' => 'Mock', 'slug' => 'mock']);
        Http::fake(['*/payments*' => Http::response(['items' => [[
            'id' => 'pay_1', 'order_id' => 'order_1', 'status' => 'captured', 'amount' => 100,
            'notes' => ['source' => 'lms_free_mock_test', 'user_id' => (string) $student->id, 'course_id' => (string) $course->id],
        ]]])]);

        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->artisan('payments:reconcile')->assertSuccessful();

        $this->assertSame(1, $student->enrollments()->where('course_id', $course->id)->count());
    }
}
