<?php

namespace App\Filament\Resources\TajweedLessons;

use App\Enums\LessonType;
use App\Enums\OnlineMethod;
use App\Enums\SessionMode;
use App\Filament\Resources\TajweedLessons\Pages\ManageTajweedLessons;
use App\Filament\Support\Columns;
use App\Filament\Support\Fields;
use App\Filament\Support\Filters;
use App\Models\Semester;
use App\Models\TajweedEnrollment;
use App\Models\TajweedLesson;
use App\Models\TajweedSection;
use App\Support\Kpi\Kpi;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class TajweedLessonResource extends Resource
{
    protected static ?string $model = TajweedLesson::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string|UnitEnum|null $navigationGroup = 'فريق التجويد';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'درس';

    protected static ?string $pluralModelLabel = 'المحاضرات والدروس العملية';

    private static function sectionId(callable $get, mixed $livewire): ?int
    {
        $id = $get('tajweed_section_id');

        if (blank($id) && $livewire instanceof RelationManager) {
            $id = $livewire->getOwnerRecord()->getKey();
        }

        return filled($id) ? (int) $id : null;
    }

    /** @return array<int, int> */
    private static function enrolledIds(?int $sectionId): array
    {
        return $sectionId ? TajweedEnrollment::query()->where('tajweed_section_id', $sectionId)->pluck('student_id')->all() : [];
    }

    private static function isOnline(Get $get): bool
    {
        $value = $get('mode');

        return ($value instanceof SessionMode ? $value : SessionMode::tryFrom((string) $value)) === SessionMode::Online;
    }

    private static function wantsOther(Get $get): bool
    {
        return in_array(OnlineMethod::Other->value, array_map(fn ($m) => $m instanceof OnlineMethod ? $m->value : $m, (array) $get('online_methods')), true);
    }

    public static function formComponents(bool $withSection = true): array
    {
        return [
            Grid::make(2)->schema([
                ...($withSection ? [
                    Select::make('tajweed_section_id')
                        ->label('الشعبة')
                        ->options(fn () => TajweedSection::query()->visibleTo(auth()->user())
                            ->where('semester_id', Semester::current()?->id)->orderBy('name')->pluck('name', 'id'))
                        ->getSearchResultsUsing(fn (string $search) => TajweedSection::query()->visibleTo(auth()->user())
                            ->where('name', 'like', "%{$search}%")->limit(30)->pluck('name', 'id'))
                        ->getOptionLabelUsing(fn ($value) => TajweedSection::query()->visibleTo(auth()->user())->find($value)?->name)
                        ->searchable()
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('presentStudents', [])),
                ] : []),
                DatePicker::make('held_on')->label('التاريخ')->native(false)->displayFormat('d/m/Y')->default(now())->required(),
                ToggleButtons::make('type')->label('النوع')->options(LessonType::class)->default(LessonType::Theoretical)
                    ->inline()->grouped()->required()->live(),
                ToggleButtons::make('mode')->label('نمط اللقاء')->options(SessionMode::class)->default(SessionMode::InPerson)
                    ->inline()->grouped()->required()->live(),
                TextInput::make('topic')->label('المادة النظرية التي أُعطيت')->maxLength(255)->columnSpanFull(),
            ]),
            Section::make('أساليب اللقاء الأونلاين')
                ->compact()
                ->visible(fn (Get $get) => self::isOnline($get))
                ->schema([
                    CheckboxList::make('online_methods')->label('الأساليب المستخدمة')->options(OnlineMethod::class)->columns(4)->live(),
                    TextInput::make('online_methods_other')->label('أساليب أخرى')->maxLength(255)
                        ->visible(fn (Get $get) => self::wantsOther($get))
                        ->required(fn (Get $get) => self::wantsOther($get)),
                ]),
            Section::make('الحضور')
                ->compact()
                ->schema([
                    Text::make('سجّل طلاب الشعبة أولاً ليظهروا هنا.')
                        ->color('warning')
                        ->visible(fn (Get $get, $livewire) => self::enrolledIds(self::sectionId($get, $livewire)) === []),
                    CheckboxList::make('presentStudents')
                        ->label('الطلاب الحاضرون')
                        ->relationship('presentStudents', 'name', modifyQueryUsing: fn (Builder $query, Get $get, $livewire) => $query
                            ->whereIn('students.id', self::enrolledIds(self::sectionId($get, $livewire)))
                            ->orderBy('name'))
                        ->bulkToggleable()
                        ->columns(['default' => 2, 'md' => 3]),
                ]),
            Section::make('موضع القراءة العملي')
                ->description('من أين إلى أين قرأوا في هذا اللقاء. تُحسب الصفحات تلقائياً من المصحف.')
                ->compact()
                ->schema([Fields::ayahRange(TajweedLesson::READING_FIELDS, label: 'من – إلى')]),
            Grid::make(2)->schema([
                Fields::rating('interaction_rating', 'تفاعل الطلاب (1–5)'),
                Fields::rating('correction_rating', 'تصحيح التلاوة العملي (1–5)')
                    ->visible(fn (Get $get) => in_array($get('type'), [LessonType::Practical, LessonType::Practical->value], true)),
                Textarea::make('notes')->label('ملاحظات')->rows(2)->columnSpanFull(),
            ]),
        ];
    }

    public static function tableColumns(bool $withSection = true): array
    {
        return [
            TextColumn::make('held_on')->label('التاريخ')->date('d/m/Y')->sortable(),
            ...($withSection ? [TextColumn::make('section.name')->label('الشعبة')->searchable()
                ->description(fn (TajweedLesson $r) => $r->section?->level?->name)] : []),
            TextColumn::make('type')->label('النوع')->badge(),
            TextColumn::make('topic')->label('المادة النظرية')->wrap()->placeholder('—')->toggleable(),
            TextColumn::make('reading_pages')->label('القراءة العملية')
                ->formatStateUsing(fn (TajweedLesson $r) => $r->readingLabel())
                ->description(fn (TajweedLesson $r) => (float) $r->reading_pages > 0 ? Kpi::number((float) $r->reading_pages, 1).' صفحة' : null)
                ->placeholder('—')->wrap(),
            TextColumn::make('present_count')->label('الحضور')
                ->formatStateUsing(fn (TajweedLesson $r) => Kpi::ratio($r->present_count, $r->enrolled_count))
                ->tooltip(fn (TajweedLesson $r) => $r->presentStudents->pluck('name')->implode('، ') ?: null)
                ->description(fn (TajweedLesson $r) => Kpi::percent($r->attendanceRate()))
                ->extraAttributes(['class' => 'tabular-nums']),
            TextColumn::make('absence')->label('الغياب')
                ->state(fn (TajweedLesson $r) => Kpi::percent(Kpi::rate(max(0, $r->enrolled_count - $r->present_count), $r->enrolled_count)))
                ->toggleable(),
            Columns::rating('interaction_rating', 'التفاعل'),
            Columns::rating('correction_rating', 'تصحيح التلاوة'),
            TextColumn::make('online_methods')->label('أساليب الأونلاين')
                ->state(fn (TajweedLesson $r) => OnlineMethod::describe($r->online_methods, $r->online_methods_other))
                ->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components(self::formComponents());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['section.level', 'presentStudents']))
            ->defaultSort('held_on', 'desc')
            ->columns(self::tableColumns())
            ->filters([
                Filters::period('section'),
                Filters::perSemesterRecord('tajweed_section_id', 'section', 'الشعبة'),
                Filters::gender('section.instructor', 'جنس المدرّس'),
                SelectFilter::make('type')->label('النوع')->options(LessonType::class),
            ])
            ->recordActions([ActionGroup::make([
                EditAction::make()->modalWidth('4xl')->after(fn (TajweedLesson $record) => $record->recalculate()),
                DeleteAction::make(),
            ])])
            ->emptyStateHeading('لا توجد دروس مسجلة');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user());
    }

    public static function getPages(): array
    {
        return ['index' => ManageTajweedLessons::route('/')];
    }
}
