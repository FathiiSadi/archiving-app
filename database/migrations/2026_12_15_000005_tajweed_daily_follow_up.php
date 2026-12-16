<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tajweed team daily follow-up:
 *  - each lesson records who attended, the theory taught, where the practical reading went
 *    (from surah:ayah to surah:ayah) and, when online, the methods used;
 *  - each level keeps its plan and approved source;
 *  - end-of-course exams with their form and difficulty (the pass rate comes from the enrollments).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tajweed_lessons', function (Blueprint $table) {
            $table->string('mode', 16)->default('in_person');
            $table->json('online_methods')->nullable();
            $table->string('online_methods_other')->nullable();
            $table->unsignedTinyInteger('reading_from_surah')->nullable();
            $table->unsignedSmallInteger('reading_from_ayah')->nullable();
            $table->unsignedTinyInteger('reading_to_surah')->nullable();
            $table->unsignedSmallInteger('reading_to_ayah')->nullable();
            $table->decimal('reading_pages', 6, 2)->default(0); // computed
        });

        Schema::create('tajweed_lesson_attendance', function (Blueprint $table) {
            $table->foreignId('tajweed_lesson_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->primary(['tajweed_lesson_id', 'student_id']);
        });

        Schema::table('tajweed_levels', function (Blueprint $table) {
            $table->text('plan')->nullable();
            $table->string('plan_url', 2048)->nullable();
            $table->string('source')->nullable(); // المصدر المعتمد
        });

        Schema::create('tajweed_exams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('semester_id')->constrained()->restrictOnDelete();
            $table->foreignId('tajweed_level_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->date('held_on')->nullable();
            $table->string('exam_form_url', 2048)->nullable();
            $table->unsignedTinyInteger('difficulty')->nullable(); // 1 easy … 5 very hard
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tajweed_exams');
        Schema::table('tajweed_levels', function (Blueprint $table) {
            $table->dropColumn(['plan', 'plan_url', 'source']);
        });
        Schema::dropIfExists('tajweed_lesson_attendance');
        Schema::table('tajweed_lessons', function (Blueprint $table) {
            $table->dropColumn([
                'mode', 'online_methods', 'online_methods_other',
                'reading_from_surah', 'reading_from_ayah', 'reading_to_surah', 'reading_to_ayah', 'reading_pages',
            ]);
        });
    }
};
