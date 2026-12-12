<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DoubtResource\Pages\ListDoubts;
use App\Models\Doubt;
use App\Models\DoubtReply;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Illuminate\Support\Facades\Storage;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\View;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class DoubtResource extends Resource
{
    protected static ?string $model = Doubt::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-question-mark-circle';

    protected static string|\UnitEnum|null $navigationGroup = 'People';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Student Doubts';

    protected static ?string $modelLabel = 'Student Doubt';

    protected static ?string $pluralModelLabel = 'Student Doubts';

    public static function getNavigationBadge(): ?string
    {
        $isLive = filter_var(\App\Models\Setting::get('doubts_live', \App\Models\Setting::get('page_visibility_doubts', '1')), FILTER_VALIDATE_BOOLEAN);
        $openCount = \App\Models\Doubt::where('status', 'open')->count();

        if (! $isLive) {
            return $openCount > 0 ? "BETA ({$openCount})" : 'BETA';
        }

        return $openCount > 0 ? (string) $openCount : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        $isLive = filter_var(\App\Models\Setting::get('doubts_live', \App\Models\Setting::get('page_visibility_doubts', '1')), FILTER_VALIDATE_BOOLEAN);

        return $isLive ? 'warning' : 'info';
    }

    public static function shouldRegisterNavigation(): bool
    {
        return (bool) config('services.doubts.enabled', true);
    }

    public static function canViewAny(): bool
    {
        if (! config('services.doubts.enabled', true)) {
            return false;
        }

        $admin = auth('admin')->user();
        if (! $admin) {
            return false;
        }

        return ! $admin->isStudentPreview();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query) {
                return $query->with(['student', 'course', 'subject', 'topic', 'replies'])
                    ->orderByRaw("CASE WHEN status = 'open' THEN 1 WHEN status = 'answered' THEN 2 ELSE 3 END ASC")
                    ->latest();
            })
            ->columns([
                TextColumn::make('student.student_code')
                    ->label('Student ID')
                    ->placeholder('Not Assigned')
                    ->badge()
                    ->color(fn (?string $state) => filled($state) ? 'primary' : 'gray')
                    ->sortable()
                    ->searchable(),

                TextColumn::make('student.name')
                    ->label('Student Name')
                    ->description(fn (Doubt $record) => $record->student?->email ?: '—')
                    ->searchable(['users.name', 'users.email'])
                    ->weight('bold')
                    ->sortable(),

                TextColumn::make('course.title')
                    ->label('Course')
                    ->wrap()
                    ->sortable()
                    ->searchable(),

                TextColumn::make('subject.title')
                    ->label('Subject')
                    ->badge()
                    ->color('info')
                    ->sortable(),

                TextColumn::make('topic_display')
                    ->label('Topic (Topic No + Name)')
                    ->state(fn (Doubt $record) => $record->formatted_topic)
                    ->wrap()
                    ->searchable(['topic_name', 'topic_number']),

                TextColumn::make('question_text')
                    ->label('Doubt Preview')
                    ->limit(65)
                    ->tooltip(fn (Doubt $record) => $record->question_text)
                    ->wrap(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn ($state) => ucfirst($state))
                    ->color(fn ($state) => match ($state) {
                        'answered' => 'success',
                        'closed' => 'gray',
                        default => 'danger',
                    }),

                TextColumn::make('created_at')
                    ->label('Date')
                    ->dateTime('d M Y, h:i A')
                    ->description(fn (Doubt $record) => $record->created_at?->diffForHumans())
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'open' => 'Open',
                        'answered' => 'Answered',
                        'closed' => 'Closed',
                    ]),

                SelectFilter::make('subject_id')
                    ->label('Subject')
                    ->relationship('subject', 'title'),

                SelectFilter::make('course_id')
                    ->label('Course')
                    ->relationship('course', 'title'),
            ])
            ->recordActions([
                Action::make('reply')
                    ->label('Answer / Thread')
                    ->icon('heroicon-o-chat-bubble-bottom-center-text')
                    ->color('primary')
                    ->modalHeading(fn (Doubt $record) => "Doubt #{$record->id} — " . ($record->student?->name ?? 'Student'))
                    ->modalDescription(fn (Doubt $record) => "{$record->course?->title} › {$record->subject?->title} › {$record->formatted_topic}")
                    ->modalWidth('2xl')
                    ->fillForm(fn (Doubt $record) => [
                        'status' => $record->status === 'closed' ? 'closed' : 'answered',
                    ])
                    ->schema([
                        View::make('filament.resources.doubt-thread-modal')
                            ->viewData(fn (Doubt $record) => ['record' => $record]),

                        Textarea::make('reply_message')
                            ->label('Team / Faculty Response')
                            ->placeholder('Type the solution, explanation, or instructions for the student...')
                            ->rows(4)
                            ->required()
                            ->columnSpanFull(),

                        FileUpload::make('attachment_path')
                            ->label('Attach Video, PDF, or Image (Beta)')
                            ->helperText('Beta: counsellors can upload MP4/WebM/MOV video, PDF, or images. Hidden from live students until you click "Push Media Replies to Live" in the Doubts header.')
                            ->disk('public')
                            ->directory('doubt-replies')
                            ->acceptedFileTypes([
                                'video/mp4',
                                'video/webm',
                                'video/quicktime',
                                'application/pdf',
                                'image/jpeg',
                                'image/png',
                                'image/webp',
                            ])
                            ->maxSize(51200)
                            ->columnSpanFull(),

                        Select::make('status')
                            ->label('Update Doubt Status')
                            ->options([
                                'answered' => 'Answered (Resolved)',
                                'open' => 'Keep Open (Need more information from student)',
                                'closed' => 'Closed',
                            ])
                            ->default('answered')
                            ->required(),
                    ])
                    ->action(function (Doubt $record, array $data) {
                        $admin = Auth::guard('admin')->user();
                        $adminId = $admin?->id;
                        $attachmentUrl = ! empty($data['attachment_path'])
                            ? Storage::disk('public')->url($data['attachment_path'])
                            : null;

                        DoubtReply::create([
                            'doubt_id' => $record->id,
                            'sender_id' => $adminId ?? 1,
                            'sender_role' => 'admin',
                            'message' => $data['reply_message'],
                            'attachment_url' => $attachmentUrl,
                        ]);

                        $record->update([
                            'status' => $data['status'],
                            'replied_by_admin_id' => $adminId,
                            'replied_at' => now(),
                        ]);

                        Notification::make()
                            ->title('Doubt Response Submitted')
                            ->body("Your response was recorded and the doubt marked as {$data['status']}.")
                            ->success()
                            ->send();
                    }),

                Action::make('closeDoubt')
                    ->label('Mark Closed')
                    ->icon('heroicon-o-check-circle')
                    ->color('gray')
                    ->visible(fn (Doubt $record) => $record->status !== 'closed')
                    ->requiresConfirmation()
                    ->modalHeading('Close Doubt Ticket')
                    ->modalDescription('Are you sure you want to mark this doubt ticket as closed?')
                    ->action(function (Doubt $record) {
                        $record->update(['status' => 'closed']);
                        Notification::make()
                            ->title('Doubt Ticket Closed')
                            ->success()
                            ->send();
                    }),

                Action::make('reopenDoubt')
                    ->label('Reopen')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->visible(fn (Doubt $record) => $record->status === 'closed')
                    ->action(function (Doubt $record) {
                        $record->update(['status' => 'open']);
                        Notification::make()
                            ->title('Doubt Ticket Reopened')
                            ->success()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDoubts::route('/'),
        ];
    }
}
