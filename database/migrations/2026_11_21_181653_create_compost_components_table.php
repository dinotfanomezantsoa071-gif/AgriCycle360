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
        Schema::create('compost_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('compost_batch_id');
            $table->unsignedBigInteger('stock_item_id')->nullable();
            $table->string('material_name', 120);
            $table->decimal('quantity', 14, 3);
            $table->string('unit', 20);
            $table->timestamps();

            $table->foreign(['farm_id', 'compost_batch_id'])
                ->references(['farm_id', 'id'])->on('compost_batches')->restrictOnDelete();
            $table->foreign(['farm_id', 'stock_item_id'])
                ->references(['farm_id', 'id'])->on('stock_items')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE compost_components ADD CONSTRAINT chk_components_quantity CHECK (quantity > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('compost_components');
    }
};
