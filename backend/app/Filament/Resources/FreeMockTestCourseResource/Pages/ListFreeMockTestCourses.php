<?php

namespace App\Filament\Resources\FreeMockTestCourseResource\Pages;

use App\Filament\Resources\FreeMockTestCourseResource;
use App\Models\Setting;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListFreeMockTestCourses extends ListRecords
{
    protected static string $resource = FreeMockTestCourseResource::class;

    protected function getHeaderActions(): array
    {
        $isLive = Setting::get('page_visibility_free_mock_tests', '0') === '1';

        return [
            Action::make('toggle_live_mode')
                ->label($isLive ? '🟢 Live for Students (Click for Beta)' : '🧪 Beta Mode Only (Click to Go Live)')
                ->color($isLive ? 'success' : 'warning')
                ->requiresConfirmation()
                ->modalHeading($isLive ? 'Revert Free & ₹1 Mock Tests to Beta Mode?' : 'Publish Free & ₹1 Mock Tests Live to All Students?')
                ->modalDescription($isLive
                    ? 'Students will no longer see the Free & ₹1 Mock Tests menu or promo strip unless they visit with ?beta=1.'
                    : 'All students and visitors will immediately see the Free & ₹1 Mock Tests section and promotional strip.')
                ->action(function () use ($isLive) {
                    Setting::set('page_visibility_free_mock_tests', $isLive ? '0' : '1');
                    Notification::make()
                        ->title($isLive ? 'Reverted to Beta Mode (?beta=1 only)' : 'Free & ₹1 Mock Tests are now LIVE!')
                        ->success()
                        ->send();
                }),
            Action::make('preview_beta')
                ->label('Preview in LMS (?beta=1)')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('info')
                ->url('https://lms.mymerchantnavy.com/free-mock-tests?beta=1', shouldOpenInNewTab: true),
            CreateAction::make()->label('New Free Course / Mock Test'),
        ];
    }
}
