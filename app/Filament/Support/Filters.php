<?php

namespace App\Filament\Support;

use App\Enums\ArchiveStatus;
use App\Enums\Gender;
use App\Enums\Term;
use App\Models\Semester;
use App\Support\SemesterScope;
use Filament\Forms\Components\Select;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Shared table filters for every archive table. */
final class Filters
{
    /**
     * Academic year + term in one filter (BR-15), defaulting to the current semester — the same
     * pair the dashboards use. Keeping both in one place means picking another year never
     * silently combines with a hidden "current semester" and empties the table.
     *
     * @param  string|null  $through  relation leading to a model with semester_id (e.g. "circle"), null for direct
     */
    public static function period(?string $through = null): Filter
    {
        $defaults = SemesterScope::defaults();

        return Filter::make('period')
            ->schema([
                Select::make('academic_year')
                    ->label('العام الجامعي')
                    ->options(fn () => Semester::yearOptions())
                    ->placeholder('كل الأعوام')
                    ->default($defaults['academic_year']),
                Select::make('term')
                    ->label('الفصل')
                    ->options(Term::class)
                    ->placeholder('كل الفصول')
                    ->default($defaults['term']),
            ])
            ->columns(2)
            ->columnSpan(2)
            ->query(function (Builder $query, array $data) use ($through): Builder {
                $ids = SemesterScope::ids($data);

                if ($ids === null) {
                    return $query;
                }

                return $through
                    ? $query->whereHas($through, fn (Builder $query) => $query->whereIn($query->qualifyColumn('semester_id'), $ids))
                    : $query->whereIn($query->qualifyColumn('semester_id'), $ids);
            })
            ->indicateUsing(function (array $data): array {
                $indicators = [];

                if (filled($data['academic_year'] ?? null)) {
                    $indicators[] = Indicator::make('العام الجامعي: '.$data['academic_year'])->removeField('academic_year');
                }

                if (filled($data['term'] ?? null)) {
                    $indicators[] = Indicator::make(Term::from($data['term'])->getLabel())->removeField('term');
                }

                return $indicators;
            });
    }

    /**
     * @param  string|null  $through  relation leading to a model with a gender column (e.g. "student"), null for direct
     */
    public static function gender(?string $through = null, string $label = 'الجنس'): SelectFilter
    {
        return SelectFilter::make($through ? str_replace('.', '_', $through).'_gender' : 'gender')
            ->label($label)
            ->options(Gender::class)
            ->query(function (Builder $query, array $data) use ($through): Builder {
                if (blank($data['value'] ?? null)) {
                    return $query;
                }

                return $through
                    ? $query->whereHas($through, fn (Builder $query) => $query->where($query->qualifyColumn('gender'), $data['value']))
                    : $query->where($query->qualifyColumn('gender'), $data['value']);
            });
    }

    /**
     * A filter on a record that is created again every semester (circles, sections), so the
     * dropdown shows which semester each one belongs to instead of repeating the same name.
     */
    public static function perSemesterRecord(string $name, string $relationship, string $label): SelectFilter
    {
        return SelectFilter::make($name)
            ->label($label)
            ->relationship(
                $relationship,
                'name',
                fn (Builder $query) => $query->with('semester')->orderByDesc('semester_id')->orderBy('name'),
            )
            ->getOptionLabelFromRecordUsing(fn (Model $record) => "{$record->name} ({$record->semester?->label})")
            ->searchable()
            ->preload();
    }

    public static function archiveStatus(): SelectFilter
    {
        return SelectFilter::make('archive_status')
            ->label('حالة الأرشفة')
            ->options(ArchiveStatus::class);
    }
}
