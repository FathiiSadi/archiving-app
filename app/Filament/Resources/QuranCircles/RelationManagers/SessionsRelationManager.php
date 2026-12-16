<?php

namespace App\Filament\Resources\QuranCircles\RelationManagers;

use App\Filament\Resources\RecitationSessions\RecitationSessionResource;
use App\Models\RecitationSession;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class SessionsRelationManager extends RelationManager
{
    protected static string $relationship = 'sessions';

    protected static ?string $title = 'اللقاءات (الجلسات)';

    protected static ?string $modelLabel = 'لقاء';

    protected static ?string $pluralModelLabel = 'اللقاءات';

    /** Rosters and sessions are filled in from the circle page itself (permissions still apply). */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components(RecitationSessionResource::formComponents(withCircle: false));
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('held_on', 'desc')
            ->columns(RecitationSessionResource::tableColumns(withCircle: false))
            ->modifyQueryUsing(fn ($query) => $query->with('presentStudents'))
            ->headerActions([CreateAction::make()->modalWidth('4xl')->after(fn (RecitationSession $record) => $record->recalculate())])
            ->recordActions([
                EditAction::make()->modalWidth('4xl')->after(fn (RecitationSession $record) => $record->recalculate()),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('لا توجد جلسات لهذه الحلقة');
    }
}
