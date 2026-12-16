<?php

namespace App\Models;

use App\Enums\Gender;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A student, shared by the Quran circles and the Tajweed sections. */
class Student extends Model
{
    protected $fillable = ['name', 'gender', 'phone', 'student_number', 'notes'];

    protected $hidden = ['phone'];

    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'phone' => 'encrypted',
        ];
    }

    public function quranCircles(): BelongsToMany
    {
        return $this->belongsToMany(QuranCircle::class, 'quran_circle_students')->withTimestamps();
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(TajweedEnrollment::class);
    }
}
