<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Official formation roster.
 *
 * A person may be "submitted" to a planned formation (the request already
 * points to the session) but only paid persons are promoted to the official
 * roster. Trainers are stored on the session because they belong to the
 * formation, not to one applicant, and there may be several of them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_planned_sessions', function (Blueprint $table) {
            if (! Schema::hasColumn('training_planned_sessions', 'trainers')) {
                $table->json('trainers')->nullable()->after('notes');
            }
        });

        Schema::table('training_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('training_requests', 'session_confirmed_at')) {
                $table->timestamp('session_confirmed_at')->nullable()->after('planned_session_id');
            }
        });

        Schema::table('training_participants', function (Blueprint $table) {
            if (! Schema::hasColumn('training_participants', 'session_confirmed_at')) {
                $table->timestamp('session_confirmed_at')->nullable()->after('planned_session_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('training_participants', function (Blueprint $table) {
            if (Schema::hasColumn('training_participants', 'session_confirmed_at')) {
                $table->dropColumn('session_confirmed_at');
            }
        });

        Schema::table('training_requests', function (Blueprint $table) {
            if (Schema::hasColumn('training_requests', 'session_confirmed_at')) {
                $table->dropColumn('session_confirmed_at');
            }
        });

        Schema::table('training_planned_sessions', function (Blueprint $table) {
            if (Schema::hasColumn('training_planned_sessions', 'trainers')) {
                $table->dropColumn('trainers');
            }
        });
    }
};
