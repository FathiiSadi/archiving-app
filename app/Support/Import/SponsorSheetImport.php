<?php

namespace App\Support\Import;

use App\Enums\Gender;
use App\Enums\SponsorStatus;
use App\Models\Sponsor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Imports the Activities team's sponsor outreach sheet (مبادرة دال - فريق الرعايات).
 *
 *  - Each tab is a team section: "اناث" → female, "ذكور" → male. Rows whose member column says
 *    "قسم الذكور" belong to the male section wherever they appear.
 *  - Phone numbers that Excel turned into numbers (7.7540604E8) are restored (0775406040);
 *    any extra numbers, emails or text are kept in "contact details".
 *  - The same company in the same section is merged into one record.
 *  - Re-running is safe: existing sponsors are matched by name and section, and only their
 *    empty fields are filled, so edits made in the system are never overwritten.
 */
final class SponsorSheetImport
{
    private const HEADERS = [
        'اسم العضو المسؤول عن التواصل' => 'responsible_member',
        'اسم الشركة/الجهة' => 'name',
        'اسم شخص من الشركة' => 'contact_person',
        'بيانات التواصل' => 'contact',
        'طريقة التواصل' => 'contact_method',
        'تاريخ التواصل' => 'contacted_on',
        'تاريخ المتابعة' => 'follow_up_on',
        'الحالة' => 'status',
        'رد الجهة' => 'response',
        'الخطوة القادمة' => 'next_step',
        'ملاحظات' => 'notes',
    ];

    private const MALE_SECTION_MARKER = 'قسم الذكور';

    /** @var array<int, string> */
    public array $warnings = [];

    public int $merged = 0;

    /**
     * Read the workbook into one clean record per sponsor (nothing is saved).
     *
     * @return array<string, array<string, mixed>> keyed by name + section
     */
    public function parse(string $path): array
    {
        $records = [];

        foreach (XlsxReader::read($path) as $sheetName => $rows) {
            $section = match (true) {
                str_contains($sheetName, 'ذكور') => Gender::Male,
                str_contains($sheetName, 'اناث'), str_contains($sheetName, 'إناث') => Gender::Female,
                default => null,
            };

            $columns = $this->headerColumns($rows);
            if ($columns === null) {
                $this->warnings[] = "الورقة «{$sheetName}»: لم يُعثر على صف العناوين، تم تجاهلها.";

                continue;
            }

            [$headerRow, $map] = $columns;

            foreach ($rows as $rowNumber => $cells) {
                if ($rowNumber <= $headerRow) {
                    continue;
                }

                $row = [];
                foreach ($map as $column => $field) {
                    $row[$field] = self::clean($cells[$column] ?? null);
                }

                if ($row['name'] === null) {
                    continue;
                }

                $record = $this->record($row, $section, "«{$sheetName}» صف {$rowNumber}");
                $key = Str::lower(preg_replace('/\s+/u', ' ', $record['name'])).'|'.($record['gender']?->value ?? '');

                if (isset($records[$key])) {
                    $records[$key] = self::merge($records[$key], $record);
                    $this->merged++;
                } else {
                    $records[$key] = $record;
                }
            }
        }

        return $records;
    }

    /**
     * Save the parsed records.
     *
     * @param  array<string, array<string, mixed>>  $records
     * @return array{created: int, updated: int, unchanged: int}
     */
    public function save(array $records): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0];

        foreach ($records as $record) {
            $existing = Sponsor::query()
                ->whereRaw('lower(name) = ?', [Str::lower($record['name'])])
                ->where(fn ($q) => $record['gender'] ? $q->where('gender', $record['gender']) : $q->whereNull('gender'))
                ->first();

            if ($existing === null) {
                Sponsor::create($record);
                $counts['created']++;

                continue;
            }

            // Only fill what is still empty in the system; the status only moves on from "not contacted".
            $fill = collect($record)->except('status')->filter(fn ($value, $field) => filled($value) && blank($existing->{$field}))->all();
            if ($existing->status === SponsorStatus::NotContacted && $record['status'] !== SponsorStatus::NotContacted) {
                $fill['status'] = $record['status'];
            }

            $existing->fill($fill);
            if ($existing->isDirty()) {
                $existing->save();
                $counts['updated']++;
            } else {
                $counts['unchanged']++;
            }
        }

        return $counts;
    }

    /** @return array{0: int, 1: array<string, string>}|null header row number and column letter => field */
    private function headerColumns(array $rows): ?array
    {
        foreach ($rows as $rowNumber => $cells) {
            $map = [];
            foreach ($cells as $column => $value) {
                $field = self::HEADERS[self::clean($value) ?? ''] ?? null;
                if ($field) {
                    $map[$column] = $field;
                }
            }

            if (in_array('name', $map, true)) {
                return [$rowNumber, $map];
            }
        }

        return null;
    }

    private function record(array $row, ?Gender $section, string $where): array
    {
        if ($row['responsible_member'] !== null && str_contains($row['responsible_member'], self::MALE_SECTION_MARKER)) {
            $section = Gender::Male;
            $row['responsible_member'] = null;
        }

        [$phone, $details] = $this->contact($row['contact'], $where);
        [$status, $statusNote] = self::status($row['status'], $row['notes']);

        return [
            'name' => $row['name'],
            'gender' => $section,
            'responsible_member' => $row['responsible_member'],
            'contact_person' => $row['contact_person'],
            'phone' => $phone,
            'contact_details' => $details,
            'contact_method' => $row['contact_method'],
            'contacted_on' => $this->date($row['contacted_on'], $where),
            'follow_up_on' => $this->date($row['follow_up_on'], $where),
            'status' => $status,
            'response' => $row['response'],
            'next_step' => $row['next_step'],
            'dealing_notes' => collect([$row['notes'], $statusNote])->filter()->implode("\n") ?: null,
        ];
    }

    /**
     * The main phone number and anything else in the contact cell.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function contact(?string $raw, string $where): array
    {
        if ($raw === null || in_array($raw, ['—', '-', '–'], true)) {
            return [null, null];
        }

        // A cell Excel stored as a number: 7.7540604E8 → 775406040.
        if (preg_match('/^-?\d+(\.\d+)?(E[+-]?\d+)?$/i', $raw)) {
            if (str_starts_with($raw, '-')) {
                $this->warnings[] = "{$where}: رقم التواصل «{$raw}» غير مفهوم (أفسده Excel غالباً)، أدخله يدوياً.";

                return [null, null];
            }

            return [$this->phone(sprintf('%.0f', (float) $raw), $raw, $where), null];
        }

        // Numbers typed right-to-left: "5456121 79 962+" is +962 79 5456121.
        $text = preg_replace_callback('/((?:\d+ )+)962\+/u', fn ($m) => '+962 '.implode(' ', array_reverse(explode(' ', trim($m[1])))), $raw);

        preg_match_all('/\+?\(?\d[\d\s\-\(\)]{5,}\d/u', $text, $matches);
        $phone = null;
        foreach ($matches[0] as $candidate) {
            if ($phone = $this->phone(preg_replace('/\D/', '', $candidate), $raw, $where, warn: false)) {
                break;
            }
        }

        if ($phone === null && $matches[0] !== []) {
            $this->warnings[] = "{$where}: لم يُستخرج رقم واضح من «{$raw}»، حُفظ النص كما هو في بيانات التواصل.";
        }

        // Keep the whole cell when it holds more than that one number (emails, extensions, names…).
        $onlyThePhone = $phone !== null && ltrim(preg_replace('/\D/', '', $raw), '0') === ltrim(preg_replace('/\D/', '', $phone), '0')
            || $phone !== null && self::jordanian(preg_replace('/\D/', '', $raw)) === $phone;

        return [$phone, $onlyThePhone ? null : $raw];
    }

    /** Jordanian numbers in local form (07XXXXXXXX, 06XXXXXXX); other numbers are kept as digits. */
    private function phone(string $digits, string $raw, string $where, bool $warn = true): ?string
    {
        if (strlen($digits) < 7 || strlen($digits) > 15) {
            if ($warn) {
                $this->warnings[] = "{$where}: رقم التواصل «{$raw}» غير صالح، أدخله يدوياً.";
            }

            return null;
        }

        $local = self::jordanian($digits);
        if ($local === null) {
            $this->warnings[] = "{$where}: الرقم «{$raw}» ليس بصيغة أردنية، حُفظ كما هو — راجعه.";

            return $digits;
        }

        return $local;
    }

    private static function jordanian(string $digits): ?string
    {
        $digits = preg_replace('/^00/', '', $digits);

        if (str_starts_with($digits, '962') && strlen($digits) >= 11) {
            $digits = '0'.substr($digits, 3);
        } elseif (preg_match('/^7\d{8}$/', $digits) || preg_match('/^[2-6]\d{7}$/', $digits)) {
            $digits = '0'.$digits;
        }

        return preg_match('/^0(7\d{8}|[2-6]\d{6,7})$/', $digits) ? $digits : null;
    }

    /** @return array{0: SponsorStatus, 1: ?string} the status and, if the sheet's wording did not match one, a note */
    private static function status(?string $status, ?string $notes): array
    {
        $text = trim(($status ?? '').' '.($notes ?? ''));

        $mapped = match (true) {
            $text === '' => SponsorStatus::NotContacted,
            (bool) preg_match('/وافق|تمت الموافقة|راعي/u', $text) => SponsorStatus::Agreed,
            (bool) preg_match('/غير مهتم|رفض|اعتذر|لا يرغب/u', $text) => SponsorStatus::Declined,
            (bool) preg_match('/انتظار|متابعة|لم يرد/u', $text) => SponsorStatus::FollowUp,
            (bool) preg_match('/تم التواصل|تواصلنا|تواصل/u', $text) => SponsorStatus::Contacted,
            default => SponsorStatus::NotContacted,
        };

        $note = $status !== null && $mapped === SponsorStatus::NotContacted ? "الحالة في ملف الرعايات: {$status}" : null;

        return [$mapped, $note];
    }

    private function date(?string $value, string $where): ?string
    {
        if ($value === null) {
            return null;
        }

        try {
            // Excel stores dates as days since 1899-12-30.
            return is_numeric($value)
                ? CarbonImmutable::create(1899, 12, 30)->addDays((int) $value)->toDateString()
                : CarbonImmutable::parse($value)->toDateString();
        } catch (Throwable) {
            $this->warnings[] = "{$where}: التاريخ «{$value}» غير مفهوم، تم تجاهله.";

            return null;
        }
    }

    /** When the same sponsor appears twice, keep the fuller value of each field. */
    private static function merge(array $a, array $b): array
    {
        foreach ($b as $field => $value) {
            if ($field === 'status') {
                $a[$field] = $a[$field] === SponsorStatus::NotContacted ? $value : $a[$field];
            } elseif (is_string($value) && mb_strlen($value) > mb_strlen((string) ($a[$field] ?? ''))) {
                $a[$field] = $value;
            } elseif (blank($a[$field] ?? null)) {
                $a[$field] = $value;
            }
        }

        return $a;
    }

    private static function clean(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim(preg_replace('/\s+/u', ' ', $value));

        return $value === '' ? null : $value;
    }
}
