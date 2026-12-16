<?php

namespace App\Filament\Support;

use App\Enums\ArchiveStatus;
use App\Enums\Gender;
use App\Enums\UserRole;
use App\Models\Semester;
use App\Models\User;
use App\Support\DriveLink;
use App\Support\Kpi\Kpi;
use App\Support\Quran\Mushaf;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/** Reusable, consistent form fields for every team. */
final class Fields
{
    public static function semester(string $name = 'semester_id'): Select
    {
        return Select::make($name)
            ->label('الفصل الدراسي')
            ->options(fn () => Semester::options())
            ->default(fn () => Semester::current()?->id)
            ->required()
            ->native(false)
            ->searchable()
            ->live();
    }

    /**
     * A link to a file or folder in Google Drive (or any other https link).
     * Nothing is ever uploaded to the system itself.
     */
    public static function link(string $name, string $label, string $hint = 'رابط ملف أو مجلد على Google Drive'): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->url()
            ->maxLength(2048)
            ->rule('starts_with:https://')
            ->validationMessages(['starts_with' => 'يجب أن يبدأ الرابط بـ https://'])
            ->placeholder('https://drive.google.com/…')
            ->helperText($hint.' — تأكد من صلاحية المشاركة لفريق المبادرة.')
            ->prefixIcon(Heroicon::OutlinedLink)
            ->suffixAction(
                Action::make('open'.str($name)->studly())
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->tooltip('فتح الرابط')
                    ->url(fn (?string $state) => filled($state) ? $state : null, shouldOpenInNewTab: true)
                    ->visible(fn (?string $state) => filled($state))
            )
            ->dehydrateStateUsing(fn (?string $state) => filled($state) ? trim($state) : null);
    }

    public static function phone(string $name = 'phone'): TextInput
    {
        return TextInput::make($name)
            ->label('رقم الهاتف')
            ->tel()
            ->maxLength(20)
            ->regex('/^\+?[0-9\s\-]{7,20}$/')
            ->validationMessages(['regex' => 'رقم الهاتف غير صحيح.'])
            ->placeholder('07XXXXXXXX')
            ->extraInputAttributes(['dir' => 'ltr'])
            ->prefixIcon(Heroicon::OutlinedPhone)
            ->dehydrateStateUsing(fn (?string $state) => filled($state) ? preg_replace('/[\s\-]/', '', $state) : null);
    }

    public static function gender(string $name = 'gender'): ToggleButtons
    {
        return ToggleButtons::make($name)
            ->label('الجنس')
            ->options(Gender::class)
            ->inline()
            ->grouped();
    }

    /** 1–5 rating as a row of buttons — one click instead of a dropdown. */
    public static function rating(string $name, string $label, bool $required = false): ToggleButtons
    {
        return ToggleButtons::make($name)
            ->label($label)
            ->options([1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5'])
            ->colors([1 => 'danger', 2 => 'warning', 3 => 'gray', 4 => 'info', 5 => 'success'])
            ->inline()
            ->grouped()
            ->required($required);
    }

    /** Rating out of 10 (teachers, vendors). */
    public static function ratingOutOfTen(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->numeric()
            ->minValue(0)
            ->maxValue(10)
            ->step(0.5)
            ->suffix('/ 10');
    }

    public static function money(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->numeric()
            ->minValue(0)
            ->step(0.001)
            ->suffix('د.أ')
            ->extraInputAttributes(['dir' => 'ltr']);
    }

    public static function score(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->numeric()
            ->minValue(0)
            ->maxValue(100)
            ->step(0.25)
            ->suffix('/ 100');
    }

    public static function archiveStatus(): ToggleButtons
    {
        return ToggleButtons::make('archive_status')
            ->label('حالة الأرشفة')
            ->options(ArchiveStatus::class)
            ->icons([
                ArchiveStatus::NotArchived->value => Heroicon::OutlinedXCircle,
                ArchiveStatus::Incomplete->value => Heroicon::OutlinedExclamationTriangle,
                ArchiveStatus::Complete->value => Heroicon::OutlinedCheckBadge,
            ])
            ->default(ArchiveStatus::NotArchived)
            ->inline()
            ->required();
    }

    /**
     * An ayah range in the Madani Mushaf: from surah:ayah to surah:ayah, with a live page count.
     *
     * @param  array{0: string, 1: string, 2: string, 3: string}  $names  from surah, from ayah, to surah, to ayah
     */
    public static function ayahRange(array $names, bool $required = false, string $label = 'النطاق'): Fieldset
    {
        [$fromSurah, $fromAyah, $toSurah, $toAyah] = $names;

        $surah = fn (string $name, string $label) => Select::make($name)
            ->label($label)
            ->options(Mushaf::surahOptions())
            ->searchable()
            ->required($required)
            ->live();

        $ayah = fn (string $name, string $surahField) => TextInput::make($name)
            ->label('الآية')
            ->numeric()
            ->minValue(1)
            ->maxValue(fn (Get $get) => $get($surahField) ? Mushaf::ayahCount((int) $get($surahField)) : 286)
            ->required(fn (Get $get) => $required || filled($get($surahField)))
            ->live(onBlur: true);

        return Fieldset::make($label)
            ->columns(['default' => 2, 'md' => 4])
            ->schema([
                $surah($fromSurah, 'من سورة'),
                $ayah($fromAyah, $fromSurah),
                $surah($toSurah, 'إلى سورة'),
                $ayah($toAyah, $toSurah),
                Text::make(function (Get $get) use ($fromSurah, $fromAyah, $toSurah, $toAyah): ?string {
                    $from = [(int) $get($fromSurah), (int) $get($fromAyah)];
                    $to = [(int) $get($toSurah), (int) $get($toAyah)];

                    if (! Mushaf::isValid(...$from) || ! Mushaf::isValid(...$to)) {
                        return null;
                    }

                    $pages = Mushaf::pages(Mushaf::ayahId(...$from), Mushaf::ayahId(...$to));

                    return 'عدد الصفحات: '.Kpi::number($pages, 2);
                })->color('primary')->columnSpanFull(),
            ])
            ->columnSpanFull();
    }

    /** Links a teacher record to the sign-in an admin created for them (role: teacher). */
    public static function teacherAccount(UserRole $role): Select
    {
        return Select::make('user_id')
            ->label('حساب الدخول')
            ->options(fn () => User::query()->where('role', $role)->where('is_active', true)->orderBy('name')
                ->get()->mapWithKeys(fn (User $u) => [$u->id => "{$u->name} — {$u->email}"]))
            ->searchable()
            ->unique(ignoreRecord: true)
            ->validationMessages(['unique' => 'هذا الحساب مربوط بمعلم آخر.'])
            ->helperText('يُنشئ مدير النظام الحساب بدور «'.$role->getLabel().'»، ثم يُربط هنا ليرى المعلم حلقاته فقط.')
            ->columnSpanFull();
    }

    public static function canPreview(?string $url): bool
    {
        return DriveLink::canPreview($url);
    }
}
