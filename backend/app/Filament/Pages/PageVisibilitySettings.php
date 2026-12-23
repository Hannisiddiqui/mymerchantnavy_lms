<?php

namespace App\Filament\Pages;

use App\Models\ActivityLog;
use App\Models\Setting;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Super Admin Page Visibility Settings.
 * Hide or show navigation pages on the Student LMS.
 */
class PageVisibilitySettings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-eye';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 11;

    protected static ?string $title = 'Student Page Visibility';

    protected static ?string $navigationLabel = 'Page Visibility';

    protected string $view = 'filament.pages.page-visibility-settings';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth('admin')->user()?->isSuperAdmin() ?? false;
    }

    protected function getHeaderActions(): array
    {
        $isLive = filter_var(Setting::get('doubts_live', Setting::get('page_visibility_doubts', '0')), FILTER_VALIDATE_BOOLEAN);

        return [
            Action::make('toggle_live')
                ->label($isLive ? '🟢 Doubts: Live for Students' : '🟡 Doubts: In Beta (Hidden)')
                ->color($isLive ? 'success' : 'warning')
                ->icon($isLive ? 'heroicon-o-check-circle' : 'heroicon-o-rocket-launch')
                ->tooltip($isLive ? 'Doubts is active for all students. Click to switch to Beta testing only.' : 'Currently in Beta. Click to push Doubts live for all students in one click!')
                ->action(function () use ($isLive) {
                    $newState = ! $isLive;
                    Setting::set('doubts_live', $newState ? '1' : '0', 'Doubts live state');
                    Setting::set('page_visibility_doubts', $newState ? '1' : '0', 'Doubts page visibility');

                    Notification::make()
                        ->title($newState ? '🚀 Doubts is now LIVE for all students!' : '🟡 Doubts is now in Beta testing mode (hidden from regular students).')
                        ->success()
                        ->send();
                }),

            Action::make('check_beta_lms')
                ->label('👁️ Check Doubts in LMS (1-Click)')
                ->color('info')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->tooltip('Open the Student LMS directly in a new tab with Beta Mode active to test Doubts immediately.')
                ->url(fn () => rtrim((string) config('lms.student_app_url', 'http://localhost:3000'), '/') . '/doubts?beta=1')
                ->openUrlInNewTab(),
        ];
    }

    public function mount(): void
    {
        $this->form->fill([
            'page_visibility_my_courses' => filter_var(Setting::get('page_visibility_my_courses', '1'), FILTER_VALIDATE_BOOLEAN),
            'page_visibility_batches' => filter_var(Setting::get('page_visibility_batches', '1'), FILTER_VALIDATE_BOOLEAN),
            'page_visibility_mock_tests' => filter_var(Setting::get('page_visibility_mock_tests', '1'), FILTER_VALIDATE_BOOLEAN),
            'page_visibility_performance' => filter_var(Setting::get('page_visibility_performance', '1'), FILTER_VALIDATE_BOOLEAN),
            'page_visibility_results' => filter_var(Setting::get('page_visibility_results', '1'), FILTER_VALIDATE_BOOLEAN),
            'page_visibility_notes' => filter_var(Setting::get('page_visibility_notes', '1'), FILTER_VALIDATE_BOOLEAN),
            'page_visibility_profile' => filter_var(Setting::get('page_visibility_profile', '1'), FILTER_VALIDATE_BOOLEAN),
            'page_visibility_doubts' => filter_var(Setting::get('doubts_live', Setting::get('page_visibility_doubts', '0')), FILTER_VALIDATE_BOOLEAN),
            'page_visibility_free_mock_tests' => filter_var(Setting::get('free_mock_tests_live', Setting::get('page_visibility_free_mock_tests', '0')), FILTER_VALIDATE_BOOLEAN),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Student LMS Sidebar Navigation Controls')
                    ->description('Super Admin can show or hide specific sections on the student portal. When a section is toggled OFF, it will not appear in the student sidebar menu.')
                    ->schema([
                        Toggle::make('page_visibility_my_courses')
                            ->label('My Courses (/my-courses)')
                            ->helperText('Enrolled courses, subjects, video classes, and curriculum reader.')
                            ->default(true),

                        Toggle::make('page_visibility_batches')
                            ->label('Batches Store (/batches)')
                            ->helperText('PhysicsWallah-style sellable courses & batches store.')
                            ->default(true),

                        Toggle::make('page_visibility_mock_tests')
                            ->label('Mock Tests (/mock-tests)')
                            ->helperText('All-India simulated full-length and practice test catalog.')
                            ->default(true),

                        Toggle::make('page_visibility_performance')
                            ->label('Performance Analytics (/performance)')
                            ->helperText('Student progress charts, radar breakdowns, and test streaks.')
                            ->default(true),

                        Toggle::make('page_visibility_results')
                            ->label('Test Results (/results)')
                            ->helperText('Historical test attempt reports, answer keys, and scorecards.')
                            ->default(true),

                        Toggle::make('page_visibility_notes')
                            ->label('My Notes (/notes)')
                            ->helperText('Personal student notes and bookmarks across reader documents.')
                            ->default(true),

                        Toggle::make('page_visibility_profile')
                            ->label('Student Profile (/profile)')
                            ->helperText('Student account details, exam target, and device management.')
                            ->default(true),

                        Toggle::make('page_visibility_doubts')
                            ->label('Student Doubts (/doubts) [Beta Feature]')
                            ->helperText('Turn ON to make Doubts live for all enrolled students on the LMS. Turn OFF to keep in Beta/Super Admin testing only.')
                            ->default(false),

                        Toggle::make('page_visibility_free_mock_tests')
                            ->label('Free & ₹1 Mock Tests (/free-mock-tests) [Beta Feature]')
                            ->helperText('Keep OFF while testing in Beta (?beta=1). Turn ON when ready to show Free & ₹1 Mock Tests and the promotional strip to all students.')
                            ->default(false),
                    ])->columns(2),
            ]);
    }

    public function save(): void
    {
        $formData = $this->form->getState();

        $keys = [
            'page_visibility_my_courses',
            'page_visibility_batches',
            'page_visibility_mock_tests',
            'page_visibility_performance',
            'page_visibility_results',
            'page_visibility_notes',
            'page_visibility_profile',
            'page_visibility_doubts',
            'page_visibility_free_mock_tests',
        ];

        foreach ($keys as $key) {
            Setting::set($key, ! empty($formData[$key]) ? '1' : '0', 'Student LMS page visibility toggle.');
        }

        // Also sync doubts_live & free_mock_tests_live
        Setting::set('doubts_live', ! empty($formData['page_visibility_doubts']) ? '1' : '0', 'Doubts live state');
        Setting::set('free_mock_tests_live', ! empty($formData['page_visibility_free_mock_tests']) ? '1' : '0', 'Free & ₹1 Mock Tests live state');

        ActivityLog::record(
            event: 'page_visibility.updated',
            description: 'Super Admin updated student page visibility settings.',
            properties: $formData
        );

        Notification::make()
            ->title('Page Visibility Updated')
            ->body('Student LMS navigation menu updated successfully.')
            ->success()
            ->send();
    }
}

