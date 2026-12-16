<?php

namespace App\Models;

use App\Enums\Team;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'role', 'is_active'];

    protected $hidden = ['password', 'remember_token', 'google_id'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active;
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isManagement(): bool
    {
        return $this->role === UserRole::Management;
    }

    public function isTeacher(): bool
    {
        return (bool) $this->role?->isTeacher();
    }

    public function team(): ?Team
    {
        return $this->role?->team();
    }

    /** The team this user leads (teachers belong to a team but do not lead it). */
    public function ledTeam(): ?Team
    {
        return $this->role?->isLeader() ? $this->team() : null;
    }

    /** The Quran teacher record linked to this sign-in (for quran_teacher accounts). */
    public function quranTeacher(): HasOne
    {
        return $this->hasOne(QuranTeacher::class);
    }

    /** The Tajweed instructor record linked to this sign-in (for tajweed_teacher accounts). */
    public function tajweedStaff(): HasOne
    {
        return $this->hasOne(TajweedStaff::class);
    }

    /**
     * Read access to a team's whole archive and dashboard. Teachers do not have it: they only
     * reach their own circles / sections (see App\Models\Contracts\TeacherAccessible).
     */
    public function canViewTeam(Team $team): bool
    {
        return $this->isAdmin() || $this->isManagement() || $this->ledTeam() === $team;
    }

    /** Data entry belongs to the team's own leader; admins may edit everything. */
    public function canManageTeam(Team $team): bool
    {
        return $this->isAdmin() || $this->ledTeam() === $team;
    }

    /** Phone numbers are shown in full only to the owning team's leader and admins (BR-16). */
    public function canSeeContactsOf(Team $team): bool
    {
        return $this->isAdmin() || $this->ledTeam() === $team;
    }

    public function canManageSettings(): bool
    {
        return $this->isAdmin() || $this->isManagement();
    }
}
