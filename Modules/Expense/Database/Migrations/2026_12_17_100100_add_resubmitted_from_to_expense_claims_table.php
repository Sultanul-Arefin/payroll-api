<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('expense_claims', function (Blueprint $table) {
            // A rejected claim stays as it is; the corrected one is a NEW claim pointing back to it.
            $table->foreignId('resubmitted_from_id')->nullable()->after('user_id')
                ->constrained('expense_claims', 'id')->nullOnDelete();
        });
    }

    public function down()
    {
        Schema::table('expense_claims', function (Blueprint $table) {
            $table->dropConstrainedForeignId('resubmitted_from_id');
        });
    }
};
