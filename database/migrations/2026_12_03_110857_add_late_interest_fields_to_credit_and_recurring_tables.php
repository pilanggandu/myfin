<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('credit_accounts')) {
            Schema::table('credit_accounts', function (Blueprint $table) {
                if (! Schema::hasColumn('credit_accounts', 'late_interest_type')) {
                    $table->string('late_interest_type', 20)->default('none')->after('due_day');
                }
                if (! Schema::hasColumn('credit_accounts', 'late_interest_rate')) {
                    $table->decimal('late_interest_rate', 8, 5)->default(0)->after('late_interest_type');
                }
                if (! Schema::hasColumn('credit_accounts', 'late_grace_days')) {
                    $table->unsignedSmallInteger('late_grace_days')->default(0)->after('late_interest_rate');
                }
            });
        }

        if (Schema::hasTable('installments')) {
            Schema::table('installments', function (Blueprint $table) {
                if (! Schema::hasColumn('installments', 'late_interest_amount')) {
                    $table->decimal('late_interest_amount', 18, 2)->default(0)->after('fee_amount');
                }
            });
        }

        if (Schema::hasTable('credit_payments')) {
            Schema::table('credit_payments', function (Blueprint $table) {
                if (! Schema::hasColumn('credit_payments', 'late_interest_amount')) {
                    $table->decimal('late_interest_amount', 18, 2)->default(0)->after('fee_amount');
                }
            });
        }

        if (Schema::hasTable('recurring_schedules')) {
            Schema::table('recurring_schedules', function (Blueprint $table) {
                if (! Schema::hasColumn('recurring_schedules', 'late_interest_type')) {
                    $table->string('late_interest_type', 20)->default('none')->after('is_variable_amount');
                }
                if (! Schema::hasColumn('recurring_schedules', 'late_interest_rate')) {
                    $table->decimal('late_interest_rate', 8, 5)->default(0)->after('late_interest_type');
                }
                if (! Schema::hasColumn('recurring_schedules', 'late_grace_days')) {
                    $table->unsignedSmallInteger('late_grace_days')->default(0)->after('late_interest_rate');
                }
            });
        }

        if (Schema::hasTable('recurring_occurrences')) {
            Schema::table('recurring_occurrences', function (Blueprint $table) {
                if (! Schema::hasColumn('recurring_occurrences', 'late_interest_amount')) {
                    $table->decimal('late_interest_amount', 18, 2)->default(0)->after('amount');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('credit_accounts')) {
            Schema::table('credit_accounts', function (Blueprint $table) {
                $cols = array_filter(['late_interest_type', 'late_interest_rate', 'late_grace_days'], fn (string $c) => Schema::hasColumn('credit_accounts', $c));
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('installments') && Schema::hasColumn('installments', 'late_interest_amount')) {
            Schema::table('installments', function (Blueprint $table) {
                $table->dropColumn('late_interest_amount');
            });
        }

        if (Schema::hasTable('credit_payments') && Schema::hasColumn('credit_payments', 'late_interest_amount')) {
            Schema::table('credit_payments', function (Blueprint $table) {
                $table->dropColumn('late_interest_amount');
            });
        }

        if (Schema::hasTable('recurring_schedules')) {
            Schema::table('recurring_schedules', function (Blueprint $table) {
                $cols = array_filter(['late_interest_type', 'late_interest_rate', 'late_grace_days'], fn (string $c) => Schema::hasColumn('recurring_schedules', $c));
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('recurring_occurrences') && Schema::hasColumn('recurring_occurrences', 'late_interest_amount')) {
            Schema::table('recurring_occurrences', function (Blueprint $table) {
                $table->dropColumn('late_interest_amount');
            });
        }
    }
};
