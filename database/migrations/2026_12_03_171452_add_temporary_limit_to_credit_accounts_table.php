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
        Schema::table('credit_accounts', function (Blueprint $table) {
            $table->decimal('temporary_limit', 18, 2)->default(0)->after('sub_limit');
            $table->date('temporary_limit_expires_at')->nullable()->after('temporary_limit');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('credit_accounts', function (Blueprint $table) {
            $table->dropColumn(['temporary_limit', 'temporary_limit_expires_at']);
        });
    }
};
