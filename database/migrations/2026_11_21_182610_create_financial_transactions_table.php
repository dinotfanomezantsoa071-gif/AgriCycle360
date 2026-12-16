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
        Schema::create('financial_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('transaction_type', 20);
            $table->string('category', 80);
            $table->decimal('amount', 14, 2);
            $table->char('currency', 3)->default('MGA');
            $table->text('description')->nullable();
            $table->date('transaction_date');
            $table->timestamps();

            $table->index(['farm_id', 'transaction_date']);

            $table->foreign(['farm_id', 'campaign_id'])
                ->references(['farm_id', 'id'])->on('campaigns')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE financial_transactions ADD CONSTRAINT chk_transactions_amount CHECK (amount > 0)');
        DB::statement("ALTER TABLE financial_transactions ADD CONSTRAINT chk_transactions_type CHECK (transaction_type IN ('income','expense'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_transactions');
    }
};
