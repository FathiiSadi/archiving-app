<?php

namespace App\Models\Contracts;

use App\Models\User;

/**
 * A team record a teacher may reach: they see it only when it belongs to their own circle or
 * section, and may change it only when the class is one teachers fill in (sessions, lessons).
 */
interface TeacherAccessible extends TeamOwned
{
    /** Whether teachers may create / edit records of this class (for their own circles). */
    public static function teachersMayWrite(): bool;

    public function isTaughtBy(User $user): bool;
}
