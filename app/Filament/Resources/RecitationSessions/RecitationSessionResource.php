<?php

namespace App\Filament\Resources\RecitationSessions;

use App\Enums\OnlineMethod;
use App\Enums\RecitationType;
use App\Enums\SessionMode;
use App\Enums\TeacherAttendance;
use App\Filament\Resources\RecitationSessions\Pages\ManageRecitationSessions;
use App\Filament\Support\Fields;
use App\Filament\Support\Filters;
use App\Models\QuranCircle;
use App\Models\QuranCircleStudent;
use App\Models\RecitationSession;
use App\Models\Semester;
use App\Models\Student;
use App\Support\Kpi\Kpi;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class RecitationSessionResource extends Resource
{
    protected static ?string $model = RecitationSession::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'فريق التحفيظ';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'لقاء';

    protected static ?string $pluralModelLabel = 'اللقاءات (الجلسات)';

    private static function held(Get $get): bool
    {
        $value = $get('teacher_attendance');

        return ($value instanceof TeacherAttendance ? $value : TeacherAttendance::tryFrom((string) $value)) !== TeacherAttendance::Apologized;
    }

    /** The circle the form is about: picked in the form, or the circle page it was opened from. */
    private static function circleId(callable $get, mixed $livewire): ?int
    {
        $id = $get('quran_circle_id');

        if (blank($id) && $livewire instanceof RelationManager) {
            $id = $livewire->getOwnerRecord()->getKey();
        }

        return filled($id) ? (int) $id : null;
    }

    /** @return array<int, int> */
    private static function rosterIds(?int $circleId): array
    {
        return $circleId ? QuranCircleStudent::query()->where('quran_circle_id', $circleId)->pluck('student_id')->all() : [];
    }

    public static function formComponents(bool $withCircle = true): array
    {
        return [
            Grid::make(2)->schema([
                ...($withCircle ? [
                    Select::make('quran_circle_id')
                        ->label('الحلقة')
                        ->options(fn () => QuranCircle::query()->visibleTo(auth()->user())
                            ->where('semester_id', Semester::current()?->id)->orderBy('name')->pluck('name', 'id'))
                        ->getSearchResultsUsing(fn (string $search) => QuranCircle::query()->visibleTo(auth()->user())
                            ->where('name', 'like', "%{$search}%")->limit(30)->pluck('name', 'id'))
                        ->getOptionLabelUsing(fn ($value) => QuranCircle::query()->visibleTo(auth()->user())->find($value)?->name)
                        ->searchable()
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('presentStudents', [])),
                ] : []),
                DatePicker::make('held_on')->label('تاريخ اللقاء')->native(false)->displayFormat('d/m/Y')->default(now())->required(),
                ToggleButtons::make('teacher_attendance')
                    ->label('حالة اللقاء')
                    ->options(TeacherAttendance::class)
                    ->default(TeacherAttendance::Held)
                    ->inline()->grouped()->required()->live(),
                ToggleButtons::make('mode')
                    ->label('نمط اللقاء')
                    ->options(SessionMode::class)
                    ->default(SessionMode::InPerson)
                    ->inline()->grouped()->required()->live(),
                TextInput::make('duration_minutes')->label('المدة')->suffix('دقيقة')->numeric()->minValue(0)->default(60)
                    ->visible(fn (Get $get) => self::held($get)),
                Toggle::make('is_compensation')
                    ->label('لقاء تعويضي')
                    ->helperText('فعّلها إذا كان هذا اللقاء تعويضاً عن لقاء اعتذر عنه المعلم.')
                    ->inline(false),
            ]),
            Section::make('أساليب اللقاء الأونلاين')
                ->compact()
                ->visible(fn (Get $get) => self::held($get) && self::isOnline($get))
                ->schema([
                    CheckboxList::make('online_methods')
                        ->label('الأساليب المستخدمة')
                        ->options(OnlineMethod::class)
                        ->columns(4)
                        ->live(),
                    TextInput::make('online_methods_other')
                        ->label('أساليب أخرى')
                        ->maxLength(255)
                        ->visible(fn (Get $get) => in_array(OnlineMethod::Other->value, array_map(fn ($m) => $m instanceof OnlineMethod ? $m->value : $m, (array) $get('online_methods')), true))
                        ->required(fn (Get $get) => in_array(OnlineMethod::Other->value, array_map(fn ($m) => $m instanceof OnlineMethod ? $m->value : $m, (array) $get('online_methods')), true)),
                ]),
            Section::make('الحضور')
                ->compact()
                ->visible(fn (Get $get) => self::held($get))
                ->schema([
                    Text::make('أضف طلاب الحلقة من صفحة الحلقة أولاً ليظهروا هنا.')
                        ->color('warning')
                        ->visible(fn (Get $get, $livewire) => self::rosterIds(self::circleId($get, $livewire)) === []),
                    CheckboxList::make('presentStudents')
                        ->label('الطلاب الحاضرون')
                        ->relationship('presentStudents', 'name', modifyQueryUsing: fn (Builder $query, Get $get, $livewire) => $query
                            ->whereIn('students.id', self::rosterIds(self::circleId($get, $livewire)))
                            ->orderBy('name'))
                        ->bulkToggleable()
                        ->columns(['default' => 2, 'md' => 3])
                        ->live(),
                ]),
            Section::make('التسميع')
                ->description('لكل طالب: حفظ أم مراجعة، ومن أين إلى أين. تُحسب الصفحات تلقائياً من المصحف.')
                ->compact()
                ->visible(fn (Get $get) => self::held($get))
                ->schema([
                    Repeater::make('recitations')
                        ->hiddenLabel()
                        ->relationship()
                        ->defaultItems(0)
                        ->addActionLabel('إضافة تسميع')
                        ->itemLabel(function (array $state): ?string {
                            $name = filled($state['student_id'] ?? null) ? Student::find($state['student_id'])?->name : null;
                            $type = $state['type'] ?? null;
                            $type = ($type instanceof RecitationType ? $type : RecitationType::tryFrom((string) $type))?->getLabel();

                            return collect([$name, $type])->filter()->implode(' — ') ?: null;
                        })
                        ->collapsible()
                        ->schema([
                            Grid::make(2)->schema([
                                Select::make('student_id')
                                    ->label('الطالب')
                                    ->options(fn (Get $get, $livewire) => Student::query()
                                        ->whereIn('id', self::rosterIds(self::circleId(fn ($path) => $get('../../'.$path), $livewire)))
                                        ->orderBy('name')->pluck('name', 'id'))
                                    ->required()
                                    ->live(),
                                ToggleButtons::make('type')
                                    ->label('النوع')
                                    ->options(RecitationType::class)
                                    ->default(RecitationType::Memorization)
                                    ->inline()->grouped()->required(),
                            ]),
                            Fields::ayahRange(['from_surah', 'from_ayah', 'to_surah', 'to_ayah'], required: true, label: 'من – إلى'),
                        ]),
                ]),
            Section::make('التفسير')
                ->compact()
                ->visible(fn (Get $get) => self::held($get))
                ->columns(1)
                ->schema([
                    Textarea::make('tafsir_summary')->label('ملخص التفسير (المحاور)')->rows(3),
                    TextInput::make('preparation_source')->label('مصدر التحضير')->maxLength(255),
                ]),
            Textarea::make('notes')->label('ملاحظات')->rows(2),
        ];
    }

    private static function isOnline(Get $get): bool
    {
        $value = $get('mode');

        return ($value instanceof SessionMode ? $value : SessionMode::tryFrom((string) $value)) === SessionMode::Online;
    }

    public static function tableColumns(bool $withCircle = true): array
    {
        return [
            TextColumn::make('held_on')->label('التاريخ')->date('d/m/Y')->sortable(),
            ...($withCircle ? [TextColumn::make('circle.name')->label('الحلقة')->searchable()
                ->description(fn (RecitationSession $r) => $r->circle?->teacher?->name)] : []),
            TextColumn::make('teacher_attendance')->label('الحالة')->badge(),
            IconColumn::make('is_compensation')->label('تعويضية')->boolean()->trueIcon(Heroicon::OutlinedArrowPath)->falseIcon(Heroicon::OutlinedMinus)->alignCenter(),
            TextColumn::make('mode')->label('النمط')->badge()->toggleable(),
            TextColumn::make('present_students')->label('الحضور')
                ->tooltip(fn (RecitationSession $r) => $r->presentStudents->pluck('name')->implode('، ') ?: null)
                ->formatStateUsing(fn (RecitationSession $r) => Kpi::ratio($r->present_students, $r->total_students))
                ->extraAttributes(['class' => 'tabular-nums']),
            TextColumn::make('new_pages')->label('حفظ جديد')->numeric(decimalPlaces: 1)->toggleable(),
            TextColumn::make('revision_pages')->label('مراجعة')->numeric(decimalPlaces: 1)->toggleable(),
            TextColumn::make('pages_recited')->label('المسمّع')->numeric(decimalPlaces: 1)->weight('medium')
                ->summarize(Sum::make()->label('المجموع')->numeric(decimalPlaces: 1)),
            TextColumn::make('tafsir_summary')->label('التفسير')->limit(50)->wrap()->placeholder('—')->toggleable(),
            TextColumn::make('online_methods')->label('أساليب الأونلاين')
                ->state(fn (RecitationSession $r) => OnlineMethod::describe($r->online_methods, $r->online_methods_other))
                ->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('duration_minutes')->label('المدة')->suffix(' د')->toggleable(isToggledHiddenByDefault: true),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components(self::formComponents());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['circle.teacher', 'presentStudents']))
            ->defaultSort('held_on', 'desc')
            ->columns(self::tableColumns())
            ->filters([
                Filters::period('circle'),
                Filters::perSemesterRecord('quran_circle_id', 'circle', 'الحلقة'),
                Filters::gender('circle.teacher', 'جنس المعلم'),
                SelectFilter::make('teacher_attendance')->label('الحالة')->options(TeacherAttendance::class),
            ])
            ->recordActions([ActionGroup::make([
                EditAction::make()->modalWidth('4xl')->after(fn (RecitationSession $record) => $record->recalculate()),
                DeleteAction::make(),
            ])])
            ->emptyStateHeading('لا توجد جلسات مسجلة');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user());
    }

    public static function getPages(): array
    {
        return ['index' => ManageRecitationSessions::route('/')];
    }
}
