<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->string('code', 50);
            $table->string('name', 120);
            $table->string('unit_type', 30);
            $table->decimal('capacity_value', 12, 2)->nullable();
            $table->string('capacity_unit', 20)->nullable();
            $table->string('location')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['farm_id', 'code']);
            $table->unique(['farm_id', 'id']); // cible des clés composites
        });

        DB::statement("ALTER TABLE production_units ADD CONSTRAINT chk_production_units_type CHECK (unit_type IN ('plot', 'poultry_house'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('production_units');
    }
};
