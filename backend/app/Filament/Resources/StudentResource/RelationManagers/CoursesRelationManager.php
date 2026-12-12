<?php

namespace App\Filament\Resources\StudentResource\RelationManagers;

use App\Filament\Support\AssignCourseAction;
use App\Models\Course;
use App\Services\Courses\EnrollmentService;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Courses this student can access. Admins can manually assign or remove courses here.
 */
class CoursesRelationManager extends RelationManager
{
    protected static string $relationship = 'courses';

    protected static ?string $title = 'Purchased courses';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->weight('bold'),
                TextColumn::make('pivot.purchase_date')->label('Purchased on')->dateTime('d M Y, h:i A')->placeholder('—'),
                TextColumn::make('pivot.amount')->label('Paid')->money('INR')->placeholder('—'),
                TextColumn::make('pivot.expires_at')->label('Valid until')->dateTime('d M Y')->placeholder('Lifetime'),
            ])
            ->recordActions([
                AssignCourseAction::extendValidity(function (Course $record) {
                    return \App\Models\Enrollment::where('user_id', $this->getOwnerRecord()->id)
                        ->where('course_id', $record->id)
                        ->first();
                }),
                Action::make('remove')
                    ->label('Remove access')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Course $record) => "Remove access to {$record->title}?")
                    ->modalDescription('This student will lose access to the course content and tests immediately.')
                    ->modalSubmitActionLabel('Remove Access')
                    ->action(function (Course $record) {
                        app(EnrollmentService::class)->remove($this->getOwnerRecord(), $record, auth('admin')->user());
                        \Filament\Notifications\Notification::make()->title('Course access removed')->danger()->send();
                    }),
            ])
            ->toolbarActions([
                AssignCourseAction::forStudent(fn () => $this->getOwnerRecord()),
            ])
            ->emptyStateHeading('No courses assigned yet')
            ->emptyStateDescription('Courses appear here when the student buys or is assigned one.');
    }
}
