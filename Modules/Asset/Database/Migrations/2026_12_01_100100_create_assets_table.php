<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies', 'id')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('asset_categories', 'id')->nullOnDelete();
            $table->string('asset_tag', 60);                    // company's own code, e.g. LAP-0001
            $table->string('name');
            $table->string('serial_number')->nullable();
            $table->string('brand')->nullable();
            $table->string('model')->nullable();
            $table->date('purchase_date')->nullable();
            $table->decimal('purchase_cost', 12, 2)->nullable();
            $table->date('warranty_expires_at')->nullable();
            $table->string('condition')->default('good');       // new | good | fair | poor | damaged
            $table->string('status')->default('available');     // available | assigned | maintenance | retired | lost
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users', 'id');
            $table->timestamps();
            $table->softDeletes();

            // Not unique at DB level: a soft-deleted asset must not block reusing its tag.
            $table->index(['company_id', 'asset_tag']);
            $table->index(['company_id', 'status']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('assets');
    }
};
