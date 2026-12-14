<?php

use App\Http\Controllers\Api\V1\AttemptController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BatchController;
use App\Http\Controllers\Api\V1\CheckoutController;
use App\Http\Controllers\Api\V1\ContentController;
use App\Http\Controllers\Api\V1\CourseController;
use App\Http\Controllers\Api\V1\CustomPageController;
use App\Http\Controllers\Api\V1\DoubtController;
use App\Http\Controllers\Api\V1\FreeCatalogController;
use App\Http\Controllers\Api\V1\NoteController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PdfPageController;
use App\Http\Controllers\Api\V1\PerformanceController;
use App\Http\Controllers\Api\V1\PhoneValidationController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\QuestionReportController;
use App\Http\Controllers\Api\V1\StoreController;
use App\Http\Controllers\Api\V1\SupportController;
use App\Http\Controllers\Api\V1\TestController;
use App\Http\Controllers\Api\V1\TwoFactorController;
use App\Http\Controllers\Api\V1\WordPressController;
use App\Http\Middleware\VerifyWordPressSignature;
use Illuminate\Support\Facades\Route;

/*
| Student API — https://api.mymerchantnavy.com/api/v1/...
| Used by the student app (student-app/src/lib/api) and later the mobile apps.
| Every response is JSON shaped as { "data": ... }.
| Full endpoint list: docs/PLAN.md section 8.
*/

Route::prefix('v1')->group(function () {
    // ---- Student Batches Store & Unified Razorpay Config ----
    Route::get('payments/config', [BatchController::class, 'paymentConfig']);
    // Razorpay tells us a payment went through (the app's course purchases)
    Route::post('payments/webhook/razorpay', [PaymentController::class, 'webhook'])->middleware('throttle:120,1');
    Route::get('batches/config', [BatchController::class, 'config']);
    Route::get('batches', [BatchController::class, 'index']);
    Route::get('batches/{slug}', [BatchController::class, 'show']);

    // ---- Free & ₹1 Mock Tests Catalog (Beta-gated) ----
    Route::get('free-catalog', [FreeCatalogController::class, 'index']);
    Route::get('free-catalog/{slug}', [FreeCatalogController::class, 'show']);
    Route::middleware('throttle:otp')->group(function () {
        Route::post('free-catalog/checkout/otp-send', [FreeCatalogController::class, 'sendCheckoutOtp']);
        Route::post('free-catalog/checkout/otp-verify', [FreeCatalogController::class, 'verifyCheckoutOtp']);
    });
    Route::post('free-catalog/checkout/identify', [FreeCatalogController::class, 'identifyOrRegister'])->middleware('throttle:20,1');

    // ---- In-Built Custom Pages & Builder ----
    Route::get('custom-pages', [CustomPageController::class, 'index']);
    Route::get('custom-pages/{slug}', [CustomPageController::class, 'show']);

    // ---- Student Support & Chatbot ----
    Route::get('support/config', [SupportController::class, 'config']);
    Route::get('support/my-queries', [SupportController::class, 'myQueries']);
    Route::get('page-visibility', [SupportController::class, 'pageVisibility']);
    Route::post('support/query', [SupportController::class, 'sendQuery'])->middleware('throttle:6,1');
    Route::post('support/chat', [SupportController::class, 'chat'])->middleware('throttle:30,1');

    // ---- Beta Features & One-Click Approval (LMS & Admin) ----
    Route::get('beta/status', [DoubtController::class, 'betaStatus']);
    Route::post('beta/approve-doubts', [DoubtController::class, 'approveDoubts']);
    Route::post('beta/toggle-doubts', [DoubtController::class, 'toggleDoubts']);

    // ---- Phone Validation (WordPress Forms & Integrations) ----
    Route::post('phone/validate', [PhoneValidationController::class, 'validatePhone'])->middleware('throttle:60,1');
    Route::post('leads/maintenance-capture', [ProfileController::class, 'maintenanceLead'])->middleware('throttle:20,1');

    // ---- Login (public, rate-limited) ----
    Route::get('auth/config', [AuthController::class, 'config']);
    Route::middleware('throttle:otp')->group(function () {
        Route::post('auth/otp/send', [AuthController::class, 'sendOtp']);
        Route::post('auth/otp/verify', [AuthController::class, 'verifyOtp']);
        Route::post('auth/2fa/challenge', [TwoFactorController::class, 'challenge']);
    });

    // ---- WordPress link (docs/WORDPRESS.md): signed messages from the shop, and the one-time sign-in link ----
    Route::post('auth/sso', [WordPressController::class, 'sso'])->middleware('throttle:otp');
    Route::prefix('integrations/wordpress')->middleware([VerifyWordPressSignature::class, 'throttle:120,1'])->group(function () {
        Route::match(['get', 'post'], 'config', [WordPressController::class, 'syncConfig']);
        Route::post('student', [WordPressController::class, 'student']);
        Route::post('enroll', [WordPressController::class, 'enroll']);
        Route::post('check', [WordPressController::class, 'check']);
        Route::post('quote', [WordPressController::class, 'quote']);

        // Unified Hub: Phone OTP -> Smart Funnel Lookup -> Drop-off Sync & Recovery
        Route::post('otp/send', [WordPressController::class, 'sendPhoneOtp']);
        Route::post('otp/verify', [WordPressController::class, 'verifyPhoneOtp']);
        Route::post('funnel/stage', [WordPressController::class, 'recordFunnelStage']);
        Route::post('hub/students', [WordPressController::class, 'hubStudents']);
        Route::post('hub/student/update', [WordPressController::class, 'hubUpdateStudent']);
        Route::post('hub/reminder', [WordPressController::class, 'hubSendReminder']);
    });

    // ---- Protected PDF page images: signed, expiring link (an <img> tag can't send the login token) ----
    Route::get('pdf-pages/{content}/{page}', [PdfPageController::class, 'show'])
        ->whereNumber(['content', 'page'])->middleware('signed')->name('pdf.page');

    // ---- Logged-in student ----
    Route::middleware(['auth:sanctum', \App\Http\Middleware\EnforceStudentTwoFactor::class, 'throttle:api'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);

        // Profile & devices & in-app purchases
        Route::post('batches/{slug}/razorpay/order', [BatchController::class, 'createRazorpayOrder'])->middleware('throttle:20,1');
        Route::post('batches/{slug}/razorpay/verify', [BatchController::class, 'verifyRazorpayOrder'])->middleware('throttle:20,1');
        Route::post('free-catalog/{slug}/enroll-free', [FreeCatalogController::class, 'enrollFree'])->middleware('throttle:20,1');
        Route::post('free-catalog/{slug}/razorpay/order', [FreeCatalogController::class, 'createRazorpayOrder'])->middleware('throttle:20,1');
        Route::post('free-catalog/{slug}/razorpay/verify', [FreeCatalogController::class, 'verifyRazorpayOrder'])->middleware('throttle:20,1');
        // Buying a course in the app (Razorpay), and the student's payments / receipts
        Route::get('store/courses', [StoreController::class, 'courses']);
        Route::get('store/courses/{id}/outline', [StoreController::class, 'outline'])->whereNumber('id');
        Route::post('checkout/quote', [CheckoutController::class, 'quote'])->middleware('throttle:60,1');
        Route::post('checkout/order', [CheckoutController::class, 'order'])->middleware('throttle:20,1');
        Route::post('checkout/verify', [CheckoutController::class, 'verify'])->middleware('throttle:30,1');
        Route::get('payments', [PaymentController::class, 'index']);
        Route::get('payments/{id}/receipt', [PaymentController::class, 'receipt'])->whereNumber('id');

        Route::get('me', [ProfileController::class, 'show']);
        Route::put('me', [ProfileController::class, 'update']);
        Route::get('me/two-factor', [TwoFactorController::class, 'status']);
        Route::post('me/two-factor/setup', [TwoFactorController::class, 'setup'])->middleware('throttle:10,1');
        Route::post('me/two-factor/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:10,1');
        Route::post('me/two-factor/disable', [TwoFactorController::class, 'disable'])->middleware('throttle:10,1');
        Route::get('me/devices', [ProfileController::class, 'devices']);
        Route::delete('me/devices/{id}', [ProfileController::class, 'destroyDevice'])->whereNumber('id');

        // Learning: courses → subjects → content
        Route::get('courses', [CourseController::class, 'index']);
        Route::get('courses/{id}', [CourseController::class, 'show'])->whereNumber('id');
        Route::get('subjects/{id}', [CourseController::class, 'subject'])->whereNumber('id');
        Route::get('contents/{id}', [ContentController::class, 'show'])->whereNumber('id');
        Route::post('contents/{id}/complete', [ContentController::class, 'complete'])->whereNumber('id');
        Route::get('contents/{id}/pages', [ContentController::class, 'pages'])->whereNumber('id');
        Route::post('contents/{id}/submission', [ContentController::class, 'submitAssignment'])->whereNumber('id');

        // The student's own notes on what they read or watch
        Route::get('contents/{id}/notes', [NoteController::class, 'forContent'])->whereNumber('id');
        Route::post('contents/{id}/notes', [NoteController::class, 'store'])->whereNumber('id')->middleware('throttle:60,1');
        Route::get('notes', [NoteController::class, 'index']);
        Route::put('notes/{id}', [NoteController::class, 'update'])->whereNumber('id')->middleware('throttle:60,1');
        Route::delete('notes/{id}', [NoteController::class, 'destroy'])->whereNumber('id');

        // Tests
        Route::get('mock-tests', [TestController::class, 'mockTests']);
        Route::get('tests/{id}', [TestController::class, 'show'])->whereNumber('id');
        Route::post('tests/{test}/attempts', [AttemptController::class, 'start'])->whereNumber('test');
        Route::put('attempts/{attempt}/answers/{question}', [AttemptController::class, 'saveAnswer'])->whereNumber('question');
        Route::post('attempts/{attempt}/submit', [AttemptController::class, 'submit']);
        Route::get('attempts/{attempt}/result', [AttemptController::class, 'result']);
        Route::post('attempts/{attempt}/questions/{question}/report', [QuestionReportController::class, 'store'])
            ->whereNumber('question')->middleware('throttle:30,1');

        // Results and the performance dashboard
        Route::get('results', [AttemptController::class, 'index']);
        Route::get('performance', [PerformanceController::class, 'show']);

        // Doubts (Beta toggleable)
        Route::prefix('doubts')->group(function () {
            Route::get('meta', [DoubtController::class, 'meta']);
            Route::get('/', [DoubtController::class, 'index']);
            Route::post('/', [DoubtController::class, 'store'])->middleware('throttle:20,1');
            Route::get('{id}', [DoubtController::class, 'show'])->whereNumber('id');
            Route::post('{id}/reply', [DoubtController::class, 'reply'])->whereNumber('id')->middleware('throttle:30,1');
        });

        // Notifications
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read', [NotificationController::class, 'markAllRead']);
    });
});
