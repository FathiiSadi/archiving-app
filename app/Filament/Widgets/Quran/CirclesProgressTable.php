<?php

namespace App\Filament\Widgets\Quran;

use App\Filament\Resources\QuranCircles\QuranCircleResource;
use App\Filament\Widgets\DalTableWidget;
use App\Models\QuranCircle;
use App\Support\Kpi\Kpi;
use App\Support\Quran\CircleProgress;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Every circle side by side: teacher commitment, pages, attendance and achievement of the semester target. */
class CirclesProgressTable extends DalTableWidget
{
    public function table(Table $table): Table
    {
        return $table
            ->heading('مقارنة الحلقات')
            ->description('نسبة الإنجاز = متوسط ما أنجزه طلاب الحلقة من المطلوب · '.$this->scopeLabel())
            ->records(fn () => QuranCircle::query()
                ->inSemesters($this->semesterIds())
                ->with(['teacher', 'course', 'semester'])
                ->orderBy('name')
                ->get()
                ->mapWithKeys(function (QuranCircle $circle) {
                    $s = CircleProgress::for($circle)->summary();

                    return [$circle->id => [
                        'id' => $circle->id,
                        'name' => $circle->name,
                        'teacher' => $circle->teacher?->name,
                        'course' => $circle->course?->name ?? '—',
                        'students' => $s['students'],
                        'sessions' => Kpi::ratio($s['held'], $s['planned'] ?: '—'),
                        'commitment' => Kpi::percent($s['teacher_commitment']),
                        'pages' => Kpi::number($s['pages'], 1),
                        'attendance' => Kpi::percent($s['avg_attendance']),
                        'points' => Kpi::number($s['points'], 1),
                        'achievement' => Kpi::percent($s['avg_achievement']),
                        'achievement_raw' => $s['avg_achievement'],
                    ]];
                })->all())
            ->columns([
                TextColumn::make('name')->label('الحلقة')->weight('medium')
                    ->description(fn (array $record) => $record['teacher'])
                    ->url(fn (array $record) => QuranCircleResource::getUrl('view', ['record' => $record['id']])),
                TextColumn::make('course')->label('المساق'),
                TextColumn::make('students')->label('الطلاب')->alignCenter(),
                TextColumn::make('sessions')->label('اللقاءات'),
                TextColumn::make('commitment')->label('التزام المعلم'),
                TextColumn::make('pages')->label('الصفحات المسمّعة'),
                TextColumn::make('attendance')->label('حضور الطلاب'),
                TextColumn::make('points')->label('النقاط'),
                TextColumn::make('achievement')->label('نسبة الإنجاز')->badge()
                    ->color(fn (array $record) => match (true) {
                        $record['achievement_raw'] === null => 'gray',
                        $record['achievement_raw'] >= 70 => 'success',
                        $record['achievement_raw'] >= 40 => 'warning',
                        default => 'danger',
                    }),
            ])
            ->paginated(false)
            ->emptyStateHeading('لا توجد حلقات في هذا النطاق');
    }
}
