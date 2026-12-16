<?php

namespace App\Filament\Resources\TajweedExams\Pages;

use App\Filament\Resources\TajweedExams\TajweedExamResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTajweedExams extends ManageRecords
{
    protected static string $resource = TajweedExamResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->modalWidth('3xl'),
        ];
    }
}
