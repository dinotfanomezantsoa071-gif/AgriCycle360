<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ml_predictions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('prediction_type', 50);
            $table->json('input');
            $table->json('result');
            $table->string('model_name', 100)->nullable();
            $table->unsignedInteger('model_version')->nullable();
            $table->string('training_mode', 30)->nullable();
            $table->string('training_source', 30)->nullable();
            $table->text('limitations')->nullable();
            $table->timestamps();

            $table->index(['farm_id', 'prediction_type', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ml_predictions');
    }
};
