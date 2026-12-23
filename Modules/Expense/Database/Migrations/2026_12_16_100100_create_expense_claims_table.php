<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('expense_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies', 'id')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users', 'id');                       // who is claiming
            $table->foreignId('category_id')->nullable()->constrained('expense_categories', 'id')->nullOnDelete();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->date('expense_date');                                                    // when the money was spent
            $table->decimal('amount', 12, 2);                                                // what the employee claims
            $table->decimal('approved_amount', 12, 2)->nullable();                           // what the company agreed to pay
            $table->json('receipts')->nullable();
            $table->string('status')->default('pending');                                    // pending | approved | rejected | reimbursed | cancelled
            $table->foreignId('reviewed_by')->nullable()->constrained('users', 'id');
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('reimbursed_by')->nullable()->constrained('users', 'id');
            $table->date('reimbursed_at')->nullable();
            $table->string('payment_method', 30)->nullable();                                // cash | bank_transfer | mobile_banking | cheque | other
            $table->string('payment_reference', 191)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index(['user_id', 'status']);
            $table->index(['company_id', 'expense_date']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('expense_claims');
    }
};
