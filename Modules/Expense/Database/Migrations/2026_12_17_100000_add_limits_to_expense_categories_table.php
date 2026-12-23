<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('expense_categories', function (Blueprint $table) {
            $table->decimal('max_per_claim', 12, 2)->nullable()->after('name');          // largest single claim
            $table->decimal('monthly_limit', 12, 2)->nullable()->after('max_per_claim'); // most one employee may claim per month
        });
    }

    public function down()
    {
        Schema::table('expense_categories', function (Blueprint $table) {
            $table->dropColumn(['max_per_claim', 'monthly_limit']);
        });
    }
};
