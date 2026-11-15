<?php

namespace Tests\Feature;

use App\Enums\Gender;
use App\Enums\UserRole;
use App\Filament\Resources\Activities\Pages\ListActivities;
use App\Filament\Resources\QuranTeachers\Pages\ManageQuranTeachers;
use App\Filament\Resources\RecitationSessions\Pages\ManageRecitationSessions;
use App\Filament\Resources\TajweedEnrollments\Pages\ManageTajweedEnrollments;
use App\Models\Activity;
use App\Models\QuranTeacher;
use App\Models\RecitationSession;
use App\Models\Semester;
use App\Models\TajweedEnrollment;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TableFiltersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->actingAs(User::where('role', UserRole::Admin)->firstOrFail());
    }

    private function total($component): int
    {
        return $component->instance()->getTableRecords()->total();
    }

    public function test_tables_open_on_the_current_semester(): void
    {
        $current = Semester::current();

        $this->assertSame(
            Activity::where('semester_id', $current->id)->count(),
            $this->total(Livewire::test(ListActivities::class)),
        );
    }

    public function test_choosing_another_year_shows_that_years_records_instead_of_nothing(): void
    {
        $year = collect(Semester::yearOptions())->keys()->last();
        $ids = Semester::where('academic_year', $year)->pluck('id');

        $component = Livewire::test(ListActivities::class)
            ->filterTable('period', ['academic_year' => $year, 'term' => null]);

        $this->assertGreaterThan(0, $this->total($component));
        $this->assertSame(Activity::whereIn('semester_id', $ids)->count(), $this->total($component));
    }

    public function test_clearing_the_period_shows_every_semester(): void
    {
        $component = Livewire::test(ListActivities::class)
            ->filterTable('period', ['academic_year' => null, 'term' => null]);

        $this->assertSame(Activity::count(), $this->total($component));
    }

    public function test_gender_filter_on_a_table_with_a_gender_column(): void
    {
        $male = QuranTeacher::where('gender', Gender::Male)->get();

        Livewire::test(ManageQuranTeachers::class)
            ->filterTable('gender', Gender::Male->value)
            ->assertCanSeeTableRecords($male)
            ->assertCanNotSeeTableRecords(QuranTeacher::where('gender', Gender::Female)->get());
    }

    public function test_gender_filter_through_the_student(): void
    {
        $component = Livewire::test(ManageTajweedEnrollments::class)
            ->filterTable('period', ['academic_year' => null, 'term' => null])
            ->filterTable('student_gender', Gender::Female->value);

        $this->assertSame(
            TajweedEnrollment::whereHas('student', fn ($q) => $q->where('gender', Gender::Female))->count(),
            $this->total($component),
        );
    }

    public function test_gender_filter_through_the_circle_teacher(): void
    {
        $component = Livewire::test(ManageRecitationSessions::class)
            ->filterTable('period', ['academic_year' => null, 'term' => null])
            ->filterTable('circle_teacher_gender', Gender::Male->value);

        $this->assertSame(
            RecitationSession::whereHas('circle.teacher', fn ($q) => $q->where('gender', Gender::Male))->count(),
            $this->total($component),
        );
    }
}
