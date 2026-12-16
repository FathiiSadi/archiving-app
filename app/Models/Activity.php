<?php

namespace App\Models;

use App\Enums\ActivityStatus;
use App\Enums\ArchiveStatus;
use App\Enums\Team;
use App\Models\Concerns\InSemester;
use App\Models\Concerns\TracksAuthor;
use App\Models\Contracts\TeamOwned;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Activity extends Model implements TeamOwned
{
    use InSemester, TracksAuthor;

    protected $fillable = [
        'semester_id', 'approved_activity_id', 'activity_type_id', 'name', 'held_on', 'location', 'status',
        'expected_attendance', 'actual_attendance', 'rating', 'archive_status', 'drive_folder_url', 'notes',
        'concept_url', 'final_concept_url', 'permit_url', 'plan_url',
        'registration_form_url', 'evaluation_form_url', 'duration_minutes', 'agenda', 'problems',
    ];

    /** The four required files, in the order they are produced. */
    public const REQUIRED_FILES = [
        'concept_url' => 'ملف التصوّر',
        'final_concept_url' => 'التصوّر النهائي',
        'permit_url' => 'التصريح',
        'plan_url' => 'الخطة',
    ];

    protected static function booted(): void
    {
        // The archive status follows the required files: none, some, or all four.
        static::saving(function (Activity $activity): void {
            $activity->archive_status = $activity->archiveStatusFromFiles();
        });
    }

    protected function casts(): array
    {
        return [
            'held_on' => 'date',
            'status' => ActivityStatus::class,
            'archive_status' => ArchiveStatus::class,
            'expected_attendance' => 'integer',
            'actual_attendance' => 'integer',
            'rating' => 'integer',
            'duration_minutes' => 'integer',
        ];
    }

    public static function owningTeam(): Team
    {
        return Team::Activities;
    }

    public function approvedActivity(): BelongsTo
    {
        return $this->belongsTo(ApprovedActivity::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(ActivityType::class, 'activity_type_id');
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(ActivityPurchase::class);
    }

    public function guests(): HasMany
    {
        return $this->hasMany(ActivityGuest::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(ActivityFile::class)->orderBy('sort');
    }

    /** @return array<string, string> label => missing required file */
    public function missingRequiredFiles(): array
    {
        return collect(self::REQUIRED_FILES)
            ->reject(fn (string $label, string $field) => filled($this->{$field}))
            ->all();
    }

    public function archiveStatusFromFiles(): ArchiveStatus
    {
        $missing = count($this->missingRequiredFiles());

        return match (true) {
            $missing === 0 => ArchiveStatus::Complete,
            $missing === count(self::REQUIRED_FILES) => ArchiveStatus::NotArchived,
            default => ArchiveStatus::Incomplete,
        };
    }

    public function attendanceRate(): ?float
    {
        if (! $this->expected_attendance || $this->actual_attendance === null) {
            return null;
        }

        return round($this->actual_attendance / $this->expected_attendance * 100, 1);
    }
}
