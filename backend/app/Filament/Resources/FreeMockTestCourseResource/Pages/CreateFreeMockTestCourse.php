<?php

namespace App\Filament\Resources\FreeMockTestCourseResource\Pages;

use App\Filament\Resources\FreeMockTestCourseResource;
use Filament\Resources\Pages\CreateRecord;

class CreateFreeMockTestCourse extends CreateRecord
{
    protected static string $resource = FreeMockTestCourseResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['is_free_catalog'] = true;

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('curriculum', ['record' => $this->record]);
    }
}
