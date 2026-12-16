<?php

namespace App\Filament\Resources\QuranCircles;

use App\Filament\Resources\QuranCircles\Pages\CreateQuranCircle;
use App\Filament\Resources\QuranCircles\Pages\EditQuranCircle;
use App\Filament\Resources\QuranCircles\Pages\ListQuranCircles;
use App\Filament\Resources\QuranCircles\Pages\ViewQuranCircle;
use App\Filament\Resources\QuranCircles\RelationManagers\EvaluationsRelationManager;
use App\Filament\Resources\QuranCircles\RelationManagers\SessionsRelationManager;
use App\Filament\Resources\QuranCircles\RelationManagers\StudentsRelationManager;
use App\Filament\Support\Columns;
use App\Filament\Support\Fields;
use App\Filament\Support\Filters;
use App\Models\QuranCircle;
use App\Support\Kpi\Kpi;
use App\Support\Quran\CircleProgress;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class QuranCircleResource extends Resource
{
    protected static ?string $model = QuranCircle::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = 'فريق التحفيظ';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'حلقة';

    protected static ?string $pluralModelLabel = 'الحلقات';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('بيانات الحلقة')
                ->icon(Heroicon::OutlinedBookOpen)
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    Fields::semester(),
                    TextInput::make('name')->label('اسم الحلقة')->required()->maxLength(255),
                    Select::make('quran_teacher_id')
                        ->label('المعلم')
                        ->relationship('teacher', 'name', fn (Builder $query) => $query->where('is_active', true))
                        ->searchable()
                        ->preload()
                        ->required(),
                    Select::make('quran_course_id')
                        ->label('المساق')
                        ->relationship('course', 'name', fn (Builder $query, Get $get) => $query->where('semester_id', $get('semester_id')))
                        ->searchable()
                        ->preload()
                        ->helperText('الحلقات التي تتبع نفس الخطة تُجمع تحت مساق واحد.'),
                    TextInput::make('capacity')->label('السعة (عدد الطلاب)')->numeric()->minValue(0)->required(),
                    TextInput::make('planned_sessions')->label('عدد اللقاءات المطلوبة خلال الفصل')->numeric()->minValue(0)->default(0)
                        ->helperText('يحدده قائد التحفيظ، وتُحسب منه نسبة التزام المعلم.'),
                    Fields::ratingOutOfTen('teacher_rating', 'تقييم المعلم')
                        ->helperText('تقييم أداء المعلم في هذه الحلقة لهذا الفصل.'),
                    TextInput::make('schedule')->label('الموعد')->placeholder('مثال: الأحد والثلاثاء 12:30')->maxLength(255),
                    TextInput::make('location')->label('المكان')->maxLength(255),
                ]),
            Section::make('المطلوب خلال الفصل')
                ->description('الهدف الافتراضي لطلاب الحلقة. يمكن تعديله لكل طالب من قائمة الطلاب.')
                ->icon(Heroicon::OutlinedFlag)
                ->columnSpanFull()
                ->schema([Fields::ayahRange(QuranCircle::TARGET_FIELDS, label: 'من – إلى')]),
            Section::make('الأرشفة')
                ->icon(Heroicon::OutlinedArchiveBox)
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    Fields::archiveStatus(),
                    Fields::link('drive_folder_url', 'مجلد الحلقة', 'رابط مجلد كشوفات الحلقة على Google Drive'),
                    Textarea::make('notes')->label('ملاحظات')->rows(2)->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['semester', 'teacher', 'course'])
                ->withCount('enrollments')
                ->withSum('sessions', 'pages_recited')
                ->withAvg('evaluations', 'average'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('الحلقة')->searchable()->weight('medium')
                    ->description(fn (QuranCircle $r) => $r->schedule),
                TextColumn::make('teacher.name')->label('المعلم')->searchable(),
                Columns::semester(),
                TextColumn::make('enrollments_count')->label('الطلاب')->alignCenter()
                    ->description(fn (QuranCircle $r) => $r->course?->name),
                TextColumn::make('teacher_commitment')->label('التزام المعلم')
                    ->state(fn (QuranCircle $r) => Kpi::percent(CircleProgress::for($r)->summary()['teacher_commitment']))
                    ->description(fn (QuranCircle $r) => Kpi::ratio(CircleProgress::for($r)->summary()['held'], $r->planned_sessions ?: '—').' لقاء'),
                TextColumn::make('avg_achievement')->label('متوسط الإنجاز')->badge()->color('primary')
                    ->state(fn (QuranCircle $r) => Kpi::percent(CircleProgress::for($r)->summary()['avg_achievement'])),
                Columns::rating('teacher_rating', 'تقييم المعلم', 10)
                    ->visible(fn () => ! auth()->user()?->isTeacher()),
                TextColumn::make('sessions_sum_pages_recited')->label('الصفحات المسمّعة')
                    ->numeric(decimalPlaces: 0)->placeholder('0')->alignCenter(),
                Columns::rating('evaluations_avg_average', 'جودة الحلقة')
                    ->visible(fn () => ! auth()->user()?->isTeacher()),
                Columns::archiveStatus(),
                Columns::link('drive_folder_url', 'المجلد'),
            ])
            ->filters([
                Filters::period(),
                SelectFilter::make('quran_teacher_id')->label('المعلم')->relationship('teacher', 'name'),
                Filters::gender('teacher', 'جنس المعلم'),
                Filters::archiveStatus(),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    Columns::previewAction('drive_folder_url', 'معاينة المجلد'),
                    DeleteAction::make(),
                ]),
            ])
            ->emptyStateHeading('لا توجد حلقات في هذا الفصل');
    }

    /** The circle page (for the teacher and the Quran leader): its details and semester follow-up. */
    public static function infolist(Schema $schema): Schema
    {
        $summary = fn (QuranCircle $record) => CircleProgress::for($record)->summary();

        return $schema->columns(1)->components([
            Section::make('معلومات الحلقة')
                ->columns(['default' => 2, 'md' => 4])
                ->schema([
                    TextEntry::make('teacher.name')->label('المعلم'),
                    TextEntry::make('schedule')->label('الموعد')->placeholder('—'),
                    TextEntry::make('location')->label('المكان')->placeholder('—'),
                    TextEntry::make('course.name')->label('المساق')->placeholder('—'),
                    TextEntry::make('students_count')->label('عدد الطلاب')
                        ->state(fn (QuranCircle $record) => $summary($record)['students']),
                    TextEntry::make('target')->label('المطلوب خلال الفصل')
                        ->state(fn (QuranCircle $record) => $record->defaultTargetSource()?->targetLabel())
                        ->placeholder('لكل طالب حسب خطته')
                        ->columnSpan(3),
                ]),
            Section::make('متابعة الفصل')
                ->columns(['default' => 2, 'md' => 4])
                ->schema([
                    TextEntry::make('teacher_commitment')->label('نسبة التزام المعلم')
                        ->state(fn (QuranCircle $record) => Kpi::percent($summary($record)['teacher_commitment']))
                        ->helperText(fn (QuranCircle $record) => 'أقام '.$summary($record)['held'].' من '.($record->planned_sessions ?: '—').' لقاء')
                        ->size('lg')->weight('bold'),
                    TextEntry::make('pages')->label('إجمالي الصفحات المسمّعة')
                        ->state(fn (QuranCircle $record) => Kpi::number($summary($record)['pages'], 1))
                        ->size('lg')->weight('bold'),
                    TextEntry::make('points')->label('مجموع نقاط الطلاب')
                        ->state(fn (QuranCircle $record) => Kpi::number($summary($record)['points'], 1))
                        ->helperText('5 لكل صفحة حفظ، 1.5 لكل صفحة مراجعة')
                        ->size('lg')->weight('bold'),
                    TextEntry::make('avg_attendance')->label('متوسط حضور الطلاب')
                        ->state(fn (QuranCircle $record) => Kpi::percent($summary($record)['avg_attendance']))
                        ->size('lg')->weight('bold'),
                    TextEntry::make('avg_achievement')->label('نسبة إنجاز الحلقة')
                        ->state(fn (QuranCircle $record) => Kpi::percent($summary($record)['avg_achievement']))
                        ->helperText('متوسط إنجاز الطلاب من المطلوب')
                        ->size('lg')->weight('bold')->color('primary'),
                ]),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user());
    }

    public static function getRelations(): array
    {
        return [StudentsRelationManager::class, SessionsRelationManager::class, EvaluationsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListQuranCircles::route('/'),
            'create' => CreateQuranCircle::route('/create'),
            'view' => ViewQuranCircle::route('/{record}'),
            'edit' => EditQuranCircle::route('/{record}/edit'),
        ];
    }
}
