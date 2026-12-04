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
            $table->foreignId('refunded_transaction_id')
                ->nullable()
                ->after('space_id')
                ->constrained('financial_transactions')
                ->nullOnDelete();

            $table->index(['space_id', 'refunded_transaction_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('financial_transactions', function (Blueprint $table) {
            $table->dropIndex(['space_id', 'refunded_transaction_id']);
            $table->dropConstrainedForeignId('refunded_transaction_id');
        });
    }
};
