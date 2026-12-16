<?php

namespace App\Filament\Resources\QuranCourses\Pages;

use App\Filament\Resources\QuranCourses\QuranCourseResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageQuranCourses extends ManageRecords
{
    protected static string $resource = QuranCourseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->modalWidth('3xl'),
        ];
    }
}
