<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            $table->string('internal_reference', 32)->unique();
            $table->string('confirmation_key', 64);
            $table->json('service_snapshot');
            $table->text('bank_snapshot');
            $table->decimal('base_price', 14, 2);
            $table->decimal('vat_rate', 5, 4);
            $table->decimal('vat_amount', 14, 2);
            $table->decimal('total_amount', 14, 2);
            $table->string('status', 32)->default('pending_payment');
            $table->string('receipt_path')->nullable();
            $table->string('receipt_original_name')->nullable();
            $table->string('receipt_mime', 80)->nullable();
            $table->unsignedInteger('receipt_size')->nullable();
            $table->timestamp('receipt_uploaded_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'confirmation_key']);
            $table->index(['user_id', 'status', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('service_contracts') && DB::table('service_contracts')->exists()) {
            throw new RuntimeException('La reversión eliminaría contrataciones existentes.');
        }
        Schema::dropIfExists('service_contracts');
    }
};
