<?php

namespace App\Filament\Resources\CourseResource\Pages;

use App\Filament\Resources\CourseResource;
use App\Filament\Support\AssignCourseAction;
use App\Filament\Support\RemoveCourseAccessAction;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCourses extends ListRecords
{
    protected static string $resource = CourseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            AssignCourseAction::global(),
            RemoveCourseAccessAction::global(),
            CreateAction::make()->label('New course'),
        ];
    }
}
