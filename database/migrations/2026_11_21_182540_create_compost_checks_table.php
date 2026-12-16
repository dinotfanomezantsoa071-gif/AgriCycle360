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
        Schema::create('compost_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('compost_batch_id');
            $table->foreignId('checked_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('checked_at');
            $table->decimal('temperature_c', 5, 2)->nullable();
            $table->decimal('humidity_pct', 5, 2)->nullable();
            $table->decimal('ph', 4, 2)->nullable();
            $table->string('result', 30);
            $table->text('observation')->nullable();
            $table->timestamps();

            $table->foreign(['farm_id', 'compost_batch_id'])
                ->references(['farm_id', 'id'])->on('compost_batches')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE compost_checks ADD CONSTRAINT chk_checks_humidity CHECK (humidity_pct BETWEEN 0 AND 100)');
        DB::statement('ALTER TABLE compost_checks ADD CONSTRAINT chk_checks_ph CHECK (ph BETWEEN 0 AND 14)');
        DB::statement("ALTER TABLE compost_checks ADD CONSTRAINT chk_checks_result CHECK (result IN ('continue','to_verify','accepted'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('compost_checks');
    }
};
