<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receivables', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('space_id')->constrained('spaces')->cascadeOnDelete();
            $table->foreignId('member_id')->nullable()->constrained('members')->nullOnDelete();
            $table->string('borrower_name');
            $table->string('borrower_contact')->nullable();
            $table->string('title');
            $table->text('notes')->nullable();
            $table->decimal('principal_amount', 18, 2);
            $table->decimal('paid_amount', 18, 2)->default(0);
            $table->decimal('written_off_amount', 18, 2)->default(0);
            $table->foreignId('source_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->foreignId('disbursement_transaction_id')->nullable()->constrained('financial_transactions')->nullOnDelete();
            $table->foreignId('personal_expense_transaction_id')->nullable()->constrained('financial_transactions')->nullOnDelete();
            $table->decimal('personal_expense_amount', 18, 2)->default(0);
            $table->date('lent_date');
            $table->date('due_date')->nullable();
            $table->string('status')->default('unpaid');
            $table->timestamp('settled_at')->nullable();
            $table->string('request_key', 64)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->index(['space_id', 'status', 'due_date']);
            $table->index(['space_id', 'lent_date']);
            $table->index(['space_id', 'borrower_name']);
            $table->unique(['space_id', 'request_key']);
        });

        Schema::create('receivable_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('space_id')->constrained('spaces')->cascadeOnDelete();
            $table->foreignId('receivable_id')->constrained('receivables')->cascadeOnDelete();
            $table->string('type')->default('repayment');
            $table->foreignId('destination_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->foreignId('transaction_id')->nullable()->constrained('financial_transactions')->nullOnDelete();
            $table->foreignId('interest_transaction_id')->nullable()->constrained('financial_transactions')->nullOnDelete();
            $table->decimal('principal_amount', 18, 2);
            $table->decimal('interest_amount', 18, 2)->default(0);
            $table->decimal('total_received', 18, 2);
            $table->date('payment_date');
            $table->string('status')->default('posted');
            $table->text('notes')->nullable();
            $table->string('request_key', 64)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->index(['space_id', 'receivable_id', 'status']);
            $table->index(['space_id', 'payment_date']);
            $table->unique(['space_id', 'request_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receivable_payments');
        Schema::dropIfExists('receivables');
    }
};
