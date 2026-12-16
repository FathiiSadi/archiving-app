<?php

namespace App\Filament\Resources\Activities;

use App\Enums\ActivityStatus;
use App\Enums\Team;
use App\Filament\Resources\Activities\Pages\CreateActivity;
use App\Filament\Resources\Activities\Pages\EditActivity;
use App\Filament\Resources\Activities\Pages\ListActivities;
use App\Filament\Resources\Activities\Pages\ViewActivity;
use App\Filament\Resources\Activities\RelationManagers\GuestsRelationManager;
use App\Filament\Resources\Activities\RelationManagers\PurchasesRelationManager;
use App\Filament\Support\Columns;
use App\Filament\Support\Fields;
use App\Filament\Support\Filters;
use App\Models\Activity;
use App\Models\ActivityType;
use App\Models\ApprovedActivity;
use App\Support\Kpi\Kpi;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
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

class ActivityResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'فريق الأنشطة';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'نشاط';

    protected static ?string $pluralModelLabel = 'الأنشطة';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Tabs::make('activity')
                ->persistTabInQueryString()
                ->contained(false)
                ->tabs([
                    Tab::make('بيانات النشاط')->icon(Heroicon::OutlinedClipboardDocumentList)->schema(self::detailsSchema()),
                    Tab::make('الملفات')->icon(Heroicon::OutlinedFolderOpen)
                        ->badge(fn (?Activity $record) => $record ? (count(Activity::REQUIRED_FILES) - count($record->missingRequiredFiles())).'/'.count(Activity::REQUIRED_FILES) : null)
                        ->badgeColor(fn (?Activity $record) => $record && $record->missingRequiredFiles() === [] ? 'success' : 'warning')
                        ->schema(self::filesSchema()),
                    Tab::make('تقييم النشاط')->icon(Heroicon::OutlinedStar)->schema(self::evaluationSchema()),
                ]),
        ]);
    }

    /** @return array<int, Component> */
    private static function detailsSchema(): array
    {
        return [
            Section::make('بيانات النشاط')
                ->description('اختر النشاط من القائمة المعتمدة للفصل، أو اكتب اسمه.')
                ->columns(2)
                ->schema([
                    Fields::semester()
                        ->afterStateUpdated(fn (Set $set) => $set('approved_activity_id', null)),
                    Select::make('approved_activity_id')
                        ->label('من قائمة الأنشطة المعتمدة')
                        ->options(fn (Get $get) => ApprovedActivity::optionsFor(Team::Activities, $get('semester_id')))
                        ->native(false)
                        ->searchable()
                        ->live()
                        ->afterStateUpdated(function (?string $state, Set $set): void {
                            if ($state && ($approved = ApprovedActivity::find($state))) {
                                $set('name', $approved->name);
                            }
                        })
                        ->helperText('اختياري — يملأ اسم النشاط تلقائياً.'),
                    TextInput::make('name')
                        ->label('اسم النشاط')
                        ->required()
                        ->maxLength(255)
                        ->columnSpanFull(),
                    Select::make('activity_type_id')
                        ->label('نوع النشاط')
                        ->options(fn () => ActivityType::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                        ->native(false)
                        ->searchable(),
                    DatePicker::make('held_on')
                        ->label('تاريخ التنفيذ')
                        ->native(false)
                        ->displayFormat('d/m/Y'),
                    TextInput::make('location')
                        ->label('المكان')
                        ->maxLength(255),
                    TextInput::make('expected_attendance')
                        ->label('الحضور المتوقع')
                        ->numeric()
                        ->minValue(0)
                        ->default(0)
                        ->required()
                        ->live(onBlur: true),
                    ToggleButtons::make('status')
                        ->label('حالة النشاط')
                        ->options(ActivityStatus::class)
                        ->default(ActivityStatus::Planned)
                        ->inline()
                        ->required()
                        ->live()
                        ->columnSpanFull(),
                    Textarea::make('notes')->label('ملاحظات')->rows(3)->columnSpanFull(),
                ]),
        ];
    }

    /** @return array<int, Component> */
    private static function filesSchema(): array
    {
        $step = 0;

        return [
            Section::make('الملفات الأساسية')
                ->description('أربعة ملفات بالترتيب. تكتمل أرشفة النشاط عند رفعها كلها.')
                ->columns(2)
                ->schema([
                    Text::make(function (Get $get): string {
                        $missing = collect(Activity::REQUIRED_FILES)->filter(fn ($label, $field) => blank($get($field)));

                        return $missing->isEmpty()
                            ? 'اكتملت الملفات الأساسية الأربعة.'
                            : 'ناقص: '.$missing->implode('، ');
                    })->color(fn (Get $get) => collect(Activity::REQUIRED_FILES)->keys()->every(fn ($f) => filled($get($f))) ? 'success' : 'warning')
                        ->columnSpanFull(),
                    ...collect(Activity::REQUIRED_FILES)->map(function (string $label, string $field) use (&$step) {
                        $step++;

                        return Fields::link($field, "{$step}. {$label}", 'رابط الملف على Google Drive')->live(onBlur: true);
                    })->values()->all(),
                ]),
            Section::make('ملفات إضافية')
                ->description('مثل ملفات المسابقات ودوكيومنت الإعلامي.')
                ->schema([
                    Fields::link('drive_folder_url', 'مجلد التوثيق', 'رابط مجلد الصور والتقارير على Google Drive'),
                    Repeater::make('files')
                        ->label('الملفات')
                        ->relationship()
                        ->orderColumn('sort')
                        ->columns(2)
                        ->defaultItems(0)
                        ->addActionLabel('إضافة ملف')
                        ->itemLabel(fn (array $state) => $state['title'] ?? null)
                        ->schema([
                            TextInput::make('title')->label('اسم الملف')->required()->maxLength(255),
                            Fields::link('url', 'الرابط')->required(),
                        ]),
                ]),
        ];
    }

    /** @return array<int, Component> */
    private static function evaluationSchema(): array
    {
        return [
            Section::make('النماذج')
                ->columns(2)
                ->schema([
                    Fields::link('registration_form_url', 'فورم التسجيل', 'رابط نموذج التسجيل'),
                    Fields::link('evaluation_form_url', 'فورم التقييم', 'رابط نموذج التقييم'),
                ]),
            Section::make('نتيجة النشاط')
                ->description('تُدخل يدوياً من نتائج النماذج.')
                ->columns(2)
                ->schema([
                    TextInput::make('actual_attendance')
                        ->label('عدد الحضور')
                        ->numeric()
                        ->minValue(0)
                        ->required(fn (Get $get) => self::isCompleted($get('status')))
                        ->live(onBlur: true),
                    TextInput::make('duration_minutes')
                        ->label('مدة النشاط (بالدقائق)')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(1440),
                    Text::make(function (Get $get): string {
                        $rate = Kpi::rate((int) $get('actual_attendance'), (int) $get('expected_attendance'));

                        return $rate === null ? 'نسبة الحضور: —' : 'نسبة الحضور من المتوقع: '.Kpi::percent($rate);
                    })->color('gray')->columnSpanFull(),
                    Fields::rating('rating', 'نتيجة التقييم (1–5)')
                        ->required(fn (Get $get) => self::isCompleted($get('status')))
                        ->columnSpanFull(),
                    Textarea::make('agenda')->label('الأجندة التي نُفّذت')->rows(4)->columnSpanFull(),
                ]),
            Section::make('المشاكل والدروس المستفادة')
                ->schema([
                    Textarea::make('problems')
                        ->label('المشاكل التي حصلت في النشاط')
                        ->helperText('للاستفادة منها في المرات القادمة.')
                        ->rows(4),
                ]),
        ];
    }

    private static function isCompleted(mixed $status): bool
    {
        return ($status instanceof ActivityStatus ? $status : ActivityStatus::tryFrom((string) $status)) === ActivityStatus::Completed;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['semester', 'type'])->withSum('purchases', 'total_cost'))
            ->defaultSort('held_on', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label('النشاط')
                    ->weight('medium')
                    ->description(fn (Activity $r) => $r->type?->name)
                    ->searchable()
                    ->wrap(),
                Columns::semester(),
                TextColumn::make('held_on')->label('التاريخ')->date('d/m/Y')->sortable()->placeholder('—'),
                TextColumn::make('status')->label('الحالة')->badge()->sortable(),
                TextColumn::make('actual_attendance')
                    ->label('الحضور')
                    ->formatStateUsing(fn (Activity $r) => $r->actual_attendance === null ? null : Kpi::ratio($r->actual_attendance, $r->expected_attendance))
                    ->description(fn (Activity $r) => $r->attendanceRate() === null ? null : Kpi::percent($r->attendanceRate()))
                    ->placeholder('—')
                    ->extraAttributes(['class' => 'tabular-nums']),
                Columns::rating('rating', 'التقييم'),
                Columns::money('purchases_sum_total_cost', 'المصروفات')->placeholder('0 د.أ'),
                Columns::archiveStatus()
                    ->description(fn (Activity $r) => (count(Activity::REQUIRED_FILES) - count($r->missingRequiredFiles())).'/'.count(Activity::REQUIRED_FILES).' ملفات')
                    ->tooltip(fn (Activity $r) => $r->missingRequiredFiles() ? 'ناقص: '.implode('، ', $r->missingRequiredFiles()) : null),
                Columns::link('drive_folder_url', 'التوثيق'),
            ])
            ->filters([
                Filters::period(),
                SelectFilter::make('status')->label('الحالة')->options(ActivityStatus::class),
                SelectFilter::make('activity_type_id')->label('النوع')->relationship('type', 'name'),
                Filters::archiveStatus(),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    Columns::previewAction('drive_folder_url', 'معاينة مجلد التوثيق'),
                    DeleteAction::make(),
                ]),
            ])
            ->emptyStateHeading('لا توجد أنشطة في هذا الفصل')
            ->emptyStateDescription('ابدأ بأرشفة أول نشاط — لن يستغرق الأمر أكثر من دقيقتين.');
    }

    public static function getRelations(): array
    {
        return [
            PurchasesRelationManager::class,
            GuestsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivities::route('/'),
            'create' => CreateActivity::route('/create'),
            'view' => ViewActivity::route('/{record}'),
            'edit' => EditActivity::route('/{record}/edit'),
        ];
    }
}
