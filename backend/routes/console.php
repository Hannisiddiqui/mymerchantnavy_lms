<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
| Scheduled jobs. On the server, one cron line runs them all:
|   * * * * * cd /path/to/backend && php artisan schedule:run >> /dev/null 2>&1
*/

// Submit tests whose time ran out (student closed the browser, lost connection…)
Schedule::command('attempts:auto-submit')->everyMinute()->withoutOverlapping();

// "Live class starting soon" notifications
Schedule::command('live-classes:remind')->everyMinute()->withoutOverlapping();

// Housekeeping
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('model:prune', ['--model' => [\App\Models\OtpCode::class]])->daily();

// Money taken but the browser closed before the LMS heard: give the access now, without waiting for a webhook.
Artisan::command('payments:reconcile', function (\App\Services\Billing\RazorpayClient $razorpay) {
    // shortcut: last 100 payments of two days, page through them if sales pass that
    foreach ($razorpay->paymentsSince(now()->subDays(2)->getTimestamp()) as $p) {
        if (($p['status'] ?? '') !== 'captured' || empty($p['order_id'])) {
            continue;
        }
        $batch = \App\Models\Payment::where('razorpay_order_id', $p['order_id'])->where('status', \App\Models\Payment::CREATED)->first();
        if ($batch && (int) $p['amount'] === $batch->amount_paise) {
            app(\App\Services\Billing\CheckoutService::class)->markPaid($batch, $p['id'], $p['method'] ?? null);
        }
        $notes = (array) ($p['notes'] ?? []);
        if (($notes['source'] ?? '') !== 'lms_free_mock_test') {
            continue;
        }
        $student = \App\Models\User::find($notes['user_id'] ?? 0);
        $course = \App\Models\Course::find($notes['course_id'] ?? 0);
        // any earlier enrolment counts, so access an admin took away is not handed back
        if ($student && $course && ! $student->enrollments()->where('course_id', $course->id)->exists()) {
            app(\App\Services\Courses\EnrollmentService::class)->assign(
                student: $student, course: $course, by: null, purchaseDate: now(), purchaseType: 'paid',
                orderId: $p['order_id'], paymentId: $p['id'], amount: $p['amount'] / 100, sendCourseEmail: false,
            );
        }
    }
});
Schedule::command('payments:reconcile')->everyFiveMinutes()->withoutOverlapping();
