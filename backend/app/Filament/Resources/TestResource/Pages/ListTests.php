<?php

namespace App\Filament\Resources\TestResource\Pages;

use App\Enums\TestKind;
use App\Filament\Resources\TestResource;
use App\Models\Course;
use App\Services\Courses\CourseOutline;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListTests extends ListRecords
{
    protected static string $resource = TestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New test'),
            Action::make('createFolder')
                ->label('New Mock Test Folder')
                ->icon('heroicon-m-folder-plus')
                ->color('warning')
                ->modalHeading('Create Mock Test Folder')
                ->modalDescription('Create a folder to group mock tests for a specific course (e.g. “Maths Mock Tests”).')
                ->schema([
                    Select::make('course_id')
                        ->label('Course')
                        ->relationship('course', 'title')
                        ->required()
                        ->searchable()
                        ->preload(),
                    TextInput::make('title')
                        ->label('Folder Title')
                        ->required()
                        ->placeholder('e.g. Maths Mock Tests, Physics Tests, Full Length Mock Series'),
                    Textarea::make('description')
                        ->label('Folder Description (Optional)')
                        ->placeholder('Brief note for students about what tests this folder contains'),
                ])
                ->action(function (array $data) {
                    $course = Course::findOrFail((int) $data['course_id']);
                    $folder = app(CourseOutline::class)->addMockTestFolder($course, $data['title'], $data['description'] ?? null);
                    Notification::make()->title("Folder “{$folder->title}” created for {$course->title}!")->success()->send();
                }),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All Tests'),
            'mock' => Tab::make('Mock Tests')->modifyQueryUsing(fn (Builder $query) => $query->where('kind', TestKind::Mock)),
            'practice' => Tab::make('Practice Tests')->modifyQueryUsing(fn (Builder $query) => $query->where('kind', TestKind::Practice)),
        ];
    }
}
