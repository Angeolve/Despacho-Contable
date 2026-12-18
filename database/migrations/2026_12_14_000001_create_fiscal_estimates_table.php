<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fiscal_estimates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fiscal_capture_id')->constrained('fiscal_captures')->restrictOnDelete();
            $table->unsignedSmallInteger('fiscal_year');
            $table->string('calculation_version', 40);
            $table->char('input_hash', 64);
            $table->json('input_snapshot');
            $table->json('parameter_snapshot');
            $table->json('result_snapshot');
            $table->json('warnings');
            $table->string('calculation_status', 24);
            $table->timestamp('generated_at');
            $table->timestamps();

            $table->index(['fiscal_capture_id', 'generated_at']);
            $table->unique(['fiscal_capture_id', 'input_hash', 'calculation_version'], 'fiscal_estimate_input_version_unique');
        });
    }

    public function down(): void
    {
        // Preserve historical results until an explicit retention decision is made.
        if (Schema::hasTable('fiscal_estimates') && \Illuminate\Support\Facades\DB::table('fiscal_estimates')->exists()) {
            throw new RuntimeException('La reversión eliminaría estimaciones históricas.');
        }
        Schema::dropIfExists('fiscal_estimates');
    }
};
