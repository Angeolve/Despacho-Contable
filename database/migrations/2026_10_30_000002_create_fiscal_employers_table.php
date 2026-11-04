<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fiscal_employers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fiscal_capture_id')->constrained('fiscal_captures')->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('label', 150)->nullable();
            $table->decimal('taxable_income', 14, 2)->nullable();
            $table->decimal('exempt_income', 14, 2)->nullable();
            $table->enum('isr_state', ['known', 'unknown'])->nullable();
            $table->decimal('isr_withheld', 14, 2)->nullable();
            $table->enum('subsidy_state', ['known', 'not_applicable', 'unknown'])->nullable();
            $table->decimal('employment_subsidy', 14, 2)->nullable();
            $table->timestamps();

            $table->unique(['fiscal_capture_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fiscal_employers');
    }
};
