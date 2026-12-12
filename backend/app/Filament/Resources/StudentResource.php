<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StudentResource\Pages;
use App\Filament\Resources\StudentResource\RelationManagers\AttemptsRelationManager;
use App\Filament\Resources\StudentResource\RelationManagers\CoursesRelationManager;
use App\Filament\Support\AssignCourseAction;
use App\Filament\Support\RemoveCourseAccessAction;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema as DbSchema;

class StudentResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $modelLabel = 'student';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-academic-cap';

    protected static string|\UnitEnum|null $navigationGroup = 'People';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'email';

    public static function canViewAny(): bool
    {
        $admin = auth('admin')->user();
        if (! $admin) {
            return false;
        }

        return $admin->isSuperAdmin() || $admin->hasPermission('manage_students');
    }

    public static function canDelete(Model $record): bool
    {
        return auth('admin')->user()?->isSuperAdmin() ?? false;
    }

    public static function canDeleteAny(): bool
    {
        return auth('admin')->user()?->isSuperAdmin() ?? false;
    }

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getEloquentQuery()->real();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('student_code')
                ->label('Student ID')
                ->disabled()
                ->dehydrated(false)
                ->placeholder('Assigned automatically on first course purchase')
                ->visibleOn('edit'),
            TextInput::make('email')->label('Email address')->email()->nullable()->unique(ignoreRecord: true)
                ->disabled(fn (string $operation) => $operation === 'edit' && ! (auth('admin')->user()?->isSuperAdmin() ?? false))
                ->dehydrated(fn (string $operation) => $operation !== 'edit' || (auth('admin')->user()?->isSuperAdmin() ?? false))
                ->helperText('Used for email login/receipts. Changing it is Super Admin only.'),
            TextInput::make('phone')->label('Mobile number')->regex('/^[6-9]\d{9}$/')->unique(ignoreRecord: true)
                ->helperText('10-digit Indian mobile number.'),
            Toggle::make('is_active')->label('Account active')->default(true)->inline(false)
                ->helperText('Switch off to block this student from logging in.'),
            TextInput::make('name'),
            TextInput::make('nickname'),
            TextInput::make('city')->label('City / State')->maxLength(120),
            TextInput::make('age')->label('Age (Years)')->numeric()->minValue(14)->maxValue(60),
            Select::make('target_exam')->options(fn () => collect(['IMU-CET', 'Company Sponsorship Exam', 'DNS (Diploma in Nautical Science)', 'B.Tech Marine Engineering', 'GP Rating', 'ETO (Electro-Technical Officer)', 'Other'])->mapWithKeys(fn ($v) => [$v => $v])),
            TextInput::make('attempt_year')->numeric(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('student_code')
                    ->label('Student ID')
                    ->placeholder('Not Assigned')
                    ->sortable()
                    ->searchable()
                    ->badge()
                    ->color(fn (?string $state) => filled($state) ? 'primary' : 'gray')
                    ->weight('bold')
                    ->copyable(),

                TextColumn::make('name')
                    ->label('Student')
                    ->state(fn (User $record) => filled($record->name) ? $record->name : $record->display_name)
                    ->searchable(['name', 'email', 'phone'])
                    ->weight('bold')
                    ->description(fn (User $record) => filled($record->name)
                        ? ($record->email . ($record->phone ? " • {$record->phone}" : ''))
                        : ($record->email . ($record->phone ? " • {$record->phone}" : '') . ' • (Profile Pending)')),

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
                    ->label('Course Access')
                    ->state(function (User $record) {
                        $enrollments = $record->enrollments()->with('course')->get();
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
                    ->description(fn (User $record) => trim(implode(' • ', array_filter([
                        $record->city ?: null,
                        $record->age ? "Age {$record->age}" : null,
                        $record->attempt_year ? "Year: {$record->attempt_year}" : null,
                    ]))) ?: null),

                TextColumn::make('funnel_dropoff')
                    ->label('Pass Funnel')
                    ->badge()
                    ->toggleable()
                    ->state(function (User $record) {
                        $latest = $record->funnels()->latest('updated_at')->first();
                        return $latest ? $latest->stageLabel() : 'Direct';
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Paid & Enrolled' => 'success',
                        'Left at Payment' => 'danger',
                        'Details Completed', 'Payment Initiated' => 'warning',
                        default => 'gray',
                    }),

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
            ->filters([
                SelectFilter::make('purchase_status')
                    ->label('Purchase Type')
                    ->options([
                        'paid' => 'Paid Students (Has Paid Purchase)',
                        'free' => 'Free Students (Has Free Enrollment)',
                        'assigned' => 'Admin Assigned Students',
                        'no_course' => 'Students Without a Course',
                    ])
                    ->query(function (Builder $query, array $data) {
                        $hasCol = DbSchema::hasColumn('enrollments', 'purchase_type');

                        return match ($data['value'] ?? null) {
                            'paid' => $hasCol ? $query->withPaidEnrollment() : $query,
                            'free' => $hasCol ? $query->withFreeEnrollment() : $query,
                            'assigned' => $hasCol ? $query->whereHas('enrollments', fn ($q) => $q->where('purchase_type', 'assigned')) : $query,
                            'no_course' => $query->withoutCourses(),
                            default => $query,
                        };
                    }),

                SelectFilter::make('enrollment_status')
                    ->label('Access Status')
                    ->options([
                        'active' => 'Active Enrollments',
                        'expired' => 'Expired Enrollments',
                    ])
                    ->query(function (Builder $query, array $data) {
                        $hasCol = DbSchema::hasColumn('enrollments', 'expires_at');

                        return match ($data['value'] ?? null) {
                            'active' => $hasCol ? $query->withActiveEnrollment() : $query,
                            'expired' => $hasCol ? $query->withExpiredEnrollment() : $query,
                            default => $query,
                        };
                    }),

                SelectFilter::make('course_id')
                    ->label('Course')
                    ->options(Course::orderBy('title')->pluck('title', 'id'))
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->whereHas('enrollments', fn ($q) => $q->where('course_id', $data['value']))
                        : $query),

                Filter::make('registration_range')
                    ->form([
                        DatePicker::make('registered_from')->label('Registered From'),
                        DatePicker::make('registered_until')->label('Registered Until'),
                    ])
                    ->query(function (Builder $query, array $data) {
                        return $query
                            ->when($data['registered_from'], fn ($q, $date) => $q->whereDate('created_at', '>=', $date))
                            ->when($data['registered_until'], fn ($q, $date) => $q->whereDate('created_at', '<=', $date));
                    }),

                TernaryFilter::make('is_active')
                    ->label('Account Status')
                    ->trueLabel('Active Only')
                    ->falseLabel('Inactive Only'),
            ])
            ->recordActions([
                Action::make('view_details')
                    ->label('View Details')
                    ->icon('heroicon-o-information-circle')
                    ->color('info')
                    ->modalHeading(fn (User $record) => "Student Overview: " . ($record->name ?: $record->email))
                    ->modalContent(fn (User $record) => view('filament.resources.student-details', ['record' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->modalWidth('3xl'),

                AssignCourseAction::forStudent(fn (Action $action) => $action->getRecord()),
                RemoveCourseAccessAction::forStudent(fn (Action $action) => $action->getRecord()),

                Action::make('send_lms_guide')
                    ->label('Send LMS Guide')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading(fn (User $record) => "Send LMS Guide to " . ($record->name ?: $record->email) . "?")
                    ->modalDescription(fn (User $record) => "The step-by-step onboarding guide will be sent immediately to {$record->email}.")
                    ->modalSubmitActionLabel('Send Guide Now')
                    ->action(function (User $record) {
                        $courses = $record->enrollments()->with('course')->get()->map(fn ($e) => $e->course?->title)->filter()->implode(', ') ?: 'Your Enrolled Courses';
                        $portalUrl = (string) \App\Models\Setting::get('lms_access_guide_url', rtrim((string) config('lms.student_app_url', 'https://lms.mymerchantnavy.com'), '/').'/login?ref=portal');
                        $supportEmail = (string) \App\Models\Setting::get('support_email', 'support.mymerchantnavy@gmail.com');
                        $customNote = (string) \App\Models\Setting::get('lms_access_guide_custom_note', '');

                        $guideHtml = view('emails.partials.lms-guide', [
                            'studentEmail' => $record->email,
                            'portalUrl' => $portalUrl,
                            'courseTitle' => $courses,
                            'supportEmail' => $supportEmail,
                            'customNote' => $customNote,
                        ])->render();

                        \Illuminate\Support\Facades\Mail::to($record->email)->sendNow(new \App\Mail\PurchaseMail(
                            'Welcome to My Merchant Navy - LMS Quick-Start Guide',
                            $guideHtml,
                            'LMS Quick-Start & Navigation Guide',
                        ));

                        \App\Models\ActivityLog::record(
                            event: 'lms_guide.individual_sent',
                            description: "Super Admin sent LMS guide to student {$record->email}",
                            subject: $record,
                            admin: auth('admin')->user(),
                            student: $record
                        );

                        Notification::make()
                            ->title('LMS Guide Sent')
                            ->body("Guide delivered to {$record->email}.")
                            ->success()
                            ->send();
                    }),

                Action::make('reset2fa')->label('Reset two-step')->icon('heroicon-o-key')->color('warning')
                    ->visible(fn (User $record) => (auth('admin')->user()?->isSuperAdmin() ?? false) && $record->two_factor_confirmed_at !== null)
                    ->requiresConfirmation()
                    ->modalDescription('Use this when the student lost their authenticator app. Their two-step verification is switched off and they can set it up again.')
                    ->action(function (User $record) {
                        app(\App\Services\Auth\StudentTwoFactor::class)->clear($record);
                        $record->tokens()->delete();
                        \App\Models\ActivityLog::record(event: 'student.2fa_reset', description: "Super Admin reset two-step verification for {$record->email}.", subject: $record, admin: auth('admin')->user(), student: $record);
                        Notification::make()->title('Two-step verification reset')->success()->send();
                    }),

                EditAction::make(),

                Action::make('deactivate')->label('Mark inactive')->icon('heroicon-o-no-symbol')->color('danger')
                    ->visible(fn (User $record) => $record->is_active)
                    ->requiresConfirmation()
                    ->modalHeading('Mark this student inactive?')
                    ->modalDescription('They are logged out of every device and cannot log in again until you mark them active. Their results, notes and history are kept.')
                    ->action(function (User $record) {
                        $record->update(['is_active' => false]);
                        Notification::make()->title('Student marked inactive')->success()->send();
                    }),

                Action::make('send_to_odoo_row')
                    ->label('Send to Odoo')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('success')
                    ->visible(fn (User $record) => (auth('admin')->user()?->isSuperAdmin() ?? false) && ! $record->enrollments()->exists())
                    ->action(function (User $record) {
                        if ($record->enrollments()->exists()) {
                            Notification::make()->title('Skipped — student already has an assigned course')->warning()->send();
                            return;
                        }
                        $res = \App\Services\Odoo\OdooCrmService::syncLead([
                            'name' => $record->name,
                            'email' => $record->email,
                            'phone' => $record->phone,
                            'course' => $record->target_exam,
                            'source' => 'LMS Student Sync',
                        ]);
                        Notification::make()
                            ->title($res['ok'] ? ($res['message'] ?? 'Sent to Odoo CRM') : 'Failed to send to Odoo')
                            ->body($res['ok'] ? null : ($res['message'] ?? null))
                            ->color($res['ok'] ? 'success' : 'danger')
                            ->send();
                    }),

                Action::make('activate')->label('Mark active')->icon('heroicon-o-check-circle')->color('success')
                    ->visible(fn (User $record) => ! $record->is_active)
                    ->action(function (User $record) {
                        $record->update(['is_active' => true]);
                        Notification::make()->title('Student marked active')->success()->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    AssignCourseAction::bulk(),
                    RemoveCourseAccessAction::bulk(),
                    BulkAction::make('send_to_odoo')
                        ->label('Send Un-Enrolled to Odoo CRM')
                        ->icon('heroicon-o-paper-airplane')
                        ->color('success')
                        ->visible(fn () => auth('admin')->user()?->isSuperAdmin() ?? false)
                        ->requiresConfirmation()
                        ->action(function (\Illuminate\Database\Eloquent\Collection $records) {
                            $sent = 0;
                            $skipped = 0;
                            foreach ($records as $student) {
                                if ($student->enrollments()->exists()) {
                                    $skipped++;
                                    continue;
                                }
                                $res = \App\Services\Odoo\OdooCrmService::syncLead([
                                    'name' => $student->name,
                                    'email' => $student->email,
                                    'phone' => $student->phone,
                                    'course' => $student->target_exam,
                                    'source' => 'LMS Student Sync',
                                ]);
                                if ($res['ok'] ?? false) {
                                    $sent++;
                                }
                            }
                            Notification::make()
                                ->title("Sent {$sent} un-enrolled lead(s) to Odoo CRM" . ($skipped > 0 ? " ({$skipped} skipped — already assigned a course)" : ''))
                                ->success()
                                ->send();
                        }),
                    DeleteBulkAction::make()
                        ->label('Remove Selected Students')
                        ->visible(fn () => auth('admin')->user()?->isSuperAdmin() ?? false)
                        ->requiresConfirmation(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [CoursesRelationManager::class, AttemptsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStudents::route('/'),
            'create' => Pages\CreateStudent::route('/create'),
            'edit' => Pages\EditStudent::route('/{record}/edit'),
        ];
    }
}
