<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('asset_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies', 'id')->cascadeOnDelete();
            $table->foreignId('asset_id')->constrained('assets', 'id')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users', 'id');          // the employee holding it
            $table->date('assigned_at');
            $table->foreignId('assigned_by')->constrained('users', 'id');
            $table->string('condition_on_assign')->nullable();
            $table->text('assign_note')->nullable();
            $table->date('returned_at')->nullable();                           // null = still with the employee
            $table->foreignId('received_by')->nullable()->constrained('users', 'id');
            $table->string('condition_on_return')->nullable();
            $table->text('return_note')->nullable();
            $table->timestamps();

            $table->index(['asset_id', 'returned_at']);
            $table->index(['user_id', 'returned_at']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('asset_assignments');
    }
};
