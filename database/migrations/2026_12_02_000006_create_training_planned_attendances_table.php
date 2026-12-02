<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daily attendance of the official roster of a planned formation.
 *
 * The roster can mix individual requests (one person) and company participants
 * (several people in one request), hence the stable `roster_key`:
 *   request:12  → the person of individual request 12
 *   person:34   → participant 34 of a company deposit
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('training_planned_attendances')) {
            return;
        }

        Schema::create('training_planned_attendances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('training_planned_session_id');
            $table->string('roster_key', 40);
            $table->unsignedBigInteger('training_request_id')->nullable();
            $table->unsignedBigInteger('training_participant_id')->nullable();
            $table->string('person_name', 180);
            $table->string('cin', 20)->nullable();
            $table->date('attendance_date');
            // present | absent | excused
            $table->string('status', 20)->default('present');
            $table->text('note')->nullable();
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->timestamps();

            $table->foreign('training_planned_session_id', 'tpa_session_foreign')
                ->references('id')->on('training_planned_sessions')->cascadeOnDelete();
            $table->foreign('training_request_id', 'tpa_request_foreign')
                ->references('id')->on('training_requests')->nullOnDelete();
            $table->foreign('training_participant_id', 'tpa_participant_foreign')
                ->references('id')->on('training_participants')->nullOnDelete();
            $table->foreign('recorded_by', 'tpa_recorder_foreign')
                ->references('id')->on('users')->nullOnDelete();

            $table->unique(
                ['training_planned_session_id', 'attendance_date', 'roster_key'],
                'tpa_unique'
            );
            $table->index(['training_planned_session_id', 'attendance_date'], 'tpa_session_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_planned_attendances');
    }
};
