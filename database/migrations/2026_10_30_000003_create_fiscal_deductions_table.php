<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fiscal_deductions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fiscal_capture_id')->constrained('fiscal_captures')->restrictOnDelete();
            $table->enum('category', [
                'medical', 'medical_insurance', 'tuition',
                'mortgage_interest', 'donations', 'retirement',
            ]);
            $table->decimal('amount', 14, 2)->nullable();
            $table->string('education_level', 30)->nullable();
            $table->string('beneficiary_reference', 80)->nullable();
            $table->timestamps();

            $table->index(['fiscal_capture_id', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fiscal_deductions');
    }
};
