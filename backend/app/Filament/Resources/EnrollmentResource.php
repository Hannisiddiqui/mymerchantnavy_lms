<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EnrollmentResource\Pages\ListEnrollments;
use App\Models\Enrollment;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

/**
 * Sales > Purchases: who bought which course, when, what they paid and until when it is valid (read-only).
 * This is the page to check when a student says "I paid but cannot see my course".
 */
class EnrollmentResource extends Resource
{
    protected static ?string $model = Enrollment::class;

    protected static ?string $navigationLabel = 'Purchases';

    protected static ?string $modelLabel = 'purchase';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shopping-bag';

    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 1;

    public static function canViewAny(): bool
    {
        $admin = auth('admin')->user();

        return $admin && ! $admin->isStudentPreview();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->real()->with(['user', 'course']))
            ->columns([
                TextColumn::make('purchase_date')->label('Purchased on')->dateTime('d M Y, h:i A')->sortable()
                    ->description(fn (Enrollment $r) => $r->purchase_date?->diffForHumans()),
                TextColumn::make('user.name')->label('Student')->searchable()->placeholder('—')
                    ->state(fn (Enrollment $r) => filled($r->user?->name) ? $r->user->name : ($r->user?->display_name ?: '—'))
                    ->description(fn (Enrollment $r) => $r->user?->email),
                TextColumn::make('user.phone')->label('Mobile')->searchable()->placeholder('—'),
                TextColumn::make('course.title')->label('Course')->sortable()->wrap(),
                TextColumn::make('amount')->label('Paid')->money('INR')->placeholder('—')->sortable()
                    ->description(fn (Enrollment $r) => $r->coupon_code ? "Coupon {$r->coupon_code}" : null),
                TextColumn::make('purchase_type')->label('Type')->badge()
                    ->formatStateUsing(fn (?string $state) => match ($state) { 'paid' => 'Paid', 'free' => 'Free', default => 'Older entry' })
                    ->color(fn (?string $state) => match ($state) { 'paid' => 'success', 'free' => 'info', default => 'gray' }),
                TextColumn::make('expires_at')->label('Valid until')->dateTime('d M Y')->placeholder('Lifetime')->sortable()
                    ->color(fn (Enrollment $r) => $r->isExpired() ? 'danger' : null),
                TextColumn::make('order_id')->label('Order ID')->searchable()->copyable()->placeholder('—')->toggleable(),
                TextColumn::make('payment_id')->label('Payment ID')->searchable()->copyable()->placeholder('—')->toggleable(),
                TextColumn::make('purchase_email_sent_at')->label('Emails sent')->since()->placeholder('Not sent')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('purchase_date', 'desc')
            ->filters([
                SelectFilter::make('course_id')->label('Course')->relationship('course', 'title'),
                SelectFilter::make('purchase_type')->label('Type')->options(['paid' => 'Paid', 'free' => 'Free', 'assigned' => 'Older entry']),
            ])
            ->recordActions([
                \App\Filament\Support\AssignCourseAction::extendValidity(fn (Enrollment $record) => $record),
                Action::make('remove_access')
                    ->label('Remove access')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->visible(fn () => auth('admin')->user()?->isSuperAdmin() || auth('admin')->user()?->hasPermission('manage_students'))
                    ->requiresConfirmation()
                    ->modalHeading(fn (Enrollment $record) => "Revoke access to " . ($record->course?->title ?? 'Course') . "?")
                    ->modalDescription(fn (Enrollment $record) => "This will immediately revoke access for " . ($record->user?->name ?: ($record->user?->display_name ?: $record->user?->email)) . ". Past test results and history will be preserved.")
                    ->modalSubmitActionLabel('Revoke Access')
                    ->action(function (Enrollment $record) {
                        if ($record->user && $record->course) {
                            app(\App\Services\Courses\EnrollmentService::class)->remove($record->user, $record->course, auth('admin')->user(), 'Manually revoked from Purchases table');
                            Notification::make()->title('Course access removed successfully')->danger()->send();
                        }
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulk_remove_access')
                        ->label('Remove access')
                        ->icon('heroicon-o-no-symbol')
                        ->color('danger')
                        ->visible(fn () => auth('admin')->user()?->isSuperAdmin() || auth('admin')->user()?->hasPermission('manage_students'))
                        ->requiresConfirmation()
                        ->modalHeading('Revoke access for selected purchases?')
                        ->modalDescription('This will revoke access for all selected student enrollments.')
                        ->modalSubmitActionLabel('Revoke Access')
                        ->action(function (Collection $records) {
                            $admin = auth('admin')->user();
                            $count = 0;
                            foreach ($records as $enrollment) {
                                if ($enrollment->user && $enrollment->course) {
                                    app(\App\Services\Courses\EnrollmentService::class)->remove($enrollment->user, $enrollment->course, $admin, 'Bulk revoked from Purchases table');
                                    $count++;
                                }
                            }
                            Notification::make()->title("{$count} purchase access grant(s) revoked")->danger()->send();
                        }),
                ]),
            ])
            ->emptyStateHeading('No purchases yet')
            ->emptyStateDescription('Purchases appear here as soon as a student pays.');
    }

    public static function getPages(): array
    {
        return ['index' => ListEnrollments::route('/')];
    }
}
