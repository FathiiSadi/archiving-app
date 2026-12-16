<?php

namespace App\Filament\Resources\TajweedSections\RelationManagers;

use App\Filament\Resources\TajweedLessons\TajweedLessonResource;
use App\Models\TajweedLesson;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class LessonsRelationManager extends RelationManager
{
    protected static string $relationship = 'lessons';

    protected static ?string $title = 'المحاضرات والدروس';

    protected static ?string $modelLabel = 'درس';

    protected static ?string $pluralModelLabel = 'الدروس';

    /** Lessons are logged from the section page itself (permissions still apply). */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components(TajweedLessonResource::formComponents(withSection: false));
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('held_on', 'desc')
            ->columns(TajweedLessonResource::tableColumns(withSection: false))
            ->modifyQueryUsing(fn ($query) => $query->with('presentStudents'))
            ->headerActions([CreateAction::make()->modalWidth('4xl')->after(fn (TajweedLesson $record) => $record->recalculate())])
            ->recordActions([
                EditAction::make()->modalWidth('4xl')->after(fn (TajweedLesson $record) => $record->recalculate()),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('لا توجد دروس لهذه الشعبة');
    }
}
