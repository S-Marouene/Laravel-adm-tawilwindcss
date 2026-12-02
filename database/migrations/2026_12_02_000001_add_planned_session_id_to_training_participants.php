<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Person-level planning.
 *
 * A company deposit used to be attachable only as a whole through
 * training_requests.planned_session_id. The waiting list now lets the manager
 * pick individual people, so each participant may be attached to its own
 * planned session. The request stays on the waiting list until every
 * participant has a session.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_participants', function (Blueprint $table) {
            if (! Schema::hasColumn('training_participants', 'planned_session_id')) {
                $table->foreignId('planned_session_id')
                    ->nullable()
                    ->after('training_request_id')
                    ->constrained('training_planned_sessions')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('training_participants', function (Blueprint $table) {
            if (Schema::hasColumn('training_participants', 'planned_session_id')) {
                $table->dropConstrainedForeignId('planned_session_id');
            }
        });
    }
};
