<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('crop_rotation_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->string('previous_family', 100);
            $table->string('next_family', 100);
            $table->unsignedSmallInteger('minimum_interval_days');
            $table->string('severity', 20)->default('medium');
            $table->boolean('is_blocking')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['farm_id', 'previous_family', 'next_family']);
        });

        DB::statement('ALTER TABLE crop_rotation_rules ADD CONSTRAINT chk_rotation_interval CHECK (minimum_interval_days > 0)');
        DB::statement("ALTER TABLE crop_rotation_rules ADD CONSTRAINT chk_rotation_severity CHECK (severity IN ('low','medium','high'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('crop_rotation_rules');
    }
};
