<?php

namespace App\Filament\Resources\TajweedLessons\Pages;

use App\Filament\Resources\TajweedLessons\TajweedLessonResource;
use App\Models\TajweedLesson;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTajweedLessons extends ManageRecords
{
    protected static string $resource = TajweedLessonResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->modalWidth('4xl')->after(fn (TajweedLesson $record) => $record->recalculate()),
        ];
    }
}
