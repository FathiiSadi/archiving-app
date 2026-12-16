<?php

namespace App\Console\Commands;

use App\Support\Import\SponsorSheetImport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportSponsors extends Command
{
    protected $signature = 'sponsors:import
        {file : Path to the sponsors sheet (.xlsx)}
        {--dry-run : Show what would be imported without saving anything}';

    protected $description = 'Import the Activities team sponsor outreach sheet (safe to run again)';

    public function handle(): int
    {
        $file = $this->argument('file');
        if (! is_file($file)) {
            $this->error("File not found: {$file}");

            return self::FAILURE;
        }

        $import = new SponsorSheetImport;
        $records = $import->parse($file);

        $this->table(
            ['الجهة', 'القسم', 'المسؤول', 'الهاتف', 'الحالة'],
            collect($records)->map(fn ($r) => [
                $r['name'], $r['gender']?->getLabel() ?? '—', $r['responsible_member'] ?? '—', $r['phone'] ?? '—', $r['status']->getLabel(),
            ])->values()->all(),
        );

        $this->info(count($records).' sponsors in the file ('.$import->merged.' duplicate rows merged).');

        foreach ($import->warnings as $warning) {
            $this->warn($warning);
        }

        if ($this->option('dry-run')) {
            $this->comment('Dry run: nothing was saved.');

            return self::SUCCESS;
        }

        $counts = DB::transaction(fn () => $import->save($records));
        $this->info("Saved: {$counts['created']} new, {$counts['updated']} updated, {$counts['unchanged']} already up to date.");

        return self::SUCCESS;
    }
}
