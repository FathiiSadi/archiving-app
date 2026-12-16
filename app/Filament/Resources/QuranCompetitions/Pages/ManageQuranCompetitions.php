<?php

namespace App\Filament\Resources\QuranCompetitions\Pages;

use App\Filament\Resources\QuranCompetitions\QuranCompetitionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageQuranCompetitions extends ManageRecords
{
    protected static string $resource = QuranCompetitionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->modalWidth('3xl'),
        ];
    }
}
