<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_requests', function (Blueprint $table) {
            // Reference given by the applicant for a bank transfer (optional).
            $table->string('payment_reference', 100)->nullable()->after('payment_online_ref');
            // When the applicant uploaded a proof of payment (bank transfer receipt…).
            $table->timestamp('payment_proof_uploaded_at')->nullable()->after('payment_reference');
            // When an admin checked the proof and confirmed the payment.
            $table->timestamp('payment_proof_verified_at')->nullable()->after('payment_proof_uploaded_at');
            $table->foreignId('payment_proof_verified_by')->nullable()->after('payment_proof_verified_at')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('training_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_proof_verified_by');
            $table->dropColumn([
                'payment_reference',
                'payment_proof_uploaded_at',
                'payment_proof_verified_at',
            ]);
        });
    }
};
