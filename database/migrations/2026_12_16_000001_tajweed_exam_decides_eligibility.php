<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The Tajweed team's passing rule: an exam worth 60% practical + 40% theory, passed at 70%.
 * practical_score / recitation_score now hold the two exam parts and final_exam_score their
 * weighted total; eligibility follows from it. Existing rows are recalculated here.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('tajweed_enrollments')
            ->whereNotNull('practical_score')
            ->whereNotNull('recitation_score')
            ->update([
                'final_exam_score' => DB::raw('round(practical_score * 0.6 + recitation_score * 0.4, 2)'),
                'eligibility' => DB::raw("case when practical_score * 0.6 + recitation_score * 0.4 >= 70 then 'eligible' else 'not_eligible' end"),
            ]);

        DB::table('tajweed_enrollments')
            ->where(fn ($q) => $q->whereNull('practical_score')->orWhereNull('recitation_score'))
            ->update(['final_exam_score' => null, 'eligibility' => 'pending']);
    }

    public function down(): void
    {
        // Results were derived from the two exam parts, which are kept; nothing to restore.
    }
};
