<?php

namespace Tests\Feature;

use App\Enums\Gender;
use App\Enums\SponsorStatus;
use App\Models\Sponsor;
use App\Support\Import\SponsorSheetImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class SponsorImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = ['اسم العضو المسؤول عن التواصل', 'اسم الشركة/الجهة', 'اسم شخص من الشركة', 'بيانات التواصل', 'طريقة التواصل', 'تاريخ التواصل', 'تاريخ المتابعة', 'الحالة', 'رد الجهة', 'الخطوة القادمة', 'ملاحظات'];

    /** Builds an .xlsx shaped like the team's sheet: a title, a header row, then sponsors. */
    private function workbook(array $sheets): string
    {
        $path = tempnam(sys_get_temp_dir(), 'sponsors').'.xlsx';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);

        $workbookSheets = $rels = '';
        $n = 0;
        foreach ($sheets as $name => $rows) {
            $n++;
            $workbookSheets .= "<sheet name=\"{$name}\" sheetId=\"{$n}\" r:id=\"rId{$n}\"/>";
            $rels .= "<Relationship Id=\"rId{$n}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$n}.xml\"/>";

            $xml = '';
            foreach (array_merge([['مبادرة دال - فريق الرعايات'], self::HEADER], $rows) as $r => $cells) {
                $xml .= '<row r="'.($r + 1).'">';
                foreach (array_values($cells) as $c => $value) {
                    if ($value === null) {
                        continue;
                    }
                    $ref = chr(65 + $c).($r + 1);
                    $xml .= is_float($value)
                        ? "<c r=\"{$ref}\"><v>".sprintf('%.8E', $value).'</v></c>'
                        : "<c r=\"{$ref}\" t=\"inlineStr\"><is><t>".htmlspecialchars($value).'</t></is></c>';
                }
                $xml .= '</row>';
            }
            $zip->addFromString("xl/worksheets/sheet{$n}.xml", '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$xml.'</sheetData></worksheet>');
        }

        $zip->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$workbookSheets.'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>');
        $zip->close();

        return $path;
    }

    private function sheet(): string
    {
        return $this->workbook([
            'اناث' => [
                ['لين', 'snacksy.jo', null, 7.7540604E8],
                ['هبة', 'تدريس جو', null, '5456121 79 962+ | 5476962 79 962+'],
                ['هبة', 'jordan start', null, '-242.0'],
                ['قسم الذكور', 'the cake shop', null, '0776108000 | 065563738'],
            ],
            'ذكور' => [
                ['محمد', 'the cake shop', null, '0776108000 | 065563738 / marketing@cakeshopco.com'],
                ['محمد', 'almond', null, '796555850 / almondcoffeehouse@gmail.com', null, null, null, null, null, null, 'غير مهتم في السبونسرات'],
                ['omer', 'hammadah', "rae'd hammada", 7.95535943E8],
            ],
        ]);
    }

    public function test_sheet_is_cleaned_merged_and_saved(): void
    {
        $import = new SponsorSheetImport;
        $records = $import->parse($this->sheet());

        $this->assertCount(6, $records);
        $this->assertSame(1, $import->merged); // the cake shop appears in both tabs
        $this->assertNotEmpty(array_filter($import->warnings, fn ($w) => str_contains($w, '-242.0')));

        $this->assertSame(['created' => 6, 'updated' => 0, 'unchanged' => 0], $import->save($records));

        $snacksy = Sponsor::where('name', 'snacksy.jo')->first();
        $this->assertSame('0775406040', $snacksy->phone);
        $this->assertSame(Gender::Female, $snacksy->gender);
        $this->assertSame('لين', $snacksy->responsible_member);
        $this->assertSame(SponsorStatus::NotContacted, $snacksy->status);

        $this->assertSame('0795456121', Sponsor::where('name', 'تدريس جو')->first()->phone);
        $this->assertNull(Sponsor::where('name', 'jordan start')->first()->phone);

        $cakeShop = Sponsor::where('name', 'the cake shop')->sole();
        $this->assertSame(Gender::Male, $cakeShop->gender);
        $this->assertSame('محمد', $cakeShop->responsible_member);
        $this->assertSame('0776108000', $cakeShop->phone);
        $this->assertStringContainsString('marketing@cakeshopco.com', $cakeShop->contact_details);

        $almond = Sponsor::where('name', 'almond')->first();
        $this->assertSame(SponsorStatus::Declined, $almond->status);
        $this->assertSame('غير مهتم في السبونسرات', $almond->dealing_notes);

        $this->assertSame("rae'd hammada", Sponsor::where('name', 'hammadah')->first()->contact_person);
    }

    public function test_running_again_never_overwrites_edits(): void
    {
        $import = new SponsorSheetImport;
        $import->save($import->parse($path = $this->sheet()));

        Sponsor::where('name', 'snacksy.jo')->first()->update([
            'phone' => '0790000000', 'status' => SponsorStatus::Agreed, 'contribution' => 'سناكات للمسابقة',
        ]);

        $again = new SponsorSheetImport;
        $this->assertSame(['created' => 0, 'updated' => 0, 'unchanged' => 6], $again->save($again->parse($path)));

        $snacksy = Sponsor::where('name', 'snacksy.jo')->first();
        $this->assertSame('0790000000', $snacksy->phone);
        $this->assertSame(SponsorStatus::Agreed, $snacksy->status);
        $this->assertSame(6, Sponsor::count());
    }

    public function test_command_dry_run_saves_nothing(): void
    {
        $this->artisan('sponsors:import', ['file' => $this->sheet(), '--dry-run' => true])
            ->expectsOutputToContain('6 sponsors in the file')
            ->assertSuccessful();

        $this->assertSame(0, Sponsor::count());
    }
}
