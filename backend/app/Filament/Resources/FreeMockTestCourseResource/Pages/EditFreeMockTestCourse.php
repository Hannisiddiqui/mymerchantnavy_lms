<?php

namespace App\Filament\Resources\FreeMockTestCourseResource\Pages;

use App\Filament\Resources\FreeMockTestCourseResource;
use Filament\Resources\Pages\EditRecord;

class EditFreeMockTestCourse extends EditRecord
{
    protected static string $resource = FreeMockTestCourseResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['is_free_catalog'] = true;

        return $data;
    }
}
