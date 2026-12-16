<?php

namespace Tests\Feature;

use App\Enums\RecitationType;
use App\Enums\TeacherAttendance;
use App\Enums\UserRole;
use App\Filament\Resources\QuranCircles\Pages\ListQuranCircles;
use App\Filament\Resources\QuranCircles\Pages\ViewQuranCircle;
use App\Filament\Resources\QuranCircles\RelationManagers\SessionsRelationManager;
use App\Filament\Resources\QuranCircles\RelationManagers\StudentsRelationManager;
use App\Filament\Resources\QuranCourses\QuranCourseResource;
use App\Filament\Resources\RecitationSessions\Pages\ManageRecitationSessions;
use App\Models\QuranCircle;
use App\Models\QuranCourse;
use App\Models\QuranTeacher;
use App\Models\RecitationSession;
use App\Models\Semester;
use App\Models\Student;
use App\Models\User;
use App\Support\Quran\CircleProgress;
use Database\Seeders\DemoSeeder;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QuranTeamTest extends TestCase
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

    /** A fresh circle with two students and a target of Al-Baqarah 1–16 (pages 2–3). */
    private function circle(): QuranCircle
    {
        $circle = QuranCircle::create([
            'semester_id' => Semester::current()->id,
            'quran_teacher_id' => QuranTeacher::first()->id,
            'name' => 'حلقة الاختبار',
            'planned_sessions' => 4,
            'target_from_surah' => 2, 'target_from_ayah' => 1, 'target_to_surah' => 2, 'target_to_ayah' => 16,
        ]);

        foreach (['أحمد', 'خالد'] as $name) {
            $circle->enrollments()->create(['student_id' => Student::create(['name' => $name])->id]);
        }

        return $circle;
    }

    public function test_session_records_attendance_by_name_and_recitations_from_the_mushaf(): void
    {
        $this->as(UserRole::QuranLeader);
        $circle = $this->circle();
        [$ahmad, $khaled] = $circle->enrollments()->pluck('student_id')->all();

        Livewire::test(ManageRecitationSessions::class)
            ->callAction(CreateAction::class, [
                'quran_circle_id' => $circle->id,
                'held_on' => '2026-04-01',
                'teacher_attendance' => 'held',
                'mode' => 'online',
                'online_methods' => ['questions', 'other'],
                'online_methods_other' => 'لعبة كلمات',
                'presentStudents' => [$ahmad],
                'recitations' => [
                    ['student_id' => $ahmad, 'type' => 'memorization', 'from_surah' => 2, 'from_ayah' => 1, 'to_surah' => 2, 'to_ayah' => 5],
                    ['student_id' => $ahmad, 'type' => 'revision', 'from_surah' => 1, 'from_ayah' => 1, 'to_surah' => 1, 'to_ayah' => 7],
                ],
                'tafsir_summary' => 'صفات المتقين',
                'preparation_source' => 'تفسير السعدي',
            ])
            ->assertHasNoActionErrors();

        $session = RecitationSession::latest('id')->first();
        $this->assertSame(2, $session->total_students);
        $this->assertSame(1, $session->present_students);
        $this->assertEquals(1.0, (float) $session->new_pages);      // Al-Baqarah 1–5 = page 2
        $this->assertEquals(1.0, (float) $session->revision_pages); // Al-Fatiha = page 1
        $this->assertEquals(2.0, (float) $session->pages_recited);
        $this->assertSame(['questions', 'other'], $session->online_methods);
        $this->assertSame([$ahmad], $session->presentStudents()->pluck('students.id')->all());

        $progress = CircleProgress::for($circle->fresh());
        $rows = $progress->students()->keyBy(fn ($r) => $r['enrollment']->student_id);
        $this->assertEquals(100.0, $rows[$ahmad]['attendance_rate']);
        $this->assertEquals(100.0, $rows[$ahmad]['recitation_commitment']);
        $this->assertEquals(50.0, $rows[$ahmad]['achievement']); // page 2 of pages 2–3
        $this->assertEquals(6.5, $rows[$ahmad]['points']);       // 1 new page × 5 + 1 revised page × 1.5
        $this->assertEquals(6.5, $progress->summary()['points']);
        $this->assertEquals(0.0, $rows[$khaled]['attendance_rate']);
        $this->assertEquals(25.0, $progress->summary()['teacher_commitment']); // 1 of 4 planned
        $this->assertEquals(25.0, $progress->summary()['avg_achievement']);
    }

    public function test_online_other_method_needs_a_description_and_recitation_needs_a_valid_ayah(): void
    {
        $this->as(UserRole::QuranLeader);
        $circle = $this->circle();
        $student = $circle->enrollments()->value('student_id');

        Livewire::test(ManageRecitationSessions::class)
            ->callAction(CreateAction::class, [
                'quran_circle_id' => $circle->id,
                'held_on' => '2026-04-01',
                'teacher_attendance' => 'held',
                'mode' => 'online',
                'online_methods' => ['other'],
                'recitations' => [
                    ['student_id' => $student, 'type' => 'memorization', 'from_surah' => 1, 'from_ayah' => 1, 'to_surah' => 1, 'to_ayah' => 9],
                ],
            ])
            ->assertHasActionErrors(['online_methods_other' => 'required']);

        $this->assertSame(0, $circle->sessions()->count());
    }

    public function test_memorising_the_same_ayahs_twice_counts_once_towards_the_target(): void
    {
        $circle = $this->circle();
        $student = $circle->enrollments()->value('student_id');

        foreach ([1, 2] as $i) {
            $session = $circle->sessions()->create(['held_on' => "2026-04-0{$i}", 'teacher_attendance' => TeacherAttendance::Held]);
            $session->presentStudents()->attach($student);
            $session->recitations()->create(['student_id' => $student, 'type' => RecitationType::Memorization, 'from_surah' => 2, 'from_ayah' => 1, 'to_surah' => 2, 'to_ayah' => 5]);
            $session->recalculate();
        }

        $row = CircleProgress::for($circle->fresh())->students()->firstWhere('enrollment.student_id', $student);
        $this->assertEquals(2.0, $row['memorized_pages']);
        $this->assertEquals(50.0, $row['achievement']);
    }

    public function test_new_students_take_the_circle_target_and_courses_average_their_circles(): void
    {
        $this->as(UserRole::QuranLeader);
        $circle = $this->circle();

        Livewire::test(StudentsRelationManager::class, ['ownerRecord' => $circle, 'pageClass' => ViewQuranCircle::class])
            ->callAction(TestAction::make('create')->table(), ['student_id' => Student::create(['name' => 'سالم'])->id])
            ->assertHasNoActionErrors();

        $enrollment = $circle->enrollments()->latest('id')->first();
        $this->assertSame('البقرة 1–16', $enrollment->targetLabel());
        $this->assertEquals(2.0, (float) $enrollment->target_pages);

        $course = QuranCourse::where('semester_id', Semester::current()->id)->where('kind', 'quran')->firstOrFail();
        $this->assertNotNull(QuranCourseResource::achievement($course->load('circles')));
    }

    public function test_teacher_sees_and_follows_up_only_their_own_circles(): void
    {
        $teacher = $this->as(UserRole::QuranTeacher);
        $current = Semester::current()->id;
        $own = QuranCircle::where('semester_id', $current)->where('quran_teacher_id', $teacher->quranTeacher->id)->firstOrFail();
        $other = QuranCircle::where('semester_id', $current)->where('quran_teacher_id', '!=', $teacher->quranTeacher->id)->firstOrFail();

        $this->get('/panel')->assertRedirect('/panel/quran-circles');
        $this->get('/panel/quran-circles')->assertOk();
        $this->get("/panel/quran-circles/{$own->id}")->assertOk()->assertSee('نسبة التزام المعلم');
        $this->get("/panel/quran-circles/{$other->id}")->assertNotFound();
        $this->get("/panel/quran-circles/{$own->id}/edit")->assertForbidden();
        $this->get('/panel/quran-circles/create')->assertForbidden();

        Livewire::test(ListQuranCircles::class)
            ->assertCanSeeTableRecords([$own])
            ->assertCanNotSeeTableRecords([$other]);

        foreach (['/panel/quran-dashboard', '/panel/quran-teachers', '/panel/circle-evaluations', '/panel/quran-courses', '/panel/students', '/panel/activities', '/panel/users'] as $url) {
            $this->get($url)->assertForbidden();
        }

        // They can log a session for their own circle.
        $student = $own->enrollments()->value('student_id');
        Livewire::test(SessionsRelationManager::class, ['ownerRecord' => $own, 'pageClass' => ViewQuranCircle::class])
            ->callAction(TestAction::make('create')->table(), [
                'held_on' => '2026-04-05',
                'teacher_attendance' => 'held',
                'mode' => 'in_person',
                'presentStudents' => [$student],
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(1, $own->sessions()->latest('id')->first()->present_students);
        $this->assertTrue($teacher->can('update', $own->sessions()->first()));
        $this->assertFalse($teacher->can('update', $other->sessions()->first()));
        $this->assertFalse($teacher->can('update', $own));
    }
}
