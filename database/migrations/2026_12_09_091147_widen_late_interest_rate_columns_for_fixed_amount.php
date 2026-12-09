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
        foreach (['credit_accounts', 'recurring_schedules'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'late_interest_rate')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->decimal('late_interest_rate', 18, 5)->default(0)->change();
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     *
     * Note: Reverting to decimal(8, 5) will fail if any fixed_amount rows exceed 999.99999.
     */
    public function down(): void
    {
        foreach (['credit_accounts', 'recurring_schedules'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'late_interest_rate')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->decimal('late_interest_rate', 8, 5)->default(0)->change();
                });
            }
        }
    }
};
