<?php

namespace App\Filament\Resources\TajweedSections\RelationManagers;

use App\Filament\Resources\TajweedEnrollments\TajweedEnrollmentResource;
use App\Models\TajweedEnrollment;
use App\Support\Kpi\Kpi;
use App\Support\Quran\SectionProgress;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class EnrollmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'enrollments';

    protected static ?string $title = 'الطلاب والنتائج';

    protected static ?string $modelLabel = 'طالب';

    protected static ?string $pluralModelLabel = 'الطلاب';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components(TajweedEnrollmentResource::formComponents(withSection: false));
    }

    /** Students are registered from the section page itself (permissions still apply). */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('student'))
            ->columns([
                ...TajweedEnrollmentResource::tableColumns(withSection: false),
                TextColumn::make('attendance')->label('نسبة الحضور')
                    ->state(function (TajweedEnrollment $record) {
                        $row = SectionProgress::for($this->getOwnerRecord())->students()->first(fn ($r) => $r['enrollment']->is($record));

                        return Kpi::percent($row['attendance_rate'] ?? null);
                    }),
            ])
            ->headerActions([CreateAction::make()->label('تسجيل طالب')->modalWidth('3xl')])
            ->recordActions([EditAction::make()->modalWidth('3xl'), DeleteAction::make()])
            ->toolbarActions([BulkActionGroup::make([TajweedEnrollmentResource::eligibilityBulkAction()])])
            ->emptyStateHeading('لا يوجد طلاب في هذه الشعبة');
    }
}
