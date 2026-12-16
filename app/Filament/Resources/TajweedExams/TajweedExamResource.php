<?php

namespace App\Filament\Resources\TajweedExams;

use App\Filament\Resources\TajweedExams\Pages\ManageTajweedExams;
use App\Filament\Support\Columns;
use App\Filament\Support\Fields;
use App\Filament\Support\Filters;
use App\Models\TajweedExam;
use App\Support\Kpi\Kpi;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** End-of-course exams (course accreditation): the exam form, how hard it was, and the pass rate. */
class TajweedExamResource extends Resource
{
    protected static ?string $model = TajweedExam::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'فريق التجويد';

    protected static ?int $navigationSort = 7;

    protected static ?string $modelLabel = 'امتحان';

    protected static ?string $pluralModelLabel = 'امتحانات نهاية المساقات';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Fields::semester(),
            Select::make('tajweed_level_id')->label('المستوى')
                ->relationship('level', 'name', fn (Builder $query) => $query->orderBy('sort_order'))
                ->preload()->required(),
            TextInput::make('name')->label('اسم الامتحان')->required()->maxLength(255),
            DatePicker::make('held_on')->label('التاريخ')->native(false)->displayFormat('d/m/Y'),
            Fields::link('exam_form_url', 'نموذج الامتحان')->columnSpanFull(),
            Fields::rating('difficulty', 'مستوى الصعوبة (1 سهل – 5 صعب جداً)')->columnSpanFull(),
            Textarea::make('notes')->label('تقييم الامتحان وملاحظات')->rows(3)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['semester', 'level']))
            ->defaultSort('held_on', 'desc')
            ->columns([
                TextColumn::make('name')->label('الامتحان')->searchable()->weight('medium')
                    ->description(fn (TajweedExam $r) => $r->level?->name),
                Columns::semester(),
                TextColumn::make('held_on')->label('التاريخ')->date('d/m/Y')->sortable()->placeholder('—'),
                TextColumn::make('pass_rate')->label('نسبة النجاح')->badge()->color('primary')
                    ->state(fn (TajweedExam $r) => Kpi::percent($r->results()['rate']))
                    ->description(fn (TajweedExam $r) => $r->results()['passed'].' من '.$r->results()['decided'].' طالب'),
                Columns::rating('difficulty', 'الصعوبة'),
                Columns::link('exam_form_url', 'النموذج'),
            ])
            ->filters([
                Filters::period(),
                SelectFilter::make('tajweed_level_id')->label('المستوى')->relationship('level', 'name'),
            ])
            ->recordActions([ActionGroup::make([EditAction::make()->modalWidth('3xl'), DeleteAction::make()])])
            ->emptyStateHeading('لا توجد امتحانات مسجلة');
    }

    public static function getPages(): array
    {
        return ['index' => ManageTajweedExams::route('/')];
    }
}
