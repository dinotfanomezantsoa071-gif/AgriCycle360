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
        Schema::create('compost_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('stock_item_id')->unique();
            $table->string('code', 60);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->date('start_date');
            $table->date('expected_maturity_date');
            $table->decimal('produced_quantity', 14, 3);
            $table->string('status', 30)->default('preparing');
            $table->dateTime('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['farm_id', 'code']);
            $table->unique(['farm_id', 'id']);

            // Le lot et son article de stock doivent être de la même exploitation
            $table->foreign(['farm_id', 'stock_item_id'])
                ->references(['farm_id', 'id'])->on('stock_items')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE compost_batches ADD CONSTRAINT chk_batches_quantity CHECK (produced_quantity > 0)');
        DB::statement('ALTER TABLE compost_batches ADD CONSTRAINT chk_batches_dates CHECK (expected_maturity_date >= start_date)');
        DB::statement("ALTER TABLE compost_batches ADD CONSTRAINT chk_batches_status CHECK (status IN ('preparing','maturing','to_check','approved','rejected','depleted'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('compost_batches');
    }
};
