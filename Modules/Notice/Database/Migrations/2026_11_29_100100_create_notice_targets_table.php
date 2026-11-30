<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('notice_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notice_id')->constrained('notices', 'id')->cascadeOnDelete();
            $table->string('target_type');                       // all | department | designation | user
            $table->unsignedBigInteger('target_id')->nullable(); // null when target_type = all

            $table->index(['target_type', 'target_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('notice_targets');
    }
};
