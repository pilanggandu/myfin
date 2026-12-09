<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('credit_accounts') && ! Schema::hasColumn('credit_accounts', 'has_limit')) {
            Schema::table('credit_accounts', function (Blueprint $table) {
                $table->boolean('has_limit')->default(false)->after('type');
            });

            DB::table('credit_accounts')
                ->where('type', '!=', 'loan')
                ->update(['has_limit' => true]);

            DB::table('credit_accounts')
                ->where('type', 'loan')
                ->where(function ($q) {
                    $q->where('credit_limit', '>', 0)
                        ->orWhereNotNull('credit_facility_id');
                })
                ->update(['has_limit' => true]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('credit_accounts') && Schema::hasColumn('credit_accounts', 'has_limit')) {
            Schema::table('credit_accounts', function (Blueprint $table) {
                $table->dropColumn('has_limit');
            });
        }
    }
};
