<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Activities team change requests:
 *  - each activity gets a files section (4 required files, in order, plus extra files)
 *    and an evaluation section (forms, attendance, result, agenda, duration, problems);
 *  - a standing directory of sheikhs/speakers with whether we hosted them, they apologised, or can be contacted;
 *  - a sponsors directory.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('speakers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('gender', 8)->nullable();
            $table->text('phone')->nullable(); // encrypted at rest
            $table->string('affiliation')->nullable();
            $table->string('status', 16)->default('can_contact')->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('sponsors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('contact_person')->nullable();
            $table->text('phone')->nullable(); // encrypted at rest
            $table->text('contribution')->nullable();   // what they gave
            $table->text('expectations')->nullable();   // what they want in return
            $table->text('dealing_notes')->nullable();
            $table->boolean('do_not_deal_again')->default(false)->index();
            $table->text('do_not_deal_reason')->nullable();
            $table->timestamps();
        });

        Schema::table('activity_guests', function (Blueprint $table) {
            $table->foreignId('speaker_id')->nullable()->after('activity_id')->constrained()->nullOnDelete();
        });

        Schema::table('activities', function (Blueprint $table) {
            // Required files, in this order.
            $table->string('concept_url', 2048)->nullable();
            $table->string('final_concept_url', 2048)->nullable();
            $table->string('permit_url', 2048)->nullable();
            $table->string('plan_url', 2048)->nullable();
            // Evaluation.
            $table->string('registration_form_url', 2048)->nullable();
            $table->string('evaluation_form_url', 2048)->nullable();
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->text('agenda')->nullable();
            $table->text('problems')->nullable();
        });

        Schema::create('activity_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('url', 2048);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_files');
        Schema::table('activities', function (Blueprint $table) {
            $table->dropColumn([
                'concept_url', 'final_concept_url', 'permit_url', 'plan_url',
                'registration_form_url', 'evaluation_form_url', 'duration_minutes', 'agenda', 'problems',
            ]);
        });
        Schema::table('activity_guests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('speaker_id');
        });
        Schema::dropIfExists('sponsors');
        Schema::dropIfExists('speakers');
    }
};
