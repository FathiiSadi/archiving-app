<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use Tests\TestCase;

class GoogleLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
    }

    private function fakeGoogle(string $email, string $id = 'g-1', bool $verified = true): void
    {
        $google = (new GoogleUser)->setRaw(['email_verified' => $verified])->map(['id' => $id, 'email' => $email, 'name' => 'x']);
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->andReturn($google);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    public function test_existing_active_account_signs_in_and_is_linked(): void
    {
        $user = User::factory()->create(['email' => 'Leader@Example.com', 'role' => UserRole::QuranLeader, 'password' => null]);
        $this->fakeGoogle('leader@example.com');

        $this->get('/auth/google/callback')->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame('g-1', $user->fresh()->google_id);
    }

    public function test_unknown_email_cannot_register_through_google(): void
    {
        $this->fakeGoogle('stranger@example.com');

        $this->get('/auth/google/callback')->assertRedirect('/panel/login');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'stranger@example.com']);
    }

    public function test_inactive_or_unverified_accounts_are_refused(): void
    {
        User::factory()->create(['email' => 'off@example.com', 'role' => UserRole::QuranLeader, 'is_active' => false]);
        $this->fakeGoogle('off@example.com');
        $this->get('/auth/google/callback');
        $this->assertGuest();

        User::factory()->create(['email' => 'on@example.com', 'role' => UserRole::QuranLeader]);
        $this->fakeGoogle('on@example.com', 'g-2', verified: false);
        $this->get('/auth/google/callback');
        $this->assertGuest();
    }

    public function test_login_page_offers_google_only_when_configured(): void
    {
        $this->get('/panel/login')->assertOk()->assertSee('تسجيل الدخول عبر Google');

        config(['services.google.client_id' => null]);
        $this->get('/panel/login')->assertOk()->assertDontSee('تسجيل الدخول عبر Google');
        $this->get('/auth/google/redirect')->assertNotFound();
    }
}
