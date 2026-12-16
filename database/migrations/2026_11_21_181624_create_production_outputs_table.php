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
        Schema::create('production_outputs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('campaign_id');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->string('product_name', 120);
            $table->decimal('quantity', 14, 3);
            $table->string('unit', 20);
            $table->date('produced_at');
            $table->timestamps();

            $table->foreign(['farm_id', 'campaign_id'])
                ->references(['farm_id', 'id'])->on('campaigns')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE production_outputs ADD CONSTRAINT chk_outputs_quantity CHECK (quantity > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('production_outputs');
    }
};
