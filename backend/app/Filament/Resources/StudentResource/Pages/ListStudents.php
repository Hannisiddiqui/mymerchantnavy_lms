<?php

namespace App\Filament\Resources\StudentResource\Pages;

use App\Filament\Resources\StudentResource;
use App\Filament\Support\AssignCourseAction;
use App\Filament\Support\RemoveCourseAccessAction;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStudents extends ListRecords
{
    protected static string $resource = StudentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            AssignCourseAction::global(),
            RemoveCourseAccessAction::global(),
            CreateAction::make()->label('Add student'),
        ];
    }
}
