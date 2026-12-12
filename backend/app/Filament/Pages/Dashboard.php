<?php

namespace App\Filament\Pages;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Setting;
use App\Models\TestAttempt;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * Supercharged LMS Admin Dashboard with interactive summary cards,
 * persistent filtering, dedicated filter controls, and real-time student management.
 */
class Dashboard extends BaseDashboard implements HasTable
{
    public static function canAccess(): bool
    {
        $admin = auth('admin')->user();

        return $admin && ! $admin->isStudentPreview();
    }

    use InteractsWithTable;

    protected static ?string $title = 'Dashboard';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected string $view = 'filament.pages.dashboard';

    public string $activeFilter = 'all';

    public ?int $selectedCourse = null;

    public string $searchQuery = '';

    public function getIsDoubtsLiveProperty(): bool
    {
        return filter_var(Setting::get('doubts_live', Setting::get('page_visibility_doubts', '0')), FILTER_VALIDATE_BOOLEAN);
    }

    public function getOpenDoubtsCountProperty(): int
    {
        return Schema::hasTable('doubts') ? \App\Models\Doubt::where('status', 'open')->count() : 0;
    }

    public function getStudentAppUrlProperty(): string
    {
        return rtrim((string) config('lms.student_app_url', 'https://lms.mymerchantnavy.com'), '/');
    }

    public function toggleDoubtsLive(): void
    {
        $curr = $this->isDoubtsLive;
        $next = ! $curr;
        Setting::set('doubts_live', $next ? '1' : '0', 'Doubts live state');
        Setting::set('page_visibility_doubts', $next ? '1' : '0', 'Doubts page visibility in student menu');

        Notification::make()
            ->title($next ? '🚀 Doubts Module is now LIVE for all students!' : '🟡 Doubts Module reverted to Beta testing mode.')
            ->body($next ? 'Every enrolled student can now see "Doubts" in their LMS sidebar.' : 'Doubts is now hidden from regular students (only visible via Beta link or super admin).')
            ->success()
            ->send();
    }

    protected function getHeaderActions(): array
    {
        $isLive = filter_var(Setting::get('doubts_live', Setting::get('page_visibility_doubts', '1')), FILTER_VALIDATE_BOOLEAN);

        return [
            Action::make('toggle_doubts_live')
                ->label($isLive ? 'Doubts: Live for Students' : 'Push Doubts to Live')
                ->color($isLive ? 'success' : 'primary')
                ->icon($isLive ? 'heroicon-o-check-circle' : 'heroicon-o-rocket-launch')
                ->tooltip($isLive ? 'Doubts is active for all enrolled students. Click to switch back to Beta mode.' : 'Currently in Beta. Click to immediately make Doubts visible to all students on the LMS!')
                ->action(function () {
                    $curr = filter_var(Setting::get('doubts_live', Setting::get('page_visibility_doubts', '1')), FILTER_VALIDATE_BOOLEAN);
                    $next = ! $curr;
                    Setting::set('doubts_live', $next ? '1' : '0', 'Doubts live state');
                    Setting::set('page_visibility_doubts', $next ? '1' : '0', 'Doubts page visibility in student menu');

                    Notification::make()
                        ->title($next ? 'Doubts Module is now LIVE for all students!' : 'Doubts Module reverted to Beta testing mode.')
                        ->body($next ? 'Enrolled students can now see "Doubts" in their LMS sidebar.' : 'Doubts is now hidden from regular students (accessible via Beta link / Super Admin).')
                        ->success()
                        ->send();
                }),

            Action::make('check_doubts_beta')
                ->label('Preview Student LMS')
                ->color('info')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->tooltip('Open the Student LMS directly in a new tab with Beta Mode active to test Doubts immediately.')
                ->url(fn () => rtrim((string) config('lms.student_app_url', 'http://localhost:3000'), '/') . '/doubts?beta=1')
                ->openUrlInNewTab(),

            Action::make('clear_lms_cache')
                ->label('Clear Entire LMS Cache')
                ->color('warning')
                ->icon('heroicon-o-arrow-path')
                ->tooltip('Clears Laravel config, route, view, API cache, and refreshes the Student LMS frontend.')
                ->action(function () {
                    \Illuminate\Support\Facades\Artisan::call('optimize:clear');
                    \Illuminate\Support\Facades\Cache::flush();

                    $restartFile = '/home/u563028037/domains/lms.mymerchantnavy.com/hbuilds/current/nodejs/tmp/restart.txt';
                    if (is_dir(dirname($restartFile))) {
                        @touch($restartFile);
                    }

                    $studentUrl = rtrim((string) config('lms.student_app_url', 'https://lms.mymerchantnavy.com'), '/');
                    try {
                        \Illuminate\Support\Facades\Http::timeout(4)->get($studentUrl . '/login');
                    } catch (\Throwable $e) {
                        // Best-effort warmup
                    }

                    Notification::make()
                        ->title('🧹 Entire LMS Cache Cleared!')
                        ->body('Backend API, Filament Admin, and Student LMS frontend have been refreshed.')
                        ->success()
                        ->send();
                }),
        ];
    }

    public function getWidgets(): array
    {
        return [];
    }

    public function setFilter(string $filter): void
    {
        $this->activeFilter = $filter;
        $this->resetTable();
    }

    public function clearFilter(): void
    {
        $this->activeFilter = 'all';
        $this->selectedCourse = null;
        $this->searchQuery = '';
        $this->resetTable();
    }

    public function updatedSelectedCourse(): void
    {
        $this->resetTable();
    }

    public function updatedSearchQuery(): void
    {
        $this->resetTable();
    }

    public function getSummaryStatsProperty(): array
    {
        $hasExpiresAt = Schema::hasColumn('enrollments', 'expires_at');
        $hasPurchaseType = Schema::hasColumn('enrollments', 'purchase_type');

        $totalStudents = User::real()->count();
        $paidStudents = $hasPurchaseType ? User::withPaidEnrollment()->count() : 0;
        $freeStudents = $hasPurchaseType ? User::withFreeEnrollment()->count() : 0;
        $studentsWithoutCourse = User::withoutCourses()->count();

        $activeEnrollments = $hasExpiresAt ? Enrollment::real()->active()->count() : Enrollment::real()->count();
        $expiredEnrollments = $hasExpiresAt ? Enrollment::real()->expired()->count() : 0;
        $testsToday = TestAttempt::real()->whereDate('submitted_at', today())->count();

        return [
            'total_students' => [
                'key' => 'all',
                'label' => 'Total Students',
                'count' => $totalStudents,
                'desc' => User::real()->whereDate('created_at', today())->count() . ' registered today',
                'color' => 'blue',
            ],
            'paid_students' => [
                'key' => 'paid',
                'label' => 'Paid Students',
                'count' => $paidStudents,
                'desc' => ($totalStudents > 0 ? round(($paidStudents / $totalStudents) * 100) : 0) . '% of total students',
                'color' => 'emerald',
            ],
            'students_without_course' => [
                'key' => 'no_course',
                'label' => 'Students Without Course',
                'count' => $studentsWithoutCourse,
                'desc' => 'Awaiting course assignment',
                'color' => 'amber',
            ],
            'free_students' => [
                'key' => 'free',
                'label' => 'Free Course Students',
                'count' => $freeStudents,
                'desc' => 'Enrolled in free courses',
                'color' => 'sky',
            ],
            'active_enrollments' => [
                'key' => 'active_enrollments',
                'label' => 'Active Enrollments',
                'count' => $activeEnrollments,
                'desc' => 'Currently valid course access',
                'color' => 'green',
            ],
            'expired_enrollments' => [
                'key' => 'expired_enrollments',
                'label' => 'Expired Enrollments',
                'count' => $expiredEnrollments,
                'desc' => 'Completed course validity',
                'color' => 'rose',
            ],
            'tests_today' => [
                'key' => 'today',
                'label' => 'Tests Taken Today',
                'count' => $testsToday,
                'desc' => TestAttempt::real()->whereNotNull('submitted_at')->count() . ' total test attempts',
                'color' => 'indigo',
            ],
            'open_doubts' => [
                'key' => 'open_doubts',
                'label' => 'Open Doubts & Chats',
                'count' => (Schema::hasTable('doubts') ? \App\Models\Doubt::where('status', 'open')->count() : 0)
                    + (Schema::hasTable('support_queries') ? \App\Models\SupportQuery::where('status', 'open')->count() : 0),
                'desc' => 'Pending faculty & support replies',
                'color' => 'amber',
            ],
        ];
    }

    public function getActiveFilterLabelProperty(): string
    {
        return match ($this->activeFilter) {
            'paid' => 'Paid Students (Has Paid Purchase)',
            'free' => 'Free Course Students',
            'no_course' => 'Students Without a Course',
            'active_enrollments' => 'Active Enrollments (Valid Access)',
            'open_doubts' => 'Students with Open Doubts / Chats',
            'expired_enrollments' => 'Expired Enrollments',
            'today' => 'Registered Today',
            default => 'All Registered Students',
        };
    }

    public function getCoursesListProperty(): array
    {
        return Course::orderBy('title')->pluck('title', 'id')->toArray();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(function (): Builder {
                $hasPurchaseType = Schema::hasColumn('enrollments', 'purchase_type');
                $hasExpiresAt = Schema::hasColumn('enrollments', 'expires_at');

                $query = User::query()->real()->with(['enrollments.course', 'attempts']);

                // Card and Quick Filter
                $query = match ($this->activeFilter) {
                    'paid' => $hasPurchaseType ? $query->withPaidEnrollment() : $query,
                    'free' => $hasPurchaseType ? $query->withFreeEnrollment() : $query,
                    'no_course' => $query->withoutCourses(),
                    'active_enrollments' => $hasExpiresAt ? $query->withActiveEnrollment() : $query,
                    'expired_enrollments' => $hasExpiresAt ? $query->withExpiredEnrollment() : $query,
                    'open_doubts' => $query->where(fn ($q) => $q->whereHas('doubts', fn ($dq) => $dq->where('status', 'open'))->orWhereHas('supportQueries', fn ($sq) => $sq->where('status', 'open'))),
                    'today' => $query->whereDate('created_at', today()),
                    default => $query,
                };

                // Course Filter
                if ($this->selectedCourse) {
                    $query->whereHas('enrollments', fn ($q) => $q->where('course_id', $this->selectedCourse));
                }

                // Search query
                if (filled($this->searchQuery)) {
                    $search = trim($this->searchQuery);
                    $query->where(function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });
                }

                return $query;
            })
            ->columns([
                TextColumn::make('name')
                    ->label('Student')
                    ->state(fn (User $record) => filled($record->name) ? $record->name : $record->display_name)
                    ->searchable(['name', 'email', 'phone'])
                    ->weight('bold')
                    ->description(function (User $record) {
                        $parts = [];
                        if (filled($record->email)) {
                            $parts[] = $record->email;
                        }
                        if (filled($record->phone)) {
                            $parts[] = $record->phone;
                        }
                        if (! $record->profile_completed_at) {
                            $parts[] = '(Profile Pending)';
                        }

                        return implode(' • ', $parts);
                    }),

                TextColumn::make('purchase_status')
                    ->label('Purchase Type')
                    ->badge()
                    ->state(function (User $record) {
                        $enrollments = $record->enrollments;
                        if ($enrollments->isEmpty()) {
                            return 'No Course';
                        }
                        if ($enrollments->contains('purchase_type', 'paid')) {
                            return 'Paid Course';
                        }
                        if ($enrollments->contains('purchase_type', 'free')) {
                            return 'Free Course';
                        }

                        return 'Assigned';
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Paid Course' => 'success',
                        'Free Course' => 'info',
                        'Assigned' => 'gray',
                        default => 'warning',
                    }),

                TextColumn::make('enrolled_courses')
                    ->label('Course Access & Expiry')
                    ->state(function (User $record) {
                        $enrollments = $record->enrollments;
                        if ($enrollments->isEmpty()) {
                            return 'None';
                        }

                        return $enrollments->map(function (Enrollment $enr) {
                            $title = $enr->course?->title ?? 'Course';
                            $status = $enr->isExpired() ? 'Expired' : ($enr->expires_at ? 'Exp: ' . $enr->expires_at->format('d M y') : 'Active');

                            return "{$title} ({$status})";
                        })->implode("\n");
                    })
                    ->wrap()
                    ->badge()
                    ->color(fn ($state) => str_contains((string) $state, 'Expired') ? 'danger' : 'primary'),

                TextColumn::make('target_exam')
                    ->label('Target Exam')
                    ->toggleable()
                    ->placeholder('—')
                    ->description(fn (User $record) => $record->attempt_year ? "Year: {$record->attempt_year}" : null),

                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),

                TextColumn::make('created_at')
                    ->label('Registered Date & Time')
                    ->dateTime('d M Y, h:i:s A')
                    ->description(fn (User $record) => $record->created_at?->diffForHumans())
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('view_details')
                    ->label('View Details')
                    ->icon('heroicon-o-information-circle')
                    ->color('info')
                    ->modalHeading(fn (User $record) => 'Student Overview: ' . ($record->name ?: $record->email))
                    ->modalContent(fn (User $record) => view('filament.resources.student-details', ['record' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->modalWidth('3xl'),
            ])
            ->paginated([10, 25, 50])
            ->emptyStateHeading('No students found')
            ->emptyStateDescription('Try clearing your active filters or searching with a different term.');
    }
}
