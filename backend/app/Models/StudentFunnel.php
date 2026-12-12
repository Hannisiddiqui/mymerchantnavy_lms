<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tracks a student's OTP onboarding, details completion, Razorpay checkout start,
 * payment drop-off ("left from payment"), and recovery reminders per course/pass.
 */
class StudentFunnel extends Model
{
    protected $fillable = [
        'user_id',
        'phone',
        'email',
        'name',
        'city',
        'age',
        'page_id',
        'page_slug',
        'page_title',
        'course_slug',
        'course_title',
        'product_id',
        'payment_url',
        'rzp_order_id',
        'rzp_payment_id',
        'amount',
        'stage',
        'otp_verified_at',
        'details_filled_at',
        'payment_initiated_at',
        'left_at_payment',
        'left_at',
        'paid_at',
        'reminder_count',
        'last_reminded_at',
        'last_reminder_channel',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'page_id' => 'integer',
            'age' => 'integer',
            'amount' => 'decimal:2',
            'left_at_payment' => 'boolean',
            'reminder_count' => 'integer',
            'otp_verified_at' => 'datetime',
            'details_filled_at' => 'datetime',
            'payment_initiated_at' => 'datetime',
            'left_at' => 'datetime',
            'paid_at' => 'datetime',
            'last_reminded_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeLeftAtPayment(Builder $query): Builder
    {
        return $query->where('left_at_payment', true)->whereNull('paid_at');
    }

    public function stageLabel(): string
    {
        return match ($this->stage) {
            'otp_sent' => 'OTP Sent',
            'otp_verified' => 'OTP Verified (Account Created)',
            'details_filled' => 'Details Completed',
            'payment_initiated', 'payment_abandoned' => $this->left_at_payment ? 'Left at Payment' : 'Payment Initiated',
            'paid' => 'Paid & Enrolled',
            default => ucfirst(str_replace('_', ' ', (string) $this->stage)),
        };
    }
}

