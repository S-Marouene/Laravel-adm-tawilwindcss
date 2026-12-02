<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per trainer recorded on a planned formation.
 *
 * Each trainer receives a temporary "formateur" account so he can log in and
 * fill the attendance sheet of this formation only. The plain temporary
 * password is kept encrypted on the row so the administration can show the
 * login details again later (they are temporary credentials, not a real
 * account).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('training_session_trainers')) {
            return;
        }

        Schema::create('training_session_trainers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('training_planned_session_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('name', 120);
            $table->string('phone', 40);
            $table->text('temp_password')->nullable();
            $table->timestamps();

            $table->foreign('training_planned_session_id', 'tst_session_foreign')
                ->references('id')->on('training_planned_sessions')->cascadeOnDelete();
            $table->foreign('user_id', 'tst_user_foreign')
                ->references('id')->on('users')->nullOnDelete();

            $table->index(['training_planned_session_id'], 'tst_session_idx');
            $table->index(['user_id'], 'tst_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_session_trainers');
    }
};
