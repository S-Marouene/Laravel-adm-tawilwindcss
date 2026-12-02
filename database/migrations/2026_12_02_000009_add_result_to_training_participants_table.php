<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Individual result for a participant of a company deposit.
 *
 * Individual requests keep their result on training_requests (the existing
 * result/certificate pipeline). A company has several persons in one request,
 * so each participant needs its own result.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('training_participants', 'result')) {
            return;
        }

        Schema::table('training_participants', function (Blueprint $table) {
            $table->string('result', 20)->nullable(); // passed | failed
            $table->text('result_note')->nullable();
            $table->timestamp('result_at')->nullable();
            $table->unsignedBigInteger('result_by')->nullable();

            $table->foreign('result_by', 'tp_result_by_foreign')
                ->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('training_participants', 'result')) {
            return;
        }

        Schema::table('training_participants', function (Blueprint $table) {
            $table->dropForeign('tp_result_by_foreign');
            $table->dropColumn(['result', 'result_note', 'result_at', 'result_by']);
        });
    }
};
