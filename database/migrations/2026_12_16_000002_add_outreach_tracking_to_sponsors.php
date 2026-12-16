<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Activities team tracks sponsor outreach in a sheet (فريق الرعايات): who on the team
 * contacts each company, for which section, how and when, the company's answer and the next step.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sponsors', function (Blueprint $table) {
            $table->string('gender', 8)->nullable()->index();          // the team section (male / female)
            $table->string('responsible_member')->nullable();          // team member in charge of contacting them
            $table->text('contact_details')->nullable();               // encrypted: extra numbers, emails, notes
            $table->string('contact_method')->nullable();
            $table->date('contacted_on')->nullable();
            $table->date('follow_up_on')->nullable();
            $table->string('status', 16)->default('not_contacted')->index();
            $table->text('response')->nullable();
            $table->text('next_step')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sponsors', function (Blueprint $table) {
            $table->dropColumn([
                'gender', 'responsible_member', 'contact_details', 'contact_method',
                'contacted_on', 'follow_up_on', 'status', 'response', 'next_step',
            ]);
        });
    }
};
