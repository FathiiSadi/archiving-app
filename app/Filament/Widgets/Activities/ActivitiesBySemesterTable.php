<?php

namespace App\Filament\Widgets\Activities;

use App\Filament\Widgets\DalTableWidget;
use App\Models\Semester;
use App\Support\Kpi\ActivitiesKpis;
use App\Support\Kpi\Kpi;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Each semester on its own line: activities held, attendance, rating and total spend. */
class ActivitiesBySemesterTable extends DalTableWidget
{
    public function table(Table $table): Table
    {
        $year = $this->pageFilters['academic_year'] ?? null;

        return $table
            ->heading('الأنشطة حسب الفصل')
            ->description(filled($year) ? "فصول العام الجامعي {$year}" : 'جميع الفصول المسجلة')
            ->records(fn () => Semester::query()
                ->when(filled($year), fn ($query) => $query->where('academic_year', $year))
                ->ordered()
                ->get()
                ->mapWithKeys(fn (Semester $s) => [$s->id => $this->row($s)])
                ->all())
            ->columns([
                TextColumn::make('label')->label('الفصل')->weight('bold'),
                TextColumn::make('activities')->label('الأنشطة المنفّذة'),
                TextColumn::make('attendance')->label('مجموع الحضور'),
                TextColumn::make('rating')->label('متوسط التقييم'),
                TextColumn::make('expenses')->label('مجموع المصاريف'),
            ])
            ->paginated(false)
            ->emptyStateHeading('لا توجد فصول مسجلة');
    }

    private function row(Semester $semester): array
    {
        $a = (new ActivitiesKpis([$semester->id]))->summary();

        return [
            'label' => $semester->label,
            'activities' => Kpi::ratio(Kpi::number($a['completed']), Kpi::number($a['total'])),
            'attendance' => Kpi::number($a['actual_attendance']).' ('.Kpi::percent($a['attendance_rate']).')',
            'rating' => Kpi::score($a['avg_rating'], 5),
            'expenses' => Kpi::money($a['expenses']),
        ];
    }
}
