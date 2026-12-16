<?php

namespace App\Filament\Resources\Sponsors;

use App\Enums\Gender;
use App\Enums\SponsorStatus;
use App\Enums\Team;
use App\Filament\Resources\Sponsors\Pages\ManageSponsors;
use App\Filament\Support\Columns;
use App\Filament\Support\Fields;
use App\Filament\Support\Filters;
use App\Models\Sponsor;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Sponsors and the outreach to them: who contacts each company, where it stands, and what came of it. */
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
        return $schema->columns(1)->components([
            Section::make('الجهة')
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('اسم الشركة / الجهة')->required()->maxLength(255),
                    TextInput::make('contact_person')->label('الشخص المسؤول في الجهة')->maxLength(255),
                    Fields::phone(),
                    Fields::gender()->label('القسم'),
                    Textarea::make('contact_details')->label('بيانات تواصل أخرى')
                        ->helperText('أرقام إضافية، بريد إلكتروني، تحويلة…')->rows(2)->columnSpanFull(),
                ]),
            Section::make('التواصل')
                ->columns(2)
                ->schema([
                    Select::make('status')->label('الحالة')->options(SponsorStatus::class)
                        ->default(SponsorStatus::NotContacted)->required()->native(false),
                    TextInput::make('responsible_member')->label('عضو الفريق المسؤول عن التواصل')->maxLength(255)
                        ->datalist(fn () => Sponsor::query()->whereNotNull('responsible_member')->distinct()->orderBy('responsible_member')->pluck('responsible_member')->all()),
                    TextInput::make('contact_method')->label('طريقة التواصل')->placeholder('اتصال، واتساب، بريد، زيارة…')->maxLength(255),
                    DatePicker::make('contacted_on')->label('تاريخ التواصل')->native(false)->displayFormat('d/m/Y'),
                    DatePicker::make('follow_up_on')->label('تاريخ المتابعة')->native(false)->displayFormat('d/m/Y'),
                    Textarea::make('response')->label('رد الجهة')->rows(2)->columnSpanFull(),
                    Textarea::make('next_step')->label('الخطوة القادمة')->rows(2)->columnSpanFull(),
                ]),
            Section::make('الرعاية والتعامل')
                ->columns(2)
                ->schema([
                    Textarea::make('contribution')->label('ماذا قدّم')->rows(2)->columnSpanFull(),
                    Textarea::make('expectations')->label('ماذا يريد بالمقابل')->rows(2)->columnSpanFull(),
                    Textarea::make('dealing_notes')->label('ملاحظات عن التعامل معه')->rows(2)->columnSpanFull(),
                    Toggle::make('do_not_deal_again')->label('لا نرغب بالتعامل معه مجدداً')->live()->columnSpanFull(),
                    Textarea::make('do_not_deal_reason')->label('السبب')->rows(2)->columnSpanFull()
                        ->visible(fn (Get $get) => (bool) $get('do_not_deal_again'))
                        ->required(fn (Get $get) => (bool) $get('do_not_deal_again')),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('الجهة')->searchable()->sortable()->weight('medium')
                    ->description(fn (Sponsor $r) => $r->contact_person),
                TextColumn::make('gender')->label('القسم')->badge()->toggleable()
                    ->formatStateUsing(fn (Gender $state) => $state === Gender::Male ? 'قسم الذكور' : 'قسم الإناث'),
                TextColumn::make('status')->label('الحالة')->badge()->sortable(),
                TextColumn::make('responsible_member')->label('المسؤول عن التواصل')->searchable()->placeholder('—')->toggleable(),
                Columns::phone(Team::Activities),
                TextColumn::make('follow_up_on')->label('المتابعة')->date('d/m/Y')->sortable()->placeholder('—')->toggleable(),
                TextColumn::make('contribution')->label('ماذا قدّم')->limit(50)->wrap()->placeholder('—')->toggleable(),
                TextColumn::make('expectations')->label('ماذا يريد بالمقابل')->limit(50)->wrap()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('do_not_deal_again')->label('نتعامل معه مجدداً')
                    ->state(fn (Sponsor $r) => ! $r->do_not_deal_again)
                    ->boolean()->alignCenter()->toggleable()
                    ->tooltip(fn (Sponsor $r) => $r->do_not_deal_again ? $r->do_not_deal_reason : null),
            ])
            ->filters([
                SelectFilter::make('status')->label('الحالة')->options(SponsorStatus::class)->multiple(),
                Filters::gender(label: 'القسم'),
                SelectFilter::make('responsible_member')->label('المسؤول عن التواصل')
                    ->options(fn () => Sponsor::query()->whereNotNull('responsible_member')->distinct()->orderBy('responsible_member')->pluck('responsible_member', 'responsible_member')->all())
                    ->searchable(),
                TernaryFilter::make('do_not_deal_again')->label('التعامل مجدداً')
                    ->trueLabel('لا نتعامل معه')->falseLabel('نتعامل معه'),
            ])
            ->recordActions([ActionGroup::make([
                EditAction::make()->modalWidth('4xl'),
                DeleteAction::make(),
            ])])
            ->emptyStateHeading('لا يوجد رعاة بعد');
    }

    public static function getPages(): array
    {
        return ['index' => ManageSponsors::route('/')];
    }
}
