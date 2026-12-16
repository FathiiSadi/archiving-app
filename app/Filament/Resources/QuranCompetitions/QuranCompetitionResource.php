<?php

namespace App\Filament\Resources\QuranCompetitions;

use App\Filament\Resources\QuranCompetitions\Pages\ManageQuranCompetitions;
use App\Filament\Support\Columns;
use App\Filament\Support\Fields;
use App\Filament\Support\Filters;
use App\Models\QuranCompetition;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Semester competitions: the surah / hadith plan and the preparations before each one. */
class QuranCompetitionResource extends Resource
{
    protected static ?string $model = QuranCompetition::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static string|UnitEnum|null $navigationGroup = 'فريق التحفيظ';

    protected static ?int $navigationSort = 6;

    protected static ?string $modelLabel = 'مسابقة';

    protected static ?string $pluralModelLabel = 'المسابقات الفصلية';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Fields::semester(),
            TextInput::make('name')->label('اسم المسابقة')->required()->maxLength(255),
            TextInput::make('scope')->label('السورة / الأحاديث')->placeholder('مثال: سورة الكهف، أو الأربعون النووية')->maxLength(255),
            DatePicker::make('held_on')->label('تاريخ المسابقة')->native(false)->displayFormat('d/m/Y'),
            Textarea::make('plan')->label('خطة السورة / الأحاديث')->rows(3)->columnSpanFull(),
            Fields::link('plan_url', 'ملف الخطة')->columnSpanFull(),
            Textarea::make('preparations')->label('التجهيزات قبل المسابقة')
                ->placeholder('مثل: تفعيل جروب المتسابقين، لقاء عن مقاصد السورة…')
                ->rows(3)->columnSpanFull(),
            TextInput::make('participants')->label('عدد المتسابقين')->numeric()->minValue(0),
            Fields::link('drive_folder_url', 'مجلد المسابقة'),
            Textarea::make('notes')->label('ملاحظات')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('semester'))
            ->defaultSort('held_on', 'desc')
            ->columns([
                TextColumn::make('name')->label('المسابقة')->searchable()->weight('medium')
                    ->description(fn (QuranCompetition $r) => $r->scope),
                Columns::semester(),
                TextColumn::make('held_on')->label('التاريخ')->date('d/m/Y')->sortable()->placeholder('—'),
                TextColumn::make('participants')->label('المتسابقون')->alignCenter()->placeholder('—'),
                TextColumn::make('preparations')->label('التجهيزات')->limit(60)->wrap()->placeholder('—')->toggleable(),
                Columns::link('plan_url', 'الخطة'),
                Columns::link('drive_folder_url', 'المجلد'),
            ])
            ->filters([Filters::period()])
            ->recordActions([ActionGroup::make([EditAction::make()->modalWidth('3xl'), DeleteAction::make()])])
            ->emptyStateHeading('لا توجد مسابقات مسجلة');
    }

    public static function getPages(): array
    {
        return ['index' => ManageQuranCompetitions::route('/')];
    }
}
