<?php

namespace App\Filament\Resources\Students;

use App\Enums\Team;
use App\Filament\Resources\Students\Pages\ManageStudents;
use App\Filament\Support\Columns;
use App\Filament\Support\Fields;
use App\Filament\Support\Filters;
use App\Models\Student;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class StudentResource extends Resource
{
    protected static ?string $model = Student::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    /** One list shared by both teams; it sits under the viewer's own team. */
    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return auth()->user()?->ledTeam() === Team::Quran ? 'فريق التحفيظ' : 'فريق التجويد';
    }

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'طالب';

    protected static ?string $pluralModelLabel = 'الطلاب (تحفيظ وتجويد)';

    protected static ?string $recordTitleAttribute = 'name';

    public static function formComponents(): array
    {
        return [
            TextInput::make('name')->label('اسم الطالب')->required()->maxLength(255),
            TextInput::make('student_number')->label('الرقم الجامعي')->maxLength(32)->extraInputAttributes(['dir' => 'ltr']),
            Fields::gender(),
            Fields::phone(),
            Textarea::make('notes')->label('ملاحظات')->rows(2)->columnSpanFull(),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components(self::formComponents());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('الطالب')->searchable()->weight('medium'),
                TextColumn::make('student_number')->label('الرقم الجامعي')->searchable()->placeholder('—'),
                TextColumn::make('gender')->label('الجنس')->badge(),
                Columns::phone(auth()->user()?->ledTeam() === Team::Quran ? Team::Quran : Team::Tajweed),
                TextColumn::make('quran_circles_count')->label('حلقات التحفيظ')->counts('quranCircles')->alignCenter(),
                TextColumn::make('enrollments_count')->label('شعب التجويد')->counts('enrollments')->alignCenter(),
            ])
            ->filters([Filters::gender()])
            ->recordActions([ActionGroup::make([EditAction::make()->modalWidth('2xl'), DeleteAction::make()])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageStudents::route('/')];
    }
}
