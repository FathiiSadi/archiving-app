<?php

namespace App\Filament\Resources\TajweedGraduates;

use App\Enums\Eligibility;
use App\Filament\Resources\TajweedGraduates\Pages\ListTajweedGraduates;
use App\Filament\Support\Filters;
use App\Models\TajweedEnrollment;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Who completed which level: students marked eligible in a section, across all semesters,
 * so nobody repeats a level or skips one without noticing.
 */
class TajweedGraduateResource extends Resource
{
    protected static ?string $model = TajweedEnrollment::class;

    protected static ?string $slug = 'tajweed-graduates';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckBadge;

    protected static string|UnitEnum|null $navigationGroup = 'فريق التجويد';

    protected static ?int $navigationSort = 8;

    protected static ?string $modelLabel = 'طالب مجتاز';

    protected static ?string $pluralModelLabel = 'سجل المجتازين';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('eligibility', Eligibility::Eligible);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['student', 'section.level', 'section.semester']))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('student.name')->label('الطالب')->searchable()->weight('medium')
                    ->description(fn (TajweedEnrollment $r) => $r->student?->student_number),
                TextColumn::make('section.level.name')->label('المستوى المجتاز')->badge()->color('success'),
                TextColumn::make('section.semester.label')->label('الفصل'),
                TextColumn::make('section.name')->label('الشعبة')->toggleable(),
                TextColumn::make('final_exam_score')->label('علامة الاختبار النهائي')->numeric(decimalPlaces: 1)->placeholder('—')->alignCenter(),
            ])
            ->filters([
                Filters::period('section'),
                SelectFilter::make('level')->label('المستوى')
                    ->relationship('section.level', 'name'),
                Filters::gender('student', 'جنس الطالب'),
            ])
            ->emptyStateHeading('لا يوجد طلاب مجتازون بعد')
            ->emptyStateDescription('يظهر هنا كل طالب تُحدَّد أهليته «مؤهل» في شعبته.');
    }

    /** Team-wide list: instructors see their own students on their section page instead. */
    public static function canViewAny(): bool
    {
        return ! auth()->user()?->isTeacher() && parent::canViewAny();
    }

    public static function getPages(): array
    {
        return ['index' => ListTajweedGraduates::route('/')];
    }
}
