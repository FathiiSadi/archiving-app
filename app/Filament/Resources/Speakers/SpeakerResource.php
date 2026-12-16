<?php

namespace App\Filament\Resources\Speakers;

use App\Enums\SpeakerStatus;
use App\Enums\Team;
use App\Filament\Resources\Speakers\Pages\ManageSpeakers;
use App\Filament\Support\Columns;
use App\Filament\Support\Fields;
use App\Filament\Support\Filters;
use App\Models\Speaker;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Standing directory of sheikhs and speakers, with whether we hosted them, they apologised, or we can reach out. */
class SpeakerResource extends Resource
{
    protected static ?string $model = Speaker::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMicrophone;

    protected static string|UnitEnum|null $navigationGroup = 'فريق الأنشطة';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'شيخ / متحدث';

    protected static ?string $pluralModelLabel = 'الضيوف والمتحدثون';

    protected static ?string $recordTitleAttribute = 'name';

    /** @return array<int, Component> */
    public static function formComponents(): array
    {
        return [
            TextInput::make('name')->label('الاسم')->required()->maxLength(255),
            Fields::phone(),
            Fields::gender(),
            TextInput::make('affiliation')->label('الجهة / التخصص')->maxLength(255),
            ToggleButtons::make('status')
                ->label('الحالة')
                ->options(SpeakerStatus::class)
                ->default(SpeakerStatus::CanContact)
                ->inline()
                ->required()
                ->helperText('تتحدث تلقائياً عند تسجيل حضوره أو اعتذاره في أحد الأنشطة.')
                ->columnSpanFull(),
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
                TextColumn::make('name')->label('الاسم')->searchable()->weight('medium')
                    ->description(fn (Speaker $r) => $r->affiliation),
                Columns::phone(Team::Activities),
                TextColumn::make('status')->label('الحالة')->badge()->sortable(),
                TextColumn::make('invitations_count')->label('مرات الدعوة')->counts('invitations')->alignCenter()->sortable(),
                TextColumn::make('gender')->label('الجنس')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('notes')->label('ملاحظات')->limit(60)->wrap()->toggleable()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->label('الحالة')->options(SpeakerStatus::class),
                Filters::gender(),
            ])
            ->recordActions([ActionGroup::make([
                EditAction::make()->modalWidth('3xl'),
                DeleteAction::make(),
            ])])
            ->emptyStateHeading('لا يوجد شيوخ أو متحدثون بعد');
    }

    public static function getPages(): array
    {
        return ['index' => ManageSpeakers::route('/')];
    }
}
