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
        Schema::create('transaction_anomaly_resolutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('space_id')->constrained('spaces')->cascadeOnDelete();
            $table->string('anomaly_type', 32);
            $table->string('scope', 32)->default('transaction');
            $table->foreignId('transaction_id')->nullable()->constrained('financial_transactions')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->cascadeOnDelete();
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->json('peer_transaction_ids')->nullable();
            $table->json('snapshot')->nullable();
            $table->string('reason', 255)->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at');
            $table->foreignId('reopened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reopened_at')->nullable();
            $table->timestamps();

            $table->index(['space_id', 'anomaly_type', 'reopened_at'], 'tar_space_type_active_idx');
            $table->index(['transaction_id', 'anomaly_type', 'reopened_at'], 'tar_tx_type_active_idx');
            $table->index(['space_id', 'category_id', 'period_start', 'period_end', 'reopened_at'], 'tar_space_cat_period_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transaction_anomaly_resolutions');
    }
};
