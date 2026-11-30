<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies', 'id')->cascadeOnDelete();
            $table->string('title');
            $table->longText('body');
            $table->string('priority')->default('normal');   // normal | important | urgent
            $table->boolean('is_pinned')->default(false);
            $table->string('status')->default('draft');      // draft | scheduled | published
            $table->timestamp('publish_at')->nullable();     // scheduled time
            $table->timestamp('published_at')->nullable();   // actual publish time
            $table->timestamp('expires_at')->nullable();
            $table->json('attachments')->nullable();
            $table->foreignId('created_by')->constrained('users', 'id');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'status']);
            $table->index(['status', 'publish_at']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('notices');
    }
};
