<?php

use App\Services\PaymentConcept;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_contracts', function (Blueprint $table) {
            $table->string('payment_concept', 140)->nullable()->after('internal_reference');
            $table->string('payment_folio', 40)->nullable()->unique()->after('payment_concept');
            $table->foreignId('payment_confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('payment_confirmed_at')->nullable();
            $table->timestamp('service_started_at')->nullable();
            $table->timestamp('service_ends_at')->nullable();
        });

        Schema::create('payment_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_contract_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('attempt_number');
            $table->string('receipt_path')->unique();
            $table->string('receipt_original_name');
            $table->string('receipt_mime', 80);
            $table->unsignedInteger('receipt_size');
            $table->timestamp('submitted_at');
            $table->string('review_status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->unique(['service_contract_id', 'attempt_number']);
            $table->index(['review_status', 'submitted_at']);
        });

        DB::table('service_contracts')->orderBy('id')->chunkById(100, function ($contracts): void {
            foreach ($contracts as $contract) {
                $snapshot = json_decode($contract->service_snapshot, true) ?: [];
                $user = DB::table('users')->where('id', $contract->user_id)->first(['name', 'last_name']);
                DB::table('service_contracts')->where('id', $contract->id)->update([
                    'payment_concept' => PaymentConcept::make(trim(($user->name ?? '').' '.($user->last_name ?? '')), $snapshot),
                ]);
                if ($contract->receipt_path !== null) {
                    DB::table('payment_receipts')->insert([
                        'service_contract_id' => $contract->id,
                        'attempt_number' => 1,
                        'receipt_path' => $contract->receipt_path,
                        'receipt_original_name' => $contract->receipt_original_name,
                        'receipt_mime' => $contract->receipt_mime,
                        'receipt_size' => $contract->receipt_size,
                        'submitted_at' => $contract->receipt_uploaded_at ?? $contract->created_at,
                        'review_status' => 'pending',
                        'created_at' => $contract->receipt_uploaded_at ?? $contract->created_at,
                        'updated_at' => $contract->receipt_uploaded_at ?? $contract->created_at,
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('payment_receipts') && DB::table('payment_receipts')->exists()) {
            throw new RuntimeException('La reversión eliminaría el historial de comprobantes.');
        }
        if (DB::table('service_contracts')->whereNotNull('payment_folio')->exists()) {
            throw new RuntimeException('La reversión eliminaría folios definitivos.');
        }
        Schema::dropIfExists('payment_receipts');
        Schema::table('service_contracts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_confirmed_by');
            $table->dropUnique(['payment_folio']);
            $table->dropColumn(['payment_concept', 'payment_folio', 'payment_confirmed_at', 'service_started_at', 'service_ends_at']);
        });
    }
};
