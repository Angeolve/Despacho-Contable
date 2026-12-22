<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name', 150);
            $table->string('name_key', 150)->unique();
            $table->text('description');
            $table->string('publication_type', 20);
            $table->string('attention_mode', 20);
            $table->string('price_type', 20);
            $table->decimal('base_price', 14, 2)->nullable();
            $table->string('price_unit', 20)->nullable();
            $table->string('tax_display', 20)->default('pending');
            $table->boolean('price_provisional')->default(false);
            $table->json('included_services')->nullable();
            $table->unsignedSmallInteger('duration_days')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['publication_type', 'is_active']);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('services') && DB::table('services')->exists()) {
            throw new RuntimeException('La reversión eliminaría publicaciones del catálogo.');
        }
        Schema::dropIfExists('services');
    }
};
