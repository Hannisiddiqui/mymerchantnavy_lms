<?php

namespace App\Filament\Support;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Services\Courses\EnrollmentService;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;

/**
 * Super Admin Course Access Revocation Suite:
 * - forStudent($studentClosure): Single student row action (StudentResource or relation manager)
 * - global(): Header action on ListStudents or ListEnrollments with student search
 * - bulk(): Bulk action on StudentResource table
 * - forCourse($courseClosure): Header or row action on CourseResource / StudentsRelationManager
 */
class RemoveCourseAccessAction
{
    /**
     * Row action for a specific student to revoke access to one or more courses.
     *
     * @param  Closure(Action): User|null  $student
     */
    public static function forStudent(?Closure $student = null): Action
    {
        return Action::make('remove_course_access')
            ->label('Remove course access')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->visible(fn () => auth('admin')->user()?->isSuperAdmin() || auth('admin')->user()?->hasPermission('manage_students'))
            ->modalHeading(function (Action $action, ?User $record = null) use ($student) {
                $u = $record ?? ($student ? $student($action) : $action->getRecord());
                $name = $u ? ($u->name ?: ($u->display_name ?: $u->email)) : 'Student';
                return "Remove Course Access: {$name}";
            })
            ->modalDescription(function (Action $action, ?User $record = null) use ($student) {
                $u = $record ?? ($student ? $student($action) : $action->getRecord());
                if (! $u) {
                    return 'Select course(s) to revoke access from.';
                }
                $count = $u->enrollments()->count();
                return $count > 0
                    ? "This student is enrolled in {$count} course(s). Select the course(s) you wish to revoke. Their access to course content and tests will end immediately."
                    : 'This student is not currently enrolled in any courses.';
            })
            ->modalSubmitActionLabel('Revoke Access')
            ->modalWidth('lg')
            ->schema(function (Action $action, ?User $record = null) use ($student) {
                $u = $record ?? ($student ? $student($action) : $action->getRecord());
                $enrollments = $u ? $u->enrollments()->with('course')->get() : collect();

                $options = $enrollments->filter(fn ($e) => $e->course !== null)
                    ->mapWithKeys(function ($e) {
                        $expiry = $e->expires_at ? 'Valid until ' . $e->expires_at->format('d M Y') : 'Lifetime Access';
                        $status = $e->isExpired() ? ' [Expired]' : ' [Active]';
                        $type = ucfirst($e->purchase_type ?: 'Assigned');
                        return [$e->course_id => "{$e->course->title} ({$type} • {$expiry}{$status})"];
                    })->toArray();

                return [
                    Select::make('course_ids')
                        ->label('Select Course(s) to Revoke')
                        ->options($options)
                        ->multiple()
                        ->required()
                        ->searchable()
                        ->helperText(empty($options) ? 'No enrolled courses found for this student.' : 'Select one or more courses to remove access from.'),

                    TextInput::make('reason')
                        ->label('Reason / Admin Note (Optional)')
                        ->placeholder('e.g. Refund issued / Course switch / Administrative correction')
                        ->maxLength(255),
                ];
            })
            ->action(function (array $data, Action $action, ?User $record = null) use ($student) {
                $user = $record ?? ($student ? $student($action) : $action->getRecord());
                if (! $user) {
                    return;
                }

                $admin = auth('admin')->user();
                $courseIds = (array) ($data['course_ids'] ?? []);
                $reason = $data['reason'] ?? null;

                $courses = Course::findMany($courseIds);
                $removedCount = 0;

                foreach ($courses as $course) {
                    app(EnrollmentService::class)->remove($user, $course, $admin, $reason);
                    $removedCount++;
                }

                $studentName = $user->name ?: ($user->display_name ?: $user->email);
                Notification::make()
                    ->title("Course access removed successfully")
                    ->body("Revoked access to {$removedCount} course(s) from {$studentName}.")
                    ->danger()
                    ->send();
            });
    }

    /**
     * Header action on ListStudents or ListEnrollments: allows searching any student and revoking courses.
     */
    public static function global(): Action
    {
        return Action::make('global_remove_course_access')
            ->label('Remove course access')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->visible(fn () => auth('admin')->user()?->isSuperAdmin() || auth('admin')->user()?->hasPermission('manage_students'))
            ->modalHeading('Revoke Course Access from Student')
            ->modalDescription('Search for a student and select which course(s) to remove from their account.')
            ->modalSubmitActionLabel('Revoke Access')
            ->modalWidth('lg')
            ->schema([
                Select::make('user_id')
                    ->label('Select Student')
                    ->required()
                    ->searchable()
                    ->live()
                    ->getSearchResultsUsing(function (string $search) {
                        return User::query()->real()
                            ->whereHas('enrollments')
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
                    ->helperText('Search students with enrolled courses by name, email, or mobile.'),

                Select::make('course_ids')
                    ->label('Course(s) to Revoke')
                    ->multiple()
                    ->required()
                    ->searchable()
                    ->visible(fn ($get) => filled($get('user_id')))
                    ->options(function ($get) {
                        $userId = $get('user_id');
                        if (! $userId) {
                            return [];
                        }
                        $u = User::find($userId);
                        if (! $u) {
                            return [];
                        }

                        return $u->enrollments()->with('course')->get()
                            ->filter(fn ($e) => $e->course !== null)
                            ->mapWithKeys(function ($e) {
                                $expiry = $e->expires_at ? 'Valid until ' . $e->expires_at->format('d M Y') : 'Lifetime Access';
                                $status = $e->isExpired() ? ' [Expired]' : ' [Active]';
                                $type = ucfirst($e->purchase_type ?: 'Assigned');
                                return [$e->course_id => "{$e->course->title} ({$type} • {$expiry}{$status})"];
                            })->toArray();
                    })
                    ->helperText('Select the course(s) to remove from this student.'),

                TextInput::make('reason')
                    ->label('Reason / Admin Note (Optional)')
                    ->placeholder('e.g. Refund issued / Course switch / Administrative correction')
                    ->maxLength(255),
            ])
            ->action(function (array $data) {
                $user = User::find($data['user_id'] ?? null);
                if (! $user) {
                    return;
                }

                $admin = auth('admin')->user();
                $courseIds = (array) ($data['course_ids'] ?? []);
                $reason = $data['reason'] ?? null;

                $courses = Course::findMany($courseIds);
                $removedCount = 0;

                foreach ($courses as $course) {
                    app(EnrollmentService::class)->remove($user, $course, $admin, $reason);
                    $removedCount++;
                }

                $studentName = $user->name ?: ($user->display_name ?: $user->email);
                Notification::make()
                    ->title("Access removed successfully")
                    ->body("Revoked access to {$removedCount} course(s) from {$studentName}.")
                    ->danger()
                    ->send();
            });
    }

    /**
     * Bulk Action on Student Resource table: revoke course(s) from all selected students.
     */
    public static function bulk(): BulkAction
    {
        return BulkAction::make('bulk_remove_course_access')
            ->label('Remove course access')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->visible(fn () => auth('admin')->user()?->isSuperAdmin() || auth('admin')->user()?->hasPermission('manage_students'))
            ->modalHeading('Bulk Revoke Course Access')
            ->modalDescription('Select which course(s) to remove from ALL selected students. Students enrolled in the selected courses will immediately lose access.')
            ->modalSubmitActionLabel('Revoke Access from Selected Students')
            ->modalWidth('lg')
            ->schema([
                Select::make('course_ids')
                    ->label('Select Course(s) to Revoke')
                    ->options(Course::where('is_active', true)->orderBy('title')->pluck('title', 'id'))
                    ->multiple()
                    ->required()
                    ->searchable()
                    ->helperText('Selected courses will be removed from all selected students who have them.'),

                TextInput::make('reason')
                    ->label('Reason / Admin Note (Optional)')
                    ->placeholder('e.g. Batch expiration / Mass refund')
                    ->maxLength(255),
            ])
            ->action(function (Collection $records, array $data) {
                $admin = auth('admin')->user();
                $courseIds = (array) ($data['course_ids'] ?? []);
                $reason = $data['reason'] ?? null;

                $courses = Course::findMany($courseIds);
                $revokedTotal = 0;
                $affectedStudents = 0;

                foreach ($records as $student) {
                    $studentHadCourse = false;
                    foreach ($courses as $course) {
                        $hasEnrollment = Enrollment::where('user_id', $student->id)->where('course_id', $course->id)->exists();
                        if ($hasEnrollment) {
                            app(EnrollmentService::class)->remove($student, $course, $admin, $reason);
                            $revokedTotal++;
                            $studentHadCourse = true;
                        }
                    }
                    if ($studentHadCourse) {
                        $affectedStudents++;
                    }
                }

                Notification::make()
                    ->title("Bulk Access Revocation Complete")
                    ->body("Removed {$revokedTotal} course access grant(s) across {$affectedStudents} student(s).")
                    ->danger()
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    /**
     * For removing students from a specific course (e.g. in CourseResource).
     *
     * @param  Closure(Action): Course|null  $course
     */
    public static function forCourse(?Closure $course = null): Action
    {
        return Action::make('remove_student_access')
            ->label('Remove student access')
            ->icon('heroicon-o-user-minus')
            ->color('danger')
            ->visible(fn () => auth('admin')->user()?->isSuperAdmin() || auth('admin')->user()?->hasPermission('manage_students'))
            ->modalHeading(function (Action $action, ?Course $record = null) use ($course) {
                $c = $record ?? ($course ? $course($action) : $action->getRecord());
                return "Remove Students from " . ($c ? $c->title : 'Course');
            })
            ->modalDescription('Select enrolled student(s) to revoke access to this course.')
            ->modalSubmitActionLabel('Revoke Access')
            ->modalWidth('lg')
            ->schema(function (Action $action, ?Course $record = null) use ($course) {
                $targetCourse = $record ?? ($course ? $course($action) : $action->getRecord());
                $enrolledStudents = $targetCourse
                    ? $targetCourse->students()->orderBy('name')->get()
                    : collect();

                $options = $enrolledStudents->mapWithKeys(function (User $u) {
                    return [$u->id => ($u->name ?: $u->display_name ?: 'Student') . " ({$u->email}" . ($u->phone ? " • {$u->phone}" : '') . ")"];
                })->toArray();

                return [
                    Select::make('user_ids')
                        ->label('Select Student(s) to Remove')
                        ->options($options)
                        ->multiple()
                        ->required()
                        ->searchable()
                        ->helperText(empty($options) ? 'No students currently enrolled in this course.' : 'Select one or more students to remove.'),

                    TextInput::make('reason')
                        ->label('Reason / Admin Note (Optional)')
                        ->placeholder('e.g. Course dropped / Refund issued')
                        ->maxLength(255),
                ];
            })
            ->action(function (array $data, Action $action, ?Course $record = null) use ($course) {
                $targetCourse = $record ?? ($course ? $course($action) : $action->getRecord());
                if (! $targetCourse) {
                    return;
                }
                $admin = auth('admin')->user();
                $userIds = (array) ($data['user_ids'] ?? []);
                $reason = $data['reason'] ?? null;

                $students = User::findMany($userIds);
                $removedCount = 0;

                foreach ($students as $student) {
                    app(EnrollmentService::class)->remove($student, $targetCourse, $admin, $reason);
                    $removedCount++;
                }

                Notification::make()
                    ->title("{$removedCount} student(s) removed from {$targetCourse->title}")
                    ->danger()
                    ->send();
            });
    }
}
