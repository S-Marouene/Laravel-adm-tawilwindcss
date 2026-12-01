<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_planned_sessions', function (Blueprint $table) {
            if (! Schema::hasColumn('training_planned_sessions', 'place_delegation_id')) {
                $table->unsignedBigInteger('place_delegation_id')->nullable()->after('governorate_id');
                $table->foreign('place_delegation_id')->references('id')->on('delegations')->nullOnDelete();
            }
        });

        if (! Schema::hasTable('training_planned_session_targets')) {
            Schema::create('training_planned_session_targets', function (Blueprint $table) {
                $table->id();
                // Explicit name: the auto-generated one exceeds MySQL's 64-char limit.
                $table->unsignedBigInteger('training_planned_session_id');
                $table->foreign('training_planned_session_id', 'tps_targets_session_foreign')
                    ->references('id')->on('training_planned_sessions')->cascadeOnDelete();
                $table->unsignedTinyInteger('governorate_id');
                $table->unsignedBigInteger('delegation_id')->nullable();
                $table->timestamps();

                $table->foreign('governorate_id')->references('id')->on('governorates')->cascadeOnDelete();
                $table->foreign('delegation_id')->references('id')->on('delegations')->cascadeOnDelete();
                $table->unique(['training_planned_session_id', 'governorate_id', 'delegation_id'], 'tps_targets_unique');
                $table->index(['governorate_id', 'delegation_id'], 'tps_targets_territory_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('training_planned_session_targets');
        Schema::table('training_planned_sessions', function (Blueprint $table) {
            if (Schema::hasColumn('training_planned_sessions', 'place_delegation_id')) {
                $table->dropForeign(['place_delegation_id']);
                $table->dropColumn('place_delegation_id');
            }
        });
    }
};
