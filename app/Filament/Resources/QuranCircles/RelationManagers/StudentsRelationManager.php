<?php

namespace App\Filament\Resources\QuranCircles\RelationManagers;

use App\Filament\Resources\Students\StudentResource;
use App\Filament\Support\Fields;
use App\Models\QuranCircle;
use App\Models\QuranCircleStudent;
use App\Support\Kpi\Kpi;
use App\Support\Quran\CircleProgress;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;

/** The circle's students, each with their semester target and progress. */
class StudentsRelationManager extends RelationManager
{
    protected static string $relationship = 'enrollments';

    protected static ?string $title = 'الطلاب';

    protected static ?string $modelLabel = 'طالب';

    protected static ?string $pluralModelLabel = 'الطلاب';

    private ?CircleProgress $progress = null;

    private function row(QuranCircleStudent $enrollment): ?array
    {
        /** @var QuranCircle $circle */
        $circle = $this->getOwnerRecord();
        $this->progress ??= CircleProgress::for($circle);

        return $this->progress->students()->first(fn (array $r) => $r['enrollment']->is($enrollment));
    }

    /** Rosters and sessions are filled in from the circle page itself (permissions still apply). */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Select::make('student_id')
                ->label('الطالب')
                ->relationship('student', 'name')
                ->searchable(['name', 'student_number'])
                ->preload()
                ->required()
                ->createOptionForm(StudentResource::formComponents())
                ->createOptionModalHeading('إضافة طالب جديد')
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('quran_circle_id', $this->getOwnerRecord()->getKey()))
                ->validationMessages(['unique' => 'هذا الطالب مسجّل في الحلقة مسبقاً.']),
            Fields::ayahRange(QuranCircleStudent::TARGET_FIELDS, label: 'المطلوب خلال الفصل (فارغ = هدف الحلقة أو المساق)'),
            Textarea::make('notes')->label('ملاحظات')->rows(2),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('student'))
            ->columns([
                TextColumn::make('student.name')->label('الطالب')->weight('medium')->searchable()
                    ->description(fn (QuranCircleStudent $r) => $r->targetLabel() ? 'المطلوب: '.$r->targetLabel() : 'لم يُحدد المطلوب'),
                TextColumn::make('attendance')->label('الحضور')
                    ->state(fn (QuranCircleStudent $r) => Kpi::percent($this->row($r)['attendance_rate'] ?? null))
                    ->description(fn (QuranCircleStudent $r) => ($this->row($r)['present'] ?? 0).' لقاء'),
                TextColumn::make('recitation_commitment')->label('الالتزام بالتسميع')
                    ->state(fn (QuranCircleStudent $r) => Kpi::percent($this->row($r)['recitation_commitment'] ?? null))
                    ->description(fn (QuranCircleStudent $r) => ($this->row($r)['recited_sessions'] ?? 0).' لقاء سمّع فيه'),
                TextColumn::make('memorized_pages')->label('حفظ (صفحة)')
                    ->state(fn (QuranCircleStudent $r) => Kpi::number($this->row($r)['memorized_pages'] ?? 0, 1)),
                TextColumn::make('revision_pages')->label('مراجعة (صفحة)')
                    ->state(fn (QuranCircleStudent $r) => Kpi::number($this->row($r)['revision_pages'] ?? 0, 1)),
                TextColumn::make('points')->label('النقاط')->weight('bold')
                    ->state(fn (QuranCircleStudent $r) => Kpi::number($this->row($r)['points'] ?? 0, 1))
                    ->tooltip('5 نقاط لكل صفحة حفظ جديد، و1.5 نقطة لكل صفحة مراجعة'),
                TextColumn::make('achievement')->label('نسبة الإنجاز')->badge()
                    ->state(fn (QuranCircleStudent $r) => Kpi::percent($this->row($r)['achievement'] ?? null))
                    ->color(fn (QuranCircleStudent $r) => match (true) {
                        ($this->row($r)['achievement'] ?? null) === null => 'gray',
                        $this->row($r)['achievement'] >= 70 => 'success',
                        $this->row($r)['achievement'] >= 40 => 'warning',
                        default => 'danger',
                    })
                    ->description(fn (QuranCircleStudent $r) => $r->target_pages ? 'من '.Kpi::number((float) $r->target_pages, 1).' صفحة' : null),
            ])
            ->headerActions([CreateAction::make()->modalWidth('3xl')])
            ->recordActions([EditAction::make()->modalWidth('3xl'), DeleteAction::make()])
            ->paginated(false)
            ->emptyStateHeading('لا يوجد طلاب في هذه الحلقة')
            ->emptyStateDescription('أضف الطلاب ليتمكن المعلم من تسجيل الحضور والتسميع.');
    }
}
