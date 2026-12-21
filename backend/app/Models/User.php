<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\HasApiTokens;

/**
 * A STUDENT. Logs in with email + a one-time code (or phone + OTP when LMS_LOGIN_METHOD=phone); each login creates a
 * Sanctum token (one per device).
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'student_code',
        'wordpress_user_id',
        'phone',
        'city',
        'age',
        'name',
        'nickname',
        'email',
        'email_verified_at',
        'phone_verified_at',
        'target_exam',
        'attempt_year',
        'profile_completed_at',
        'is_active',
    ];

    protected $hidden = ['remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_step'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return [
            'age' => 'integer',
            'attempt_year' => 'integer',
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'profile_completed_at' => 'datetime',
            'is_active' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /** Real students only: the preview accounts admins use to look at the student site are left out of counts and reports. */
    public function scopeReal($query)
    {
        return $query->where('users.is_preview', false);
    }

    protected static function booted(): void
    {
        static::deleting(function (self $student) {
            if (! $student->is_preview) {
                app(\App\Services\Student\AccountWipe::class)->wipe($student);
            }
        });

        // Switching a student to inactive also ends every session they have open, so the block takes effect at once.
        static::updated(function (self $student) {
            if ($student->wasChanged('is_active') && ! $student->is_active) {
                $student->tokens()->delete();
            }
        });
    }

    /**
     * Assign a permanent MMNYYMMNNNN student ID on first course purchase/enrollment.
     * Students who only register without purchasing a course keep student_code = null.
     */
    public function assignStudentCodeIfMissing(?\DateTimeInterface $purchaseAt = null): ?string
    {
        if (! Schema::hasColumn('users', 'student_code')) {
            return null;
        }

        if ($this->is_preview || str_contains((string) $this->email, '@preview.')) {
            return null;
        }

        if (filled($this->student_code)) {
            return $this->student_code;
        }

        return Cache::lock('mmn_assign_student_code', 5)->block(5, function () use ($purchaseAt) {
            $fresh = self::query()->find($this->id);
            if (! $fresh || filled($fresh->student_code)) {
                return $fresh?->student_code;
            }

            return DB::transaction(function () use ($fresh, $purchaseAt) {
                $maxSeq = DB::table('users')
                    ->whereNotNull('student_code')
                    ->pluck('student_code')
                    ->map(function ($code) {
                        if (preg_match('/^MMN\d{4}(\d+)$/', (string) $code, $m)) {
                            return (int) $m[1];
                        }

                        return 0;
                    })
                    ->max();

                $nextSeq = ((int) ($maxSeq ?? 0)) + 1;
                $dt = $purchaseAt
                    ? \Carbon\Carbon::parse($purchaseAt)->setTimezone('Asia/Kolkata')
                    : now('Asia/Kolkata');

                $code = 'MMN'.$dt->format('ym').str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
                $fresh->forceFill(['student_code' => $code])->saveQuietly();
                $this->student_code = $code;

                return $code;
            });
        });
    }

    public function batches(): BelongsToMany
    {
        return $this->belongsToMany(Batch::class, 'batch_user')
            ->withPivot('enrolled_at', 'expires_at')
            ->withTimestamps();
    }

    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'enrollments')
            ->withPivot([
                'assigned_at',
                'assigned_by',
                'purchase_date',
                'expires_at',
                'purchase_type',
                'order_id',
                'payment_id',
                'amount',
                'status',
            ])
            ->withTimestamps();
    }

    /** Whether this account has non-expiring course access (admin preview or matching Admin email). */
    public function hasNonExpiringAccess(): bool
    {
        if ($this->is_preview) {
            return true;
        }

        return filled($this->email) && Admin::where('email', $this->email)->exists();
    }

    public function activeCourses(): BelongsToMany
    {
        $query = $this->courses()
            ->where('enrollments.status', '!=', 'cancelled');

        if (! $this->hasNonExpiringAccess()) {
            $query->where(function (Builder $q) {
                $q->whereNull('enrollments.expires_at')
                    ->orWhere('enrollments.expires_at', '>', now());
            });
        }

        return $query;
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function doubts(): HasMany
    {
        return $this->hasMany(Doubt::class, 'student_id');
    }

    public function activeEnrollments(): HasMany
    {
        return $this->enrollments()->active();
    }

    /** Automatically returns inferred target exam from purchased courses if not explicitly set. */
    public function getTargetExamAttribute(?string $value): ?string
    {
        if (filled($value)) {
            return $value;
        }

        try {
            $firstCourse = $this->activeCourses()->first();
            if ($firstCourse) {
                return \App\Services\WordPress\WordPressLink::inferTargetExam($firstCourse->title);
            }
        } catch (\Throwable) {
            // fallback gracefully
        }

        return null;
    }

    /** Returns human-friendly display name, cleanly formatted from email or phone if name is not set. */
    public function getDisplayNameAttribute(): string
    {
        if (filled($this->name)) {
            return $this->name;
        }

        if (filled($this->email)) {
            $prefix = explode('@', $this->email)[0];
            $clean = ucwords(str_replace(['.', '_', '-'], ' ', preg_replace('/[0-9]+$/', '', $prefix)));
            return filled($clean) ? $clean : $prefix;
        }

        if (filled($this->phone)) {
            return $this->phone;
        }

        return 'Student #' . $this->id;
    }

    public function expiredEnrollments(): HasMany
    {
        return $this->enrollments()->expired();
    }

    /** Query scopes for filtering students */
    public function scopeWithPaidEnrollment(Builder $query): Builder
    {
        return $query->whereHas('enrollments', fn (Builder $q) => $q->where('purchase_type', 'paid'));
    }

    public function scopeWithFreeEnrollment(Builder $query): Builder
    {
        return $query->whereHas('enrollments', fn (Builder $q) => $q->where('purchase_type', 'free'));
    }

    public function scopeWithoutCourses(Builder $query): Builder
    {
        return $query->whereDoesntHave('enrollments');
    }

    public function scopeWithActiveEnrollment(Builder $query): Builder
    {
        return $query->whereHas('enrollments', fn (Builder $q) => $q->active());
    }

    public function scopeWithExpiredEnrollment(Builder $query): Builder
    {
        return $query->whereHas('enrollments', fn (Builder $q) => $q->expired());
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(TestAttempt::class);
    }

    public function funnels(): HasMany
    {
        return $this->hasMany(StudentFunnel::class);
    }

    /** What identifies the student on screen: their login (email, or phone when logging in by SMS). */
    public function loginId(): string
    {
        return (string) (config('lms.login_method') === 'phone' ? ($this->phone ?: $this->email) : ($this->email ?: $this->phone));
    }

    public function needsProfile(): bool
    {
        return $this->profile_completed_at === null
            || blank($this->name)
            || blank($this->email)
            || blank($this->phone);
    }

    /** Where email notifications go. */
    public function routeNotificationForMail(): ?string
    {
        return $this->email;
    }
}
