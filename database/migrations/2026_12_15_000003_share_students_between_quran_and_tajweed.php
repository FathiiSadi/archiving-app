<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One student list shared by the Quran circles and the Tajweed sections. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('tajweed_students', 'students');

        Schema::table('tajweed_enrollments', function (Blueprint $table) {
            $table->renameColumn('tajweed_student_id', 'student_id');
        });
    }

    public function down(): void
    {
        Schema::table('tajweed_enrollments', function (Blueprint $table) {
            $table->renameColumn('student_id', 'tajweed_student_id');
        });

        Schema::rename('students', 'tajweed_students');
    }
};
