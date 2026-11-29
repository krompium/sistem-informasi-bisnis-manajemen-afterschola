<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('performance_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_profile_id')->constrained('employee_profiles')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('period_label', 30);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 20)->default('draft');
            $table->decimal('final_score', 6, 2)->default(0);
            $table->string('rating', 30)->nullable();
            $table->unsignedSmallInteger('metric_trainer_sessions')->default(0);
            $table->decimal('metric_trainer_punctuality_pct', 5, 2)->nullable();
            $table->decimal('metric_student_attendance_pct', 5, 2)->nullable();
            $table->unsignedSmallInteger('metric_reports_published')->default(0);
            $table->unsignedSmallInteger('metric_staff_attendance_days')->default(0);
            $table->decimal('metric_staff_punctuality_pct', 5, 2)->nullable();
            $table->text('strengths')->nullable();
            $table->text('improvements')->nullable();
            $table->text('goals')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();

            $table->unique(['employee_profile_id', 'period_label']);
            $table->index(['branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('performance_reviews');
    }
};
