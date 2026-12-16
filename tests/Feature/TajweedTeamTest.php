<?php

namespace Tests\Feature;

use App\Enums\Eligibility;
use App\Enums\UserRole;
use App\Filament\Resources\TajweedGraduates\Pages\ListTajweedGraduates;
use App\Filament\Resources\TajweedLessons\Pages\ManageTajweedLessons;
use App\Filament\Resources\TajweedSections\Pages\ViewTajweedSection;
use App\Filament\Resources\TajweedSections\RelationManagers\LessonsRelationManager;
use App\Models\Semester;
use App\Models\Student;
use App\Models\TajweedEnrollment;
use App\Models\TajweedExam;
use App\Models\TajweedLesson;
use App\Models\TajweedLevel;
use App\Models\TajweedSection;
use App\Models\TajweedStaff;
use App\Models\User;
use App\Support\Quran\SectionProgress;
use Database\Seeders\DemoSeeder;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TajweedTeamTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function as(UserRole $role): User
    {
        $user = User::where('role', $role)->firstOrFail();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);

        return $user;
    }

    private function section(): TajweedSection
    {
        $section = TajweedSection::create([
            'semester_id' => Semester::current()->id,
            'tajweed_level_id' => TajweedLevel::first()->id,
            'instructor_id' => TajweedStaff::first()->id,
            'name' => 'شعبة الاختبار',
            'planned_lessons' => 10,
        ]);

        foreach (['منى', 'سارة', 'هدى'] as $name) {
            $section->enrollments()->create(['student_id' => Student::create(['name' => $name])->id]);
        }

        return $section;
    }

    public function test_lesson_records_attendance_theory_and_practical_reading(): void
    {
        $this->as(UserRole::TajweedLeader);
        $section = $this->section();
        $present = $section->enrollments()->limit(2)->pluck('student_id')->all();

        Livewire::test(ManageTajweedLessons::class)
            ->callAction(CreateAction::class, [
                'tajweed_section_id' => $section->id,
                'held_on' => '2026-04-01',
                'type' => 'practical',
                'mode' => 'in_person',
                'topic' => 'أحكام النون الساكنة',
                'presentStudents' => $present,
                'reading_from_surah' => 2, 'reading_from_ayah' => 1, 'reading_to_surah' => 2, 'reading_to_ayah' => 16,
            ])
            ->assertHasNoActionErrors();

        $lesson = TajweedLesson::latest('id')->first();
        $this->assertSame(3, $lesson->enrolled_count);
        $this->assertSame(2, $lesson->present_count);
        $this->assertEquals(2.0, (float) $lesson->reading_pages);
        $this->assertSame('البقرة 1–16', $lesson->readingLabel());

        $summary = SectionProgress::for($section->fresh())->summary();
        $this->assertEquals(10.0, $summary['teacher_commitment']); // 1 of 10 planned
        $this->assertEquals(2.0, $summary['reading_pages']);
        $this->assertSame('البقرة 1–16', $summary['reading']);
        $this->assertEqualsWithDelta(66.7, $summary['avg_attendance'], 0.1);
    }

    public function test_instructor_sees_only_their_own_sections_and_logs_lessons(): void
    {
        $teacher = $this->as(UserRole::TajweedTeacher);
        $current = Semester::current()->id;
        $own = TajweedSection::where('semester_id', $current)->where('instructor_id', $teacher->tajweedStaff->id)->firstOrFail();
        $other = TajweedSection::where('semester_id', $current)->where('instructor_id', '!=', $teacher->tajweedStaff->id)->firstOrFail();

        $this->get('/panel')->assertRedirect('/panel/tajweed-sections');
        $this->get("/panel/tajweed-sections/{$own->id}")->assertOk()->assertSee('نسبة التزام المدرّس');
        $this->get("/panel/tajweed-sections/{$other->id}")->assertNotFound();
        $this->get("/panel/tajweed-sections/{$own->id}/edit")->assertForbidden();

        foreach (['/panel/tajweed-dashboard', '/panel/tajweed-enrollments', '/panel/tajweed-graduates', '/panel/tajweed-exams', '/panel/tajweed-staff', '/panel/quran-circles'] as $url) {
            $this->get($url)->assertForbidden();
        }

        Livewire::test(LessonsRelationManager::class, ['ownerRecord' => $own, 'pageClass' => ViewTajweedSection::class])
            ->callAction(TestAction::make('create')->table(), [
                'held_on' => '2026-04-05',
                'type' => 'theoretical',
                'mode' => 'online',
                'online_methods' => ['kahoot'],
                'presentStudents' => [$own->enrollments()->value('student_id')],
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(1, $own->lessons()->latest('id')->first()->present_count);
        $this->assertFalse($teacher->can('update', $other->lessons()->first()));
    }

    public function test_exam_pass_rate_and_graduates_come_from_eligibility(): void
    {
        $this->as(UserRole::TajweedLeader);
        $section = $this->section();
        [$a, $b, $c] = $section->enrollments()->get()->all();
        $a->update(['practical_score' => 80, 'recitation_score' => 70]); // 76 → passes
        $b->update(['practical_score' => 70, 'recitation_score' => 60]); // 66 → fails
        $this->assertSame(Eligibility::Eligible, $a->fresh()->eligibility);
        $this->assertEquals(76.0, (float) $a->fresh()->final_exam_score);
        $this->assertSame(Eligibility::NotEligible, $b->fresh()->eligibility);
        $this->assertSame(Eligibility::Pending, $c->fresh()->eligibility);

        $exam = TajweedExam::create(['semester_id' => $section->semester_id, 'tajweed_level_id' => $section->tajweed_level_id, 'name' => 'امتحان']);
        $results = $exam->results();
        $this->assertGreaterThanOrEqual(1, $results['passed']);
        $this->assertNotNull($results['rate']);

        Livewire::test(ListTajweedGraduates::class)
            ->set('tableFilters.period', ['academic_year' => null, 'term' => null])
            ->assertCanSeeTableRecords([$a])
            ->assertCanNotSeeTableRecords([$b, $c]);

        $this->assertTrue(TajweedEnrollment::whereKey($a->id)->exists());
    }
}
