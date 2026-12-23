<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // Fingerprint (SHA-256) of every receipt file, so the same receipt cannot be claimed twice.
        Schema::create('expense_receipt_hashes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies', 'id')->cascadeOnDelete();
            $table->foreignId('expense_claim_id')->constrained('expense_claims', 'id')->cascadeOnDelete();
            $table->char('hash', 64);

            $table->index(['company_id', 'hash']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('expense_receipt_hashes');
    }
};
