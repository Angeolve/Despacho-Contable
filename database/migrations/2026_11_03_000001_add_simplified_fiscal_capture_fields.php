<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fiscal_captures', function (Blueprint $table) {
            $table->unsignedTinyInteger('form_version')->default(1);
        });
        Schema::table('fiscal_employers', function (Blueprint $table) {
            foreach (['annual_gross_income', 'annual_bonus', 'vacation_premium'] as $column) {
                $table->decimal($column, 14, 2)->nullable();
            }
        });
        Schema::table('fiscal_deductions', function (Blueprint $table) {
            $table->enum('category', ['medical', 'medical_insurance', 'tuition', 'mortgage_interest', 'donations', 'retirement', 'funeral', 'school_transport'])->change();
        });
    }

    public function down(): void
    {
        // Refuse a rollback that would discard data from the simplified form.
        if (DB::table('fiscal_captures')->where('form_version', 2)->exists()
            || DB::table('fiscal_deductions')->whereIn('category', ['funeral', 'school_transport'])->exists()) {
            throw new RuntimeException('La reversión requiere conservar primero las capturas simplificadas.');
        }
        Schema::table('fiscal_deductions', function (Blueprint $table) {
            $table->enum('category', ['medical', 'medical_insurance', 'tuition', 'mortgage_interest', 'donations', 'retirement'])->change();
        });
        Schema::table('fiscal_employers', fn (Blueprint $table) => $table->dropColumn(['annual_gross_income', 'annual_bonus', 'vacation_premium']));
        Schema::table('fiscal_captures', fn (Blueprint $table) => $table->dropColumn('form_version'));
    }
};
