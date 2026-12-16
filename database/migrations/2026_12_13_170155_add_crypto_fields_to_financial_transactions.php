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
        Schema::table('financial_transactions', function (Blueprint $table) {
            $table->text('description_ciphertext')->nullable()->after('description');
            $table->string('description_nonce', 32)->nullable()->after('description_ciphertext');
            $table->unsignedSmallInteger('description_key_version')->nullable()->after('description_nonce');
            $table->string('description_algorithm', 40)->nullable()->after('description_key_version');
            $table->string('description_aad', 255)->nullable()->after('description_algorithm');
            $table->char('description_sha256', 64)->nullable()->after('description_aad');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('financial_transactions', function (Blueprint $table) {
            $table->dropColumn([
                'description_ciphertext',
                'description_nonce',
                'description_key_version',
                'description_algorithm',
                'description_aad',
                'description_sha256',
            ]);
        });
    }
};
