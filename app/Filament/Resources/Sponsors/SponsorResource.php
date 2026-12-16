<?php

namespace App\Filament\Resources\Sponsors;

use App\Enums\Team;
use App\Filament\Resources\Sponsors\Pages\ManageSponsors;
use App\Filament\Support\Columns;
use App\Filament\Support\Fields;
use App\Models\Sponsor;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

class SponsorResource extends Resource
{
    protected static ?string $model = Sponsor::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static string|UnitEnum|null $navigationGroup = 'فريق الأنشطة';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'راعٍ';

    protected static ?string $pluralModelLabel = 'الرعاة (السبونسرات)';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('اسم الراعي')->required()->maxLength(255),
            TextInput::make('contact_person')->label('الشخص المسؤول')->maxLength(255),
            Fields::phone(),
            Textarea::make('contribution')->label('ماذا قدّم')->rows(2)->columnSpanFull(),
            Textarea::make('expectations')->label('ماذا يريد بالمقابل')->rows(2)->columnSpanFull(),
            Textarea::make('dealing_notes')->label('ملاحظات عن التعامل معه')->rows(2)->columnSpanFull(),
            Toggle::make('do_not_deal_again')->label('لا نرغب بالتعامل معه مجدداً')->live()->columnSpanFull(),
            Textarea::make('do_not_deal_reason')->label('السبب')->rows(2)->columnSpanFull()
                ->visible(fn (Get $get) => (bool) $get('do_not_deal_again'))
                ->required(fn (Get $get) => (bool) $get('do_not_deal_again')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('الراعي')->searchable()->weight('medium')
                    ->description(fn (Sponsor $r) => $r->contact_person),
                Columns::phone(Team::Activities),
                TextColumn::make('contribution')->label('ماذا قدّم')->limit(60)->wrap()->placeholder('—'),
                TextColumn::make('expectations')->label('ماذا يريد بالمقابل')->limit(60)->wrap()->placeholder('—')->toggleable(),
                IconColumn::make('do_not_deal_again')->label('نتعامل معه مجدداً')
                    ->state(fn (Sponsor $r) => ! $r->do_not_deal_again)
                    ->boolean()->alignCenter()
                    ->tooltip(fn (Sponsor $r) => $r->do_not_deal_again ? $r->do_not_deal_reason : null),
            ])
            ->filters([
                TernaryFilter::make('do_not_deal_again')->label('التعامل مجدداً')
                    ->trueLabel('لا نتعامل معه')->falseLabel('نتعامل معه'),
            ])
            ->recordActions([ActionGroup::make([
                EditAction::make()->modalWidth('3xl'),
                DeleteAction::make(),
            ])])
            ->emptyStateHeading('لا يوجد رعاة بعد');
    }

    public static function getPages(): array
    {
        return ['index' => ManageSponsors::route('/')];
    }
}
