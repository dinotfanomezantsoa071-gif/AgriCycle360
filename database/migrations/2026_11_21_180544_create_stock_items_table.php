<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->string('sku', 60);
            $table->string('name', 120);
            $table->string('category', 50);
            $table->string('unit', 20);
            $table->decimal('current_quantity', 14, 3)->default(0);
            $table->decimal('minimum_threshold', 14, 3)->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['farm_id', 'sku']);
            $table->unique(['farm_id', 'id']);
        });

        DB::statement('ALTER TABLE stock_items ADD CONSTRAINT chk_stock_items_quantity CHECK (current_quantity >= 0)');
        DB::statement('ALTER TABLE stock_items ADD CONSTRAINT chk_stock_items_threshold CHECK (minimum_threshold >= 0)');
        DB::statement("ALTER TABLE stock_items ADD CONSTRAINT chk_stock_items_category CHECK (category IN ('seed', 'fertilizer', 'animal_feed', 'organic_waste', 'compost'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_items');
    }
};
