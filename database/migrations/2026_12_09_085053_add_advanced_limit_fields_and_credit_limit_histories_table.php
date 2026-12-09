<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('credit_accounts', function (Blueprint $table) {
            $table->date('temporary_limit_starts_at')->nullable()->after('temporary_limit');
            $table->string('temporary_limit_notes', 500)->nullable()->after('temporary_limit_expires_at');
        });

        Schema::table('credit_facilities', function (Blueprint $table) {
            $table->decimal('temporary_limit', 18, 2)->default(0)->after('total_limit');
            $table->date('temporary_limit_starts_at')->nullable()->after('temporary_limit');
            $table->date('temporary_limit_expires_at')->nullable()->after('temporary_limit_starts_at');
            $table->string('temporary_limit_notes', 500)->nullable()->after('temporary_limit_expires_at');
        });

        Schema::create('credit_limit_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('space_id')->constrained('spaces')->cascadeOnDelete();
            $table->foreignId('credit_account_id')->nullable()->constrained('credit_accounts')->nullOnDelete();
            $table->foreignId('credit_facility_id')->nullable()->constrained('credit_facilities')->nullOnDelete();
            $table->string('change_type', 40);
            $table->decimal('previous_limit', 18, 2)->default(0);
            $table->decimal('new_limit', 18, 2)->default(0);
            $table->decimal('delta_amount', 18, 2)->default(0);
            $table->date('starts_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->date('effective_date');
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['space_id', 'effective_date', 'id']);
            $table->index(['credit_account_id', 'effective_date']);
            $table->index(['credit_facility_id', 'effective_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_limit_histories');

        Schema::table('credit_facilities', function (Blueprint $table) {
            $table->dropColumn([
                'temporary_limit',
                'temporary_limit_starts_at',
                'temporary_limit_expires_at',
                'temporary_limit_notes',
            ]);
        });

        Schema::table('credit_accounts', function (Blueprint $table) {
            $table->dropColumn([
                'temporary_limit_starts_at',
                'temporary_limit_notes',
            ]);
        });
    }
};
