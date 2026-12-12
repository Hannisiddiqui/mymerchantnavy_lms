<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StudentFunnelResource\Pages;
use App\Models\StudentFunnel;
use App\Services\WordPress\WordPressFunnelService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class StudentFunnelResource extends Resource
{
    protected static ?string $model = StudentFunnel::class;

    protected static ?string $navigationLabel = 'Pass Funnels & Drop-offs';

    protected static ?string $modelLabel = 'funnel entry';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-funnel';

    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 4;

    public static function canViewAny(): bool
    {
        $admin = auth('admin')->user();
        return $admin && ($admin->isSuperAdmin() || $admin->hasPermission('manage_students'));
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return auth('admin')->user()?->isSuperAdmin() ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('phone')->disabled(),
            TextInput::make('name'),
            TextInput::make('city'),
            TextInput::make('age')->numeric(),
            TextInput::make('email')->email(),
            Select::make('stage')->options([
                'otp_verified' => 'OTP Verified',
                'details_filled' => 'Details Filled',
                'payment_initiated' => 'Left at Payment',
                'payment_abandoned' => 'Payment Abandoned',
                'paid' => 'Paid & Enrolled',
            ]),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Student')
                    ->state(fn (StudentFunnel $r) => $r->name ?: 'OTP Verified (' . $r->phone . ')')
                    ->searchable(['name', 'phone', 'email', 'city'])
                    ->weight('bold')
                    ->description(fn (StudentFunnel $r) => trim($r->phone . ($r->email ? " • {$r->email}" : ''))),

                TextColumn::make('city')
                    ->label('City & Age')
                    ->state(fn (StudentFunnel $r) => trim(($r->city ?: '—') . ($r->age ? " ({$r->age}y)" : ''))),

                TextColumn::make('course_title')
                    ->label('Pass / Page')
                    ->state(fn (StudentFunnel $r) => $r->course_title ?: $r->course_slug)
                    ->description(fn (StudentFunnel $r) => $r->page_slug ? "/{$r->page_slug}/" : null),

                TextColumn::make('stage')
                    ->label('Stage')
                    ->badge()
                    ->state(fn (StudentFunnel $r) => $r->stageLabel())
                    ->color(fn (string $state): string => match ($state) {
                        'Paid & Enrolled' => 'success',
                        'Left at Payment', 'Payment Abandoned' => 'danger',
                        'Details Completed', 'Payment Initiated' => 'warning',
                        default => 'info',
                    }),

                IconColumn::make('left_at_payment')
                    ->label('Drop-off')
                    ->boolean()
                    ->trueIcon('heroicon-o-exclamation-triangle')
                    ->trueColor('danger')
                    ->falseIcon('heroicon-o-check-circle')
                    ->falseColor('success'),

                TextColumn::make('reminder_count')
                    ->label('Reminders')
                    ->badge()
                    ->color('gray')
                    ->description(fn (StudentFunnel $r) => $r->last_reminded_at ? $r->last_reminded_at->diffForHumans() : 'None yet'),

                TextColumn::make('updated_at')
                    ->label('Last Activity')
                    ->dateTime('d M Y, h:i A')
                    ->sortable(),
            ])
            ->defaultSort('updated_at', 'desc')
            ->filters([
                TernaryFilter::make('left_at_payment')
                    ->label('Left at Payment')
                    ->trueLabel('Dropped at Payment Only')
                    ->falseLabel('Completed / Not Dropped'),
                SelectFilter::make('stage')->options([
                    'otp_verified' => 'OTP Verified',
                    'details_filled' => 'Details Filled',
                    'payment_initiated' => 'Payment Initiated (Drop-off)',
                    'payment_abandoned' => 'Payment Abandoned',
                    'paid' => 'Paid',
                ]),
            ])
            ->recordActions([
                Action::make('send_reminder')
                    ->label('Send Reminder')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('warning')
                    ->visible(fn (StudentFunnel $r) => $r->stage !== 'paid')
                    ->form([
                        Select::make('channel')
                            ->label('Delivery Channel')
                            ->options(['both' => 'Email + SMS (if gateway active)', 'email' => 'Email Only', 'sms' => 'SMS Only'])
                            ->default('both')
                            ->required(),
                        TextInput::make('subject')
                            ->default(fn (StudentFunnel $r) => 'You are one step away from your ' . ($r->course_title ?: 'Course Pass') . '!')
                            ->required(),
                        Textarea::make('message')
                            ->label('Custom Message')
                            ->default(fn (StudentFunnel $r) => "Hi " . ($r->name ?: 'Aspirant') . ", you are just one step away from completing your " . ($r->course_title ?: 'Merchant Navy Pass') . " enrollment. Click below or revisit mymerchantnavy.com to finish in seconds without re-entering your details!")
                            ->rows(4)
                            ->required(),
                    ])
                    ->action(function (StudentFunnel $record, array $data, WordPressFunnelService $service) {
                        $pageSlug = $record->page_slug ?: 'gp-rating';
                        $resumeLink = 'https://mymerchantnavy.com/' . trim($pageSlug, '/') . '/';
                        $html = '<p>' . nl2br(e($data['message'])) . '</p><p><a href="' . e($resumeLink) . '" style="display:inline-block;padding:12px 22px;background:#0b1e3d;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:700;">Complete Your Purchase &rarr;</a></p>';

                        $res = $service->sendReminder([
                            'funnel_id' => $record->id,
                            'channel' => $data['channel'],
                            'subject' => $data['subject'],
                            'email_html' => $html,
                            'sms_text' => $data['message'] . ' ' . $resumeLink,
                        ]);

                        if ($res['email_sent'] || $res['sms_sent']) {
                            Notification::make()->title('Recovery reminder sent')->success()->send();
                        } else {
                            Notification::make()->title('No channel delivered')->body(implode('; ', $res['errors']) ?: 'Missing email or live SMS gateway')->warning()->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStudentFunnels::route('/'),
        ];
    }
}

