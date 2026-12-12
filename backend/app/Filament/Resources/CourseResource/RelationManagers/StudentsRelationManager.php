<?php

namespace App\Filament\Resources\CourseResource\RelationManagers;

use App\Filament\Support\AssignCourseAction;
use App\Models\User;
use App\Services\Courses\EnrollmentService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

/** Students who bought or were assigned this course. Admins can assign or remove students here. */
class StudentsRelationManager extends RelationManager
{
    protected static string $relationship = 'students';

    protected static ?string $title = 'Students who bought this';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->where('users.is_preview', false))
            ->columns([
                TextColumn::make('email')->searchable(),
                TextColumn::make('name')->searchable()->placeholder('— profile not completed —'),
                TextColumn::make('phone')->label('Mobile')->toggleable()->placeholder('—'),
                TextColumn::make('pivot.purchase_date')->label('Purchased on')->dateTime('d M Y, h:i A')->placeholder('—'),
                TextColumn::make('pivot.amount')->label('Paid')->money('INR')->placeholder('—'),
                TextColumn::make('pivot.expires_at')->label('Valid until')->dateTime('d M Y')->placeholder('Lifetime'),
            ])
            ->recordActions([
                Action::make('remove')
                    ->label('Remove access')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (User $record) => "Remove " . ($record->name ?: ($record->display_name ?: $record->email)) . " from this course?")
                    ->modalDescription('This student will lose access to this course content and tests immediately.')
                    ->modalSubmitActionLabel('Remove Access')
                    ->action(function (User $record) {
                        app(EnrollmentService::class)->remove($record, $this->getOwnerRecord(), auth('admin')->user());
                        Notification::make()->title('Student removed from course')->danger()->send();
                    }),
            ])
            ->toolbarActions([
                AssignCourseAction::forCourse(fn () => $this->getOwnerRecord()),
                BulkAction::make('remove')
                    ->label('Remove access')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Remove access for selected students?')
                    ->modalDescription('All selected students will immediately lose access to this course.')
                    ->modalSubmitActionLabel('Remove Access')
                    ->action(function (Collection $records) {
                        $admin = auth('admin')->user();
                        $course = $this->getOwnerRecord();
                        $records->each(fn (User $u) => app(EnrollmentService::class)->remove($u, $course, $admin));
                        Notification::make()->title('Selected students removed from course')->danger()->send();
                    }),
            ]);
    }
}
