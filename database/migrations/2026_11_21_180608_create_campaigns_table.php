<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('production_unit_id');
            $table->string('name', 150);
            $table->string('production_name', 120);
            $table->string('crop_family', 100)->nullable();
            $table->date('start_date');
            $table->date('expected_end_date');
            $table->date('end_date')->nullable();
            $table->string('status', 30)->default('planned');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['farm_id', 'id']);

            // Isolation : la parcelle doit appartenir à la MÊME exploitation
            $table->foreign(['farm_id', 'production_unit_id'])
                ->references(['farm_id', 'id'])
                ->on('production_units')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE campaigns ADD CONSTRAINT chk_campaigns_expected_end CHECK (expected_end_date >= start_date)');
        DB::statement('ALTER TABLE campaigns ADD CONSTRAINT chk_campaigns_end CHECK (end_date IS NULL OR end_date >= start_date)');
    }

    public function down(): void
    {
        Schema::dropIfExists('campaigns');
    }
};
