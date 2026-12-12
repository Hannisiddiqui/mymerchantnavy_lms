<?php

namespace App\Services\Courses;

use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\CourseAssigned;
use Carbon\Carbon;

/**
 * Gives a student access to a course. Courses are given by purchases (WordPress/Razorpay webhook); there is no manual
 * assignment in the admin panel any more. Set $sendCourseEmail false when the caller sends its own purchase e-mail.
 */
class EnrollmentService
{
    /**
     * Assign or enroll a student in a course with automatic calendar-based validity calculation.
     *
     * @return bool false when the student already had this active enrollment (idempotent for webhook retries)
     */
    public function assign(
        User $student,
        Course $course,
        ?Admin $by = null,
        ?\DateTimeInterface $purchaseDate = null,
        string $purchaseType = 'assigned',
        ?string $orderId = null,
        ?string $paymentId = null,
        ?float $amount = null,
        ?\DateTimeInterface $explicitExpiresAt = null,
        ?string $couponCode = null,
        ?float $discountAmount = null,
        bool $sendCourseEmail = true,
        ?bool $includeLmsGuide = null,
    ): bool {
        $actualPurchaseDate = $purchaseDate ? Carbon::parse($purchaseDate) : now();

        // Calculate calendar-based expiry using course validity rules
        $expiresAt = $explicitExpiresAt
            ? Carbon::parse($explicitExpiresAt)
            : $course->calculateExpiry($actualPurchaseDate);

        $isAdminAction = ! $orderId && $by !== null;

        $existing = Enrollment::where('user_id', $student->id)
            ->where('course_id', $course->id)
            ->first();

        if ($existing) {
            // Idempotency: a webhook retry with the same order id changes nothing
            if ($orderId && $existing->order_id === $orderId) {
                return false;
            }

            $wasActive = $existing->isActive();
            $isPurchase = (bool) $orderId;

            // Nothing to do: neither a purchase nor an explicit admin action
            if (! $isPurchase && ! $isAdminAction) {
                return false;
            }

            // Renewal policy (documented in docs/HANDOFF.md):
            //  - a new paid order while the course is still active EXTENDS from the current expiry, so no paid days are lost;
            //    a lifetime enrollment stays lifetime;
            //  - an expired or cancelled enrollment starts again from the new purchase date;
            //  - an admin re-assigning or manually updating uses the explicit expiry or recalculates from now.
            $previous = $existing->expires_at;
            if ($explicitExpiresAt) {
                $newExpiry = Carbon::parse($explicitExpiresAt);
            } elseif ($wasActive && $isPurchase) {
                $newExpiry = $previous === null ? null : $course->calculateExpiry($previous);
            } elseif ($isAdminAction) {
                $newExpiry = ($wasActive && $previous !== null) ? $course->calculateExpiry($previous) : $course->calculateExpiry(now());
            } else {
                $newExpiry = $course->calculateExpiry($actualPurchaseDate);
            }

            $existing->update([
                'purchase_date' => $isAdminAction ? now() : $actualPurchaseDate,
                'expires_at' => $newExpiry,
                'purchase_type' => $isAdminAction ? 'assigned' : $purchaseType,
                'order_id' => $orderId ?? $existing->order_id,
                'payment_id' => $paymentId ?: $existing->payment_id,
                'amount' => $amount ?: $existing->amount,
                'coupon_code' => $couponCode ?: $existing->coupon_code,
                'discount_amount' => $discountAmount ?: $existing->discount_amount,
                'assigned_by' => $isAdminAction ? $by->id : $existing->assigned_by,
                'status' => 'active',
            ]);

            $student->assignStudentCodeIfMissing($actualPurchaseDate);

            ActivityLog::record(
                event: 'enrollment.renewed',
                description: "Course '{$course->title}' ".($isAdminAction ? 'manually updated/assigned by admin' : 'renewed')." for {$student->name} ({$student->email}) until ".($newExpiry ? $newExpiry->format('d M Y') : 'Lifetime').($orderId ? " (Order #{$orderId})" : ' (by admin)').'.',
                subject: $existing,
                properties: [
                    'course_id' => $course->id,
                    'student_id' => $student->id,
                    'order_id' => $orderId,
                    'previous_expires_at' => $previous?->toIso8601String(),
                    'expires_at' => $newExpiry?->toIso8601String(),
                    'purchase_type' => $purchaseType,
                    'policy' => $wasActive && $isPurchase ? 'extended_from_current_expiry' : ($isAdminAction ? 'admin_assigned' : 'restarted'),
                ],
                admin: $by,
                student: $student
            );

            $student->notify(new CourseAssigned($course, $newExpiry, renewed: true, sendEmail: $sendCourseEmail, includeLmsGuide: $includeLmsGuide, isManualAssignment: $isAdminAction));

            return true;
        }
        $enrollment = Enrollment::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'assigned_by' => $by?->id,
            'assigned_at' => now(),
            'purchase_date' => $actualPurchaseDate,
            'expires_at' => $expiresAt,
            'purchase_type' => $purchaseType,
            'order_id' => $orderId,
            'payment_id' => $paymentId,
            'amount' => $amount,
            'coupon_code' => $couponCode,
            'discount_amount' => $discountAmount,
            'status' => 'active',
        ]);

        ActivityLog::record(
            event: 'enrollment.created',
            description: "Enrolled {$student->name} ({$student->email}) in '{$course->title}' ({$purchaseType}) valid until " . ($expiresAt ? $expiresAt->format('d M Y') : 'Lifetime') . ($orderId ? " [Order #{$orderId}]" : '') . '.',
            subject: $enrollment,
            properties: [
                'course_id' => $course->id,
                'student_id' => $student->id,
                'order_id' => $orderId,
                'expires_at' => $expiresAt?->toIso8601String(),
                'purchase_type' => $purchaseType,
            ],
            admin: $by,
            student: $student
        );

        $student->notify(new CourseAssigned($course, $expiresAt, sendEmail: $sendCourseEmail, includeLmsGuide: $includeLmsGuide, isManualAssignment: $isAdminAction));

        return true;
    }

    public function remove(User $student, Course $course, ?Admin $by = null, ?string $reason = null): void
    {
        $enrollment = Enrollment::where('user_id', $student->id)->where('course_id', $course->id)->first();
        if ($enrollment) {
            $enrollment->delete();

            ActivityLog::record(
                event: 'enrollment.removed',
                description: "Revoked access to '{$course->title}' from {$student->name} ({$student->email})" . ($reason ? " (Reason: {$reason})" : '') . '.',
                subject: $course,
                properties: array_filter([
                    'course_id' => $course->id,
                    'student_id' => $student->id,
                    'reason' => $reason,
                ]),
                admin: $by,
                student: $student
            );
        }
    }
}
