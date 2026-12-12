<?php

namespace App\Filament\Resources\DoubtResource\Pages;

use App\Filament\Resources\DoubtResource;
use App\Models\Doubt;
use App\Models\Setting;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListDoubts extends ListRecords
{
    protected static string $resource = DoubtResource::class;

    public function getDefaultActiveTab(): string|int|null
    {
        return 'open';
    }

    public function getTabs(): array
    {
        return [
            'open' => Tab::make('Open')
                ->icon('heroicon-o-clock')
                ->badge(Doubt::where('status', 'open')->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'open')),

            'answered' => Tab::make('Answered')
                ->icon('heroicon-o-chat-bubble-left-right')
                ->badge(Doubt::where('status', 'answered')->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'answered')),

            'closed' => Tab::make('Closed')
                ->icon('heroicon-o-check-circle')
                ->badge(Doubt::where('status', 'closed')->count())
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'closed')),

            'all' => Tab::make('All Doubts')
                ->icon('heroicon-o-queue-list')
                ->badge(Doubt::count()),
        ];
    }

    protected function getHeaderActions(): array
    {
        $isLive = filter_var(Setting::get('doubts_live', Setting::get('page_visibility_doubts', '0')), FILTER_VALIDATE_BOOLEAN);
        $mediaLive = filter_var(Setting::get('doubt_media_reply_live', '0'), FILTER_VALIDATE_BOOLEAN);

        return [
            Action::make('toggle_media_reply_live')
                ->label($mediaLive ? '🟢 Media Replies: Live' : '🧪 Media Replies: Beta (Click to Make Live)')
                ->color($mediaLive ? 'success' : 'warning')
                ->icon('heroicon-o-film')
                ->tooltip($mediaLive ? 'Counsellor Video/PDF/Image uploads are visible to students.' : 'Currently in Beta (Admin Preview only). Click to make Counsellor Video/PDF/Image replies live for students.')
                ->action(function () use ($mediaLive) {
                    $next = ! $mediaLive;
                    Setting::set('doubt_media_reply_live', $next ? '1' : '0', 'Counsellor media reply live toggle');
                    Notification::make()
                        ->title($next ? 'Counsellor Media Replies are now LIVE!' : 'Counsellor Media Replies set to Beta mode.')
                        ->success()
                        ->send();
                }),
            Action::make('toggle_live_status')
                ->label($isLive ? '🟢 Live for All Students (Click to Revert to Beta)' : '🚀 Push Doubts to Live (1-Click)')
                ->color($isLive ? 'success' : 'primary')
                ->icon($isLive ? 'heroicon-o-check-circle' : 'heroicon-o-rocket-launch')
                ->requiresConfirmation(false)
                ->tooltip($isLive ? 'Doubts is active for all enrolled students. Click to switch back to Beta mode.' : 'Currently in Beta mode. Click to immediately make Doubts visible to all students on the LMS!')
                ->action(function () use ($isLive) {
                    $next = ! $isLive;
                    Setting::set('doubts_live', $next ? '1' : '0', 'Doubts live state');
                    Setting::set('page_visibility_doubts', $next ? '1' : '0', 'Doubts page visibility in student menu');

                    Notification::make()
                        ->title($next ? '🚀 Doubts Module is now LIVE for all students!' : '🟡 Doubts Module reverted to Beta testing mode.')
                        ->body($next ? 'Enrolled students can now see "Doubts" in their LMS sidebar.' : 'Doubts is now hidden from regular students (accessible via Beta link / Super Admin).')
                        ->success()
                        ->send();
                }),

            Action::make('check_beta_lms')
                ->label('👁️ Check Beta Feature in LMS (1-Click)')
                ->color('info')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->tooltip('Open the Student LMS directly in a new tab with Beta Preview active so you can test Doubts immediately.')
                ->url(fn () => rtrim((string) config('lms.student_app_url', 'http://localhost:3000'), '/') . '/doubts?beta=1')
                ->openUrlInNewTab(),

            Action::make('refresh_pdf_topics')
                ->label('🔄 Extract PDF Topics')
                ->color('gray')
                ->icon('heroicon-o-document-magnifying-glass')
                ->tooltip('Re-extract topic headings from all uploaded chapter PDFs for the Doubts Topic selector.')
                ->action(function () {
                    $tool = app(\App\Services\Pdf\PdfTool::class);
                    $pdfs = \App\Models\PdfDocument::all();
                    $count = 0;
                    foreach ($pdfs as $pdf) {
                        $path = \Illuminate\Support\Facades\Storage::disk('local')->path($pdf->file_path);
                        if (! is_file($path)) {
                            continue;
                        }
                        try {
                            $topics = $tool->topics($path);
                            if (! empty($topics)) {
                                \Illuminate\Support\Facades\Cache::put("pdf_topics_v2_{$pdf->id}", $topics, now()->addDays(7));
                                $count++;
                            }
                        } catch (\Throwable) {
                            // skip unreadable pdf
                        }
                    }

                    Notification::make()
                        ->title("Extracted topics from {$count} chapter PDFs!")
                        ->success()
                        ->send();
                }),
        ];
    }
}
