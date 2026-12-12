<?php

namespace App\Filament\Resources\EnrollmentResource\Pages;

use App\Filament\Resources\EnrollmentResource;
use App\Filament\Support\AssignCourseAction;
use App\Filament\Support\RemoveCourseAccessAction;
use Filament\Resources\Pages\ListRecords;

class ListEnrollments extends ListRecords
{
    protected static string $resource = EnrollmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            AssignCourseAction::global()->label('Assign course manually'),
            RemoveCourseAccessAction::global(),
        ];
    }
}
