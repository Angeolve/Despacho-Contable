<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fiscal_captures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedSmallInteger('fiscal_year');
            $table->enum('institution_type', ['public', 'private', 'both'])->nullable();
            $table->unsignedSmallInteger('employer_count')->nullable();
            $table->boolean('scope_confirmed')->nullable();
            $table->boolean('worked_full_year')->nullable();
            $table->boolean('simultaneous_employers')->nullable();
            $table->boolean('changed_employment')->nullable();
            $table->boolean('has_deductions')->nullable();
            $table->enum('status', ['draft', 'ready'])->default('draft');
            $table->timestamps();

            $table->index(['user_id', 'fiscal_year', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fiscal_captures');
    }
};
