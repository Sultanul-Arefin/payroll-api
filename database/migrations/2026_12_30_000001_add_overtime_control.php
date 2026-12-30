<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            // duitai default OFF: admin on na korle kichui bodlabe na
            $table->boolean('auto_overtime_enabled')->default(false);
            $table->boolean('allow_split_attendance')->default(false);
        });

        Schema::create('overtime_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_id')->unique()->constrained('attendances')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('date');
            $table->decimal('worked_hours', 5, 2)->default(0);
            $table->decimal('shortfall_hours', 5, 2)->default(0);  // early departure
            $table->decimal('offset_hours', 5, 2)->default(0);     // work back
            $table->decimal('calculated_hours', 5, 2)->default(0); // system er hisab
            $table->tinyInteger('calculated_type')->default(0);    // 0 normal, 1 double
            $table->decimal('approved_hours', 5, 2)->nullable();   // admin er final
            $table->tinyInteger('approved_type')->nullable();
            $table->tinyInteger('status')->default(0);             // 0 pending, 1 approved, 2 rejected
            $table->string('note')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('overtime_reviews');
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['auto_overtime_enabled', 'allow_split_attendance']);
        });
    }
};
