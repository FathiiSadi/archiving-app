<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quran team daily follow-up:
 *  - teachers get their own sign-in (users.role = quran_teacher / tajweed_teacher, linked here);
 *  - courses (المساقات): a plan several circles follow; hadith and other non-Quran courses too;
 *  - each circle has a student roster with a per-student semester target (an ayah range);
 *  - each session records who attended, each student's recitation (memorisation or revision,
 *    from–to), the tafsir points and preparation source, and the methods used when online;
 *  - semester competitions with their plan and preparations.
 *
 * Ayahs are stored as global ids (1 … 6236), see App\Support\Quran\Mushaf.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A semester target as an ayah range: from surah:ayah to surah:ayah.
        Blueprint::macro('ayahTarget', function () {
            /** @var Blueprint $this */
            $this->unsignedTinyInteger('target_from_surah')->nullable();
            $this->unsignedSmallInteger('target_from_ayah')->nullable();
            $this->unsignedTinyInteger('target_to_surah')->nullable();
            $this->unsignedSmallInteger('target_to_ayah')->nullable();
        });

        foreach (['quran_teachers', 'tajweed_staff'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            });
        }

        Schema::create('quran_courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('semester_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('kind', 16)->default('quran'); // App\Enums\CourseKind
            $table->text('plan')->nullable();
            $table->string('plan_url', 2048)->nullable();
            $table->ayahTarget(); // default target for its circles
            $table->unsignedTinyInteger('achievement_rate')->nullable(); // entered by hand for non-Quran courses
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('quran_circles', function (Blueprint $table) {
            $table->foreignId('quran_course_id')->nullable()->after('quran_teacher_id')->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('planned_sessions')->default(0)->after('capacity');
            $table->ayahTarget(); // default target for new students
        });

        Schema::create('quran_circle_students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quran_circle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->ayahTarget();
            $table->decimal('target_pages', 6, 2)->nullable(); // computed
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['quran_circle_id', 'student_id']);
        });

        Schema::table('recitation_sessions', function (Blueprint $table) {
            $table->text('tafsir_summary')->nullable();
            $table->string('preparation_source')->nullable();
            $table->json('online_methods')->nullable();
            $table->string('online_methods_other')->nullable();
        });

        Schema::create('recitation_session_attendance', function (Blueprint $table) {
            $table->foreignId('recitation_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->primary(['recitation_session_id', 'student_id']);
        });

        Schema::create('recitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recitation_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16)->default('memorization'); // App\Enums\RecitationType
            $table->unsignedTinyInteger('from_surah');
            $table->unsignedSmallInteger('from_ayah');
            $table->unsignedTinyInteger('to_surah');
            $table->unsignedSmallInteger('to_ayah');
            $table->unsignedSmallInteger('from_id'); // computed
            $table->unsignedSmallInteger('to_id');   // computed
            $table->decimal('pages', 6, 2)->default(0); // computed
            $table->timestamps();
            $table->index(['student_id', 'type']);
        });

        Schema::create('quran_competitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('semester_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('scope')->nullable(); // the surah or hadith set
            $table->date('held_on')->nullable();
            $table->text('plan')->nullable();
            $table->string('plan_url', 2048)->nullable();
            $table->text('preparations')->nullable();
            $table->unsignedSmallInteger('participants')->nullable();
            $table->string('drive_folder_url', 2048)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quran_competitions');
        Schema::dropIfExists('recitations');
        Schema::dropIfExists('recitation_session_attendance');
        Schema::table('recitation_sessions', function (Blueprint $table) {
            $table->dropColumn(['tafsir_summary', 'preparation_source', 'online_methods', 'online_methods_other']);
        });
        Schema::dropIfExists('quran_circle_students');
        Schema::table('quran_circles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('quran_course_id');
            $table->dropColumn(['planned_sessions', 'target_from_surah', 'target_from_ayah', 'target_to_surah', 'target_to_ayah']);
        });
        Schema::dropIfExists('quran_courses');
        foreach (['quran_teachers', 'tajweed_staff'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropConstrainedForeignId('user_id');
            });
        }
    }
};
