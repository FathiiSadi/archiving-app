<?php

namespace App\Filament\Resources\QuranCourses;

use App\Enums\CourseKind;
use App\Filament\Resources\QuranCourses\Pages\ManageQuranCourses;
use App\Filament\Support\Columns;
use App\Filament\Support\Fields;
use App\Filament\Support\Filters;
use App\Models\QuranCircle;
use App\Models\QuranCourse;
use App\Support\Kpi\Kpi;
use App\Support\Quran\CircleProgress;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Courses (المساقات): the plan circles follow in a semester. A Quran course's achievement is
 * the average achievement of its circles; hadith and other courses are rated by hand.
 */
class QuranCourseResource extends Resource
{
    protected static ?string $model = QuranCourse::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = 'فريق التحفيظ';

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'مساق';

    protected static ?string $pluralModelLabel = 'المساقات';

    protected static ?string $recordTitleAttribute = 'name';

    private static function isQuran(mixed $kind): bool
    {
        return ($kind instanceof CourseKind ? $kind : CourseKind::tryFrom((string) $kind)) === CourseKind::Quran;
    }

    public static function achievement(QuranCourse $course): ?float
    {
        if ($course->kind !== CourseKind::Quran) {
            return $course->achievement_rate === null ? null : (float) $course->achievement_rate;
        }

        $rates = $course->circles->map(fn (QuranCircle $c) => CircleProgress::for($c)->summary()['avg_achievement'])->filter(fn ($r) => $r !== null);

        return $rates->isEmpty() ? null : Kpi::avg($rates->avg());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Fields::semester(),
            TextInput::make('name')->label('اسم المساق')->required()->maxLength(255),
            ToggleButtons::make('kind')->label('النوع')->options(CourseKind::class)->default(CourseKind::Quran)
                ->inline()->grouped()->required()->live()->columnSpanFull(),
            Textarea::make('plan')->label('خطة المساق')->rows(4)->columnSpanFull(),
            Fields::link('plan_url', 'ملف الخطة')->columnSpanFull(),
            Fields::ayahRange(QuranCourse::TARGET_FIELDS, label: 'المطلوب خلال الفصل (هدف افتراضي لحلقات المساق)')
                ->visible(fn (Get $get) => self::isQuran($get('kind'))),
            TextInput::make('achievement_rate')->label('نسبة الإنجاز')->numeric()->minValue(0)->maxValue(100)->suffix('٪')
                ->helperText('تُدخل يدوياً لمساقات الأحاديث وغير القرآنية.')
                ->visible(fn (Get $get) => ! self::isQuran($get('kind'))),
            Textarea::make('notes')->label('ملاحظات')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['semester', 'circles'])->withCount('circles'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label('المساق')->searchable()->weight('medium')
                    ->description(fn (QuranCourse $r) => $r->targetLabel()),
                TextColumn::make('kind')->label('النوع')->badge(),
                Columns::semester(),
                TextColumn::make('circles_count')->label('الحلقات')->alignCenter(),
                TextColumn::make('achievement')->label('نسبة الإنجاز')->badge()->color('primary')
                    ->state(fn (QuranCourse $r) => Kpi::percent(self::achievement($r)))
                    ->description(fn (QuranCourse $r) => $r->kind === CourseKind::Quran ? 'متوسط إنجاز الحلقات' : 'مُدخلة يدوياً'),
                TextColumn::make('plan')->label('الخطة')->limit(60)->wrap()->placeholder('—')->toggleable(),
                Columns::link('plan_url', 'ملف الخطة'),
            ])
            ->filters([
                Filters::period(),
                SelectFilter::make('kind')->label('النوع')->options(CourseKind::class),
            ])
            ->recordActions([ActionGroup::make([EditAction::make()->modalWidth('3xl'), DeleteAction::make()])])
            ->emptyStateHeading('لا توجد مساقات في هذا الفصل');
    }

    public static function getPages(): array
    {
        return ['index' => ManageQuranCourses::route('/')];
    }
}
