<?php

namespace Tests\Feature;

use App\Enums\ArchiveStatus;
use App\Enums\InvitationStatus;
use App\Enums\SpeakerStatus;
use App\Enums\UserRole;
use App\Filament\Resources\Activities\Pages\EditActivity;
use App\Filament\Resources\Activities\Pages\ViewActivity;
use App\Filament\Resources\Sponsors\Pages\ManageSponsors;
use App\Models\Activity;
use App\Models\ActivityGuest;
use App\Models\Semester;
use App\Models\Speaker;
use App\Models\Sponsor;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class ActivitiesTeamTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::where('role', UserRole::ActivitiesLeader)->firstOrFail());
    }

    private function blankActivity(): Activity
    {
        return Activity::create(['semester_id' => Semester::current()->id, 'name' => 'نشاط اختبار']);
    }

    public function test_archive_status_follows_the_four_required_files(): void
    {
        $activity = $this->blankActivity();
        $this->assertSame(ArchiveStatus::NotArchived, $activity->archive_status);
        $this->assertCount(4, $activity->missingRequiredFiles());

        $activity->update(['concept_url' => 'https://drive.google.com/a', 'final_concept_url' => 'https://drive.google.com/b']);
        $this->assertSame(ArchiveStatus::Incomplete, $activity->archive_status);
        $this->assertSame(['permit_url' => 'التصريح', 'plan_url' => 'الخطة'], $activity->missingRequiredFiles());

        $activity->update(['permit_url' => 'https://drive.google.com/c', 'plan_url' => 'https://drive.google.com/d']);
        $this->assertSame(ArchiveStatus::Complete, $activity->archive_status);
    }

    public function test_extra_files_are_saved_from_the_files_tab(): void
    {
        $activity = $this->blankActivity();

        Livewire::test(EditActivity::class, ['record' => $activity->getRouteKey()])
            ->fillForm(['files' => [
                ['title' => 'ملف المسابقة', 'url' => 'https://drive.google.com/file/d/1Quiz'],
                ['title' => 'دوكيومنت الإعلامي', 'url' => 'https://drive.google.com/file/d/1Media'],
            ]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['ملف المسابقة', 'دوكيومنت الإعلامي'], $activity->files()->pluck('title')->all());

        Livewire::test(ViewActivity::class, ['record' => $activity->getRouteKey()])->assertOk();
    }

    public function test_invitation_copies_speaker_details_and_updates_their_status(): void
    {
        $activity = $this->blankActivity();
        $speaker = Speaker::create(['name' => 'الشيخ اختبار', 'phone' => '0790000000', 'status' => SpeakerStatus::CanContact]);

        $guest = ActivityGuest::create(['activity_id' => $activity->id, 'speaker_id' => $speaker->id, 'invitation_status' => InvitationStatus::Apologized]);
        $this->assertSame('الشيخ اختبار', $guest->name);
        $this->assertSame('0790000000', $guest->fresh()->phone);
        $this->assertSame(SpeakerStatus::Apologized, $speaker->fresh()->status);

        $guest->update(['invitation_status' => InvitationStatus::Attended]);
        $this->assertSame(SpeakerStatus::Hosted, $speaker->fresh()->status);

        // A later apology does not erase that we hosted them.
        $guest->update(['invitation_status' => InvitationStatus::Apologized]);
        $this->assertSame(SpeakerStatus::Hosted, $speaker->fresh()->status);
    }

    public function test_sponsor_marked_do_not_deal_again_needs_a_reason(): void
    {
        Livewire::test(ManageSponsors::class)
            ->callAction(TestAction::make('create'), ['name' => 'راعٍ', 'do_not_deal_again' => true])
            ->assertHasActionErrors(['do_not_deal_reason' => 'required']);

        Livewire::test(ManageSponsors::class)
            ->callAction(TestAction::make('create'), ['name' => 'راعٍ', 'phone' => '0791112222', 'do_not_deal_again' => true, 'do_not_deal_reason' => 'لم يلتزم'])
            ->assertHasNoActionErrors();

        $sponsor = Sponsor::where('name', 'راعٍ')->firstOrFail();
        $this->assertNotSame('0791112222', DB::table('sponsors')->where('id', $sponsor->id)->value('phone'));
        $this->assertSame('0791112222', $sponsor->phone);
    }
}
