<?php

namespace App\Filament\Widgets\Quran;

use App\Filament\Widgets\DalTableWidget;
use App\Models\Semester;
use App\Support\Kpi\Kpi;
use App\Support\Kpi\QuranKpis;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Each semester on its own line: circles, sessions held and pages recited. */
class QuranBySemesterTable extends DalTableWidget
{
    public function table(Table $table): Table
    {
        $year = $this->pageFilters['academic_year'] ?? null;

        return $table
            ->heading('الصفحات المسمّعة في كل فصل')
            ->description(filled($year) ? "فصول العام الجامعي {$year}" : 'جميع الفصول المسجلة')
            ->records(fn () => Semester::query()
                ->when(filled($year), fn ($query) => $query->where('academic_year', $year))
                ->ordered()
                ->get()
                ->mapWithKeys(fn (Semester $s) => [$s->id => $this->row($s)])
                ->all())
            ->columns([
                TextColumn::make('label')->label('الفصل')->weight('bold'),
                TextColumn::make('circles')->label('الحلقات'),
                TextColumn::make('pages')->label('الصفحات المسمّعة'),
                TextColumn::make('attendance')->label('حضور الطلاب'),
                TextColumn::make('stability')->label('استقرار اللقاءات'),
            ])
            ->paginated(false)
            ->emptyStateHeading('لا توجد فصول مسجلة');
    }

    private function row(Semester $semester): array
    {
        $q = (new QuranKpis([$semester->id]))->summary();

        return [
            'label' => $semester->label,
            'circles' => Kpi::number($q['circles']),
            'pages' => Kpi::number($q['pages_recited'], 0),
            'attendance' => Kpi::percent($q['attendance_rate'] ?? null),
            'stability' => Kpi::percent($q['stability_index']),
        ];
    }
}
