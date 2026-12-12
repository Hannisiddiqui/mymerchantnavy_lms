<?php

namespace App\Filament\Support;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Services\Courses\EnrollmentService;
use Carbon\Carbon;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;

/**
 * Super Admin Manual Course Assignment Suite:
 * - forStudent($studentClosure): Single student row action or relation manager action
 * - global(): Header action on ListStudents or ListEnrollments with student search
 * - bulk(): Bulk action on StudentResource table
 * - forCourse($courseClosure): Header action on Course StudentsRelationManager
 */
class AssignCourseAction
{
    /**
     * Common validity selection schema components.
     */
    public static function validitySchema(): array
    {
        return [
            Select::make('validity_type')
                ->label('Access Validity')
                ->options([
                    'course_default' => 'Course Default Validity',
                    '1_month'        => '1 Calendar Month',
                    '3_months'       => '3 Calendar Months',
                    '6_months'       => '6 Calendar Months',
                    '1_year'         => '1 Calendar Year',
                    'lifetime'       => 'Lifetime Access (No Expiry)',
                    'custom_date'    => 'Specific Fixed Expiry Date',
                ])
                ->default('course_default')
                ->required()
                ->live()
                ->helperText('Defines how long the student will maintain active access to the assigned course.'),

            DatePicker::make('explicit_expires_at')
                ->label('Specific Expiry Date')
                ->visible(fn ($get) => $get('validity_type') === 'custom_date')
                ->required(fn ($get) => $get('validity_type') === 'custom_date')
                ->minDate(now())
                ->helperText('Exact calendar date when access will expire.'),

            Toggle::make('send_email')
                ->label('Send Confirmation Email to Student')
                ->default(true)
                ->inline(false)
                ->live()
                ->helperText('Sends an email and in-app dashboard notification with the course access link.'),

            Toggle::make('include_lms_guide')
                ->label('Include New LMS Access Guide in Email')
                ->default(fn () => \App\Models\Setting::get('lms_access_guide_target', 'manual_only') !== 'disabled')
                ->inline(false)
                ->visible(fn ($get) => (bool) ($get('send_email') ?? true))
                ->helperText('Includes step-by-step instructions on logging in with OTP, accessing lectures & notes, mobile/desktop tips, and support.'),

            TextInput::make('admin_note')
                ->label('Reason / Admin Note (Optional)')
                ->placeholder('e.g. Manually granted by Super Admin / Scholarship / Offline payment')
                ->maxLength(255),
        ];
    }

    /**
     * Resolve explicit expiry Carbon instance from form data.
     */
    public static function resolveExpiry(Course $course, string $validityType, ?string $customDate = null): ?Carbon
    {
        return match ($validityType) {
            '1_month'     => now()->addMonthsNoOverflow(1),
            '3_months'    => now()->addMonthsNoOverflow(3),
            '6_months'    => now()->addMonthsNoOverflow(6),
            '1_year'      => now()->addYearsNoOverflow(1),
            'lifetime'    => null,
            'custom_date' => filled($customDate) ? Carbon::parse($customDate)->endOfDay() : null,
            default       => $course->calculateExpiry(now()),
        };
    }

    /**
     * Row action to extend or update an existing enrollment's expiry date (including Lifetime / Never Expires).
     *
     * @param  Closure(mixed): ?Enrollment  $resolveEnrollment
     */
    public static function extendValidity(Closure $resolveEnrollment): Action
    {
        return Action::make('extend_validity')
            ->label('Extend Date')
            ->icon('heroicon-o-calendar-days')
            ->color('info')
            ->visible(fn () => auth('admin')->user()?->isSuperAdmin() || auth('admin')->user()?->hasPermission('manage_students'))
            ->modalHeading(function ($record) use ($resolveEnrollment) {
                $enrollment = $resolveEnrollment($record);
                $courseTitle = $enrollment?->course?->title ?? 'Course';

                return "Extend / Edit Validity — {$courseTitle}";
            })
            ->modalDescription(function ($record) use ($resolveEnrollment) {
                $enrollment = $resolveEnrollment($record);
                $current = $enrollment?->expires_at ? $enrollment->expires_at->format('d M Y') : 'Lifetime (Never Expires)';

                return "Current validity: {$current}. Extending adds time from the later of today or the current expiry date.";
            })
            ->form([
                Select::make('extension_type')
                    ->label('Validity Action')
                    ->options([
                        '1_month'     => 'Extend by +1 Month',
                        '3_months'    => 'Extend by +3 Months',
                        '6_months'    => 'Extend by +6 Months',
                        '1_year'      => 'Extend by +1 Year',
                        'custom_date' => 'Set Specific Expiry Date',
                        'lifetime'    => 'Make Lifetime (Never Expires)',
                    ])
                    ->default('1_month')
                    ->required()
                    ->live(),
                DatePicker::make('custom_expires_at')
                    ->label('Specific Expiry Date')
                    ->visible(fn ($get) => $get('extension_type') === 'custom_date')
                    ->required(fn ($get) => $get('extension_type') === 'custom_date')
                    ->minDate(now()->startOfDay()),
            ])
            ->modalSubmitActionLabel('Update Validity')
            ->action(function ($record, array $data) use ($resolveEnrollment) {
                $enrollment = $resolveEnrollment($record);
                if (! $enrollment) {
                    return;
                }

                $base = ($enrollment->expires_at && $enrollment->expires_at->isFuture())
                    ? $enrollment->expires_at->copy()
                    : now();

                $newExpiry = match ($data['extension_type']) {
                    '1_month'     => $base->addMonthsNoOverflow(1),
                    '3_months'    => $base->addMonthsNoOverflow(3),
                    '6_months'    => $base->addMonthsNoOverflow(6),
                    '1_year'      => $base->addYearsNoOverflow(1),
                    'custom_date' => Carbon::parse($data['custom_expires_at'])->endOfDay(),
                    'lifetime'    => null,
                    default       => $base,
                };

                $previous = $enrollment->expires_at;
                $enrollment->update([
                    'expires_at' => $newExpiry,
                    'status' => 'active',
                ]);

                \App\Models\ActivityLog::record(
                    event: 'enrollment.validity_extended',
                    description: "Validity for '{$enrollment->course?->title}' updated for {$enrollment->user?->name} ({$enrollment->user?->email}) to " . ($newExpiry ? $newExpiry->format('d M Y') : 'Lifetime') . '.',
                    subject: $enrollment,
                    properties: [
                        'course_id' => $enrollment->course_id,
                        'student_id' => $enrollment->user_id,
                        'previous_expires_at' => $previous?->toIso8601String(),
                        'expires_at' => $newExpiry?->toIso8601String(),
                    ],
                    admin: auth('admin')->user(),
                    student: $enrollment->user,
                );

                Notification::make()
                    ->title('Course validity updated')
                    ->body('Valid until: ' . ($newExpiry ? $newExpiry->format('d M Y') : 'Lifetime (Never Expires)'))
                    ->success()
                    ->send();
            });
    }

    /**
     * Row or relation manager action for a specific student.
     *
     * @param  Closure(Action): User|null  $student
     */
    public static function forStudent(?Closure $student = null): Action
    {
        return Action::make('assign_course')
            ->label('Assign course')
            ->icon('heroicon-o-academic-cap')
            ->color('success')
            ->visible(fn () => auth('admin')->user()?->isSuperAdmin() || auth('admin')->user()?->hasPermission('manage_students'))
            ->modalHeading(function (Action $action, ?User $record = null) use ($student) {
                $u = $record ?? ($student ? $student($action) : $action->getRecord());
                $name = $u ? ($u->name ?: ($u->display_name ?: $u->email)) : 'Student';
                return "Assign Course to {$name}";
            })
            ->modalDescription(function (Action $action, ?User $record = null) use ($student) {
                $u = $record ?? ($student ? $student($action) : $action->getRecord());
                if (! $u) {
                    return 'Grant course access.';
                }
                $activeCourses = $u->courses()->orderBy('title')->pluck('title');
                return $activeCourses->isEmpty()
                    ? 'Grant access to one or more courses with custom validity periods.'
                    : 'Currently enrolled in: ' . $activeCourses->implode(', ') . '. Select course(s) to assign or extend.';
            })
            ->modalSubmitActionLabel('Assign Course')
            ->modalWidth('lg')
            ->schema(fn (Action $action, ?User $record = null) => array_merge([
                Select::make('course_ids')
                    ->label('Course(s) to Assign')
                    ->options(function () use ($student, $action, $record) {
                        $u = $record ?? ($student ? $student($action) : $action->getRecord());
                        $enrolledIds = $u ? $u->enrollments()->pluck('course_id')->toArray() : [];

                        return Course::where('is_active', true)
                            ->orderBy('title')
                            ->get()
                            ->mapWithKeys(function (Course $c) use ($enrolledIds) {
                                $label = $c->title;
                                if (in_array($c->id, $enrolledIds, true)) {
                                    $label .= ' (Already Enrolled - Re-assigning updates/extends)';
                                }
                                return [$c->id => $label];
                            });
                    })
                    ->multiple()
                    ->required()
                    ->searchable()
                    ->preload()
                    ->helperText('Select one or multiple courses to grant access to.'),
            ], self::validitySchema()))
            ->action(function (array $data, Action $action, ?User $record = null) use ($student) {
                $user = $record ?? ($student ? $student($action) : $action->getRecord());
                if (! $user) {
                    return;
                }
                $admin = auth('admin')->user();
                $courseIds = (array) ($data['course_ids'] ?? []);
                $validityType = $data['validity_type'] ?? 'course_default';
                $customDate = $data['explicit_expires_at'] ?? null;
                $sendEmail = (bool) ($data['send_email'] ?? true);
                $includeLmsGuide = (bool) ($data['include_lms_guide'] ?? true);

                $courses = Course::findMany($courseIds);
                $assignedCount = 0;

                foreach ($courses as $course) {
                    $expiresAt = self::resolveExpiry($course, $validityType, $customDate);

                    $success = app(EnrollmentService::class)->assign(
                        student: $user,
                        course: $course,
                        by: $admin,
                        purchaseDate: now(),
                        purchaseType: 'assigned',
                        explicitExpiresAt: $expiresAt,
                        sendCourseEmail: $sendEmail,
                        includeLmsGuide: $includeLmsGuide,
                    );

                    if ($success) {
                        $assignedCount++;
                    }
                }

                $studentName = $user->name ?: ($user->display_name ?: $user->email);
                Notification::make()
                    ->title("{$assignedCount} course(s) assigned successfully")
                    ->body("Access granted to {$studentName}." . ($sendEmail ? ' Student notified.' : ''))
                    ->success()
                    ->send();
            });
    }

    /**
     * Backward-compatible alias for existing callers like StudentsWaiting widget.
     *
     * @param  Closure(Action): User|null  $student
     */
    public static function make(?Closure $student = null): Action
    {
        return self::forStudent($student);
    }

    /**
     * Global Header Action for ListStudents or ListEnrollments pages.
     */
    public static function global(): Action
    {
        return Action::make('manual_assign_course')
            ->label('Assign course')
            ->icon('heroicon-o-academic-cap')
            ->color('success')
            ->visible(fn () => auth('admin')->user()?->isSuperAdmin() || auth('admin')->user()?->hasPermission('manage_students'))
            ->modalHeading('Manual Course Assignment')
            ->modalDescription('Manually enroll any student in one or more courses with custom validity.')
            ->modalSubmitActionLabel('Assign Course')
            ->modalWidth('lg')
            ->schema(array_merge([
                Select::make('user_id')
                    ->label('Select Student')
                    ->required()
                    ->searchable()
                    ->getSearchResultsUsing(function (string $search) {
                        return User::query()->real()
                            ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%")
                                ->orWhere('phone', 'like', "%{$search}%"))
                            ->limit(30)
                            ->get()
                            ->mapWithKeys(fn (User $u) => [
                                $u->id => ($u->name ?: $u->display_name ?: 'Student') . " ({$u->email}" . ($u->phone ? " • {$u->phone}" : '') . ")",
                            ]);
                    })
                    ->getOptionLabelUsing(function ($value): ?string {
                        $u = User::find($value);
                        return $u ? ($u->name ?: $u->display_name ?: 'Student') . " ({$u->email}" . ($u->phone ? " • {$u->phone}" : '') . ")" : null;
                    })
                    ->helperText('Search student by name, email address, or mobile number.'),

                Select::make('course_ids')
                    ->label('Course(s) to Assign')
                    ->options(fn () => Course::where('is_active', true)->orderBy('title')->pluck('title', 'id'))
                    ->multiple()
                    ->required()
                    ->searchable()
                    ->preload()
                    ->helperText('Select one or more courses.'),
            ], self::validitySchema()))
            ->action(function (array $data) {
                $user = User::findOrFail($data['user_id']);
                $admin = auth('admin')->user();
                $courseIds = (array) ($data['course_ids'] ?? []);
                $validityType = $data['validity_type'] ?? 'course_default';
                $customDate = $data['explicit_expires_at'] ?? null;
                $sendEmail = (bool) ($data['send_email'] ?? true);
                $includeLmsGuide = (bool) ($data['include_lms_guide'] ?? true);

                $courses = Course::findMany($courseIds);
                $assignedCount = 0;

                foreach ($courses as $course) {
                    $expiresAt = self::resolveExpiry($course, $validityType, $customDate);

                    $success = app(EnrollmentService::class)->assign(
                        student: $user,
                        course: $course,
                        by: $admin,
                        purchaseDate: now(),
                        purchaseType: 'assigned',
                        explicitExpiresAt: $expiresAt,
                        sendCourseEmail: $sendEmail,
                        includeLmsGuide: $includeLmsGuide,
                    );

                    if ($success) {
                        $assignedCount++;
                    }
                }

                $studentName = $user->name ?: ($user->display_name ?: $user->email);
                Notification::make()
                    ->title("{$assignedCount} course(s) successfully assigned")
                    ->body("Granted to {$studentName}." . ($sendEmail ? ' Student notified.' : ''))
                    ->success()
                    ->send();
            });
    }

    /**
     * Bulk Action on Student Resource table: assign course(s) to selected students.
     */
    public static function bulk(): BulkAction
    {
        return BulkAction::make('bulk_assign_course')
            ->label('Assign Course to Selected')
            ->icon('heroicon-o-academic-cap')
            ->color('success')
            ->visible(fn () => auth('admin')->user()?->isSuperAdmin() || auth('admin')->user()?->hasPermission('manage_students'))
            ->modalHeading('Bulk Assign Course to Selected Students')
            ->modalDescription('Assign course(s) to all selected students simultaneously.')
            ->modalSubmitActionLabel('Assign to Selected')
            ->modalWidth('lg')
            ->schema(array_merge([
                Select::make('course_ids')
                    ->label('Course(s) to Assign')
                    ->options(fn () => Course::where('is_active', true)->orderBy('title')->pluck('title', 'id'))
                    ->multiple()
                    ->required()
                    ->searchable()
                    ->preload(),
            ], self::validitySchema()))
            ->action(function (Collection $records, array $data) {
                $admin = auth('admin')->user();
                $courseIds = (array) ($data['course_ids'] ?? []);
                $validityType = $data['validity_type'] ?? 'course_default';
                $customDate = $data['explicit_expires_at'] ?? null;
                $sendEmail = (bool) ($data['send_email'] ?? true);
                $includeLmsGuide = (bool) ($data['include_lms_guide'] ?? true);

                $courses = Course::findMany($courseIds);
                $studentCount = 0;

                foreach ($records as $student) {
                    foreach ($courses as $course) {
                        $expiresAt = self::resolveExpiry($course, $validityType, $customDate);

                        app(EnrollmentService::class)->assign(
                            student: $student,
                            course: $course,
                            by: $admin,
                            purchaseDate: now(),
                            purchaseType: 'assigned',
                            explicitExpiresAt: $expiresAt,
                            sendCourseEmail: $sendEmail,
                            includeLmsGuide: $includeLmsGuide,
                        );
                    }
                    $studentCount++;
                }

                Notification::make()
                    ->title("Course(s) assigned to {$studentCount} student(s)!")
                    ->success()
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    /**
     * Relation Manager action inside CourseResource -> StudentsRelationManager.
     *
     * @param  Closure(Action): Course|null  $course
     */
    public static function forCourse(?Closure $course = null): Action
    {
        return Action::make('assign_student')
            ->label('Enroll student')
            ->icon('heroicon-o-user-plus')
            ->color('success')
            ->visible(fn () => auth('admin')->user()?->isSuperAdmin() || auth('admin')->user()?->hasPermission('manage_students'))
            ->modalHeading(function (Action $action, ?Course $record = null) use ($course) {
                $c = $record ?? ($course ? $course($action) : $action->getRecord());
                return "Assign Student to " . ($c ? $c->title : 'Course');
            })
            ->modalDescription('Manually grant access to this course for one or more students.')
            ->modalSubmitActionLabel('Assign')
            ->modalWidth('lg')
            ->schema(array_merge([
                Select::make('user_ids')
                    ->label('Select Student(s)')
                    ->multiple()
                    ->required()
                    ->searchable()
                    ->getSearchResultsUsing(function (string $search) {
                        return User::query()->real()
                            ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%")
                                ->orWhere('phone', 'like', "%{$search}%"))
                            ->limit(30)
                            ->get()
                            ->mapWithKeys(fn (User $u) => [
                                $u->id => ($u->name ?: $u->display_name ?: 'Student') . " ({$u->email}" . ($u->phone ? " • {$u->phone}" : '') . ")",
                            ]);
                    })
                    ->getOptionLabelUsing(function ($value): ?string {
                        $u = User::find($value);
                        return $u ? ($u->name ?: $u->display_name ?: 'Student') . " ({$u->email}" . ($u->phone ? " • {$u->phone}" : '') . ")" : null;
                    })
                    ->helperText('Search students by name, email, or mobile.'),
            ], self::validitySchema()))
            ->action(function (array $data, Action $action, ?Course $record = null) use ($course) {
                $targetCourse = $record ?? ($course ? $course($action) : $action->getRecord());
                if (! $targetCourse) {
                    return;
                }
                $admin = auth('admin')->user();
                $userIds = (array) ($data['user_ids'] ?? []);
                $validityType = $data['validity_type'] ?? 'course_default';
                $customDate = $data['explicit_expires_at'] ?? null;
                $sendEmail = (bool) ($data['send_email'] ?? true);
                $includeLmsGuide = (bool) ($data['include_lms_guide'] ?? true);

                $students = User::findMany($userIds);
                $assignedCount = 0;

                foreach ($students as $student) {
                    $expiresAt = self::resolveExpiry($targetCourse, $validityType, $customDate);

                    $success = app(EnrollmentService::class)->assign(
                        student: $student,
                        course: $targetCourse,
                        by: $admin,
                        purchaseDate: now(),
                        purchaseType: 'assigned',
                        explicitExpiresAt: $expiresAt,
                        sendCourseEmail: $sendEmail,
                        includeLmsGuide: $includeLmsGuide,
                    );

                    if ($success) {
                        $assignedCount++;
                    }
                }

                Notification::make()
                    ->title("{$assignedCount} student(s) assigned to {$targetCourse->title}")
                    ->success()
                    ->send();
            });
    }
}
