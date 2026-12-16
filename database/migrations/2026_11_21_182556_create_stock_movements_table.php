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
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('stock_item_id');
            $table->unsignedBigInteger('compost_batch_id')->nullable();
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->foreignId('performed_by')->constrained('users')->restrictOnDelete();
            $table->string('movement_type', 30);
            $table->string('direction', 10);
            $table->decimal('quantity', 14, 3);
            $table->dateTime('movement_date');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['farm_id', 'stock_item_id', 'movement_date']);

            $table->foreign(['farm_id', 'stock_item_id'])
                ->references(['farm_id', 'id'])->on('stock_items')->restrictOnDelete();
            $table->foreign(['farm_id', 'compost_batch_id'])
                ->references(['farm_id', 'id'])->on('compost_batches')->restrictOnDelete();
            $table->foreign(['farm_id', 'campaign_id'])
                ->references(['farm_id', 'id'])->on('campaigns')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT chk_movements_quantity CHECK (quantity > 0)');
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT chk_movements_type CHECK (movement_type IN ('initial','entry','exit','consumption','adjustment'))");
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT chk_movements_direction CHECK (direction IN ('in','out'))");
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT chk_movements_coherence CHECK (
        (movement_type IN ('initial','entry') AND direction = 'in')
        OR (movement_type IN ('exit','consumption') AND direction = 'out')
        OR movement_type = 'adjustment'
    )");
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
