<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learning_module_id')->constrained('learning_modules')->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained('enrollments')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('submission_url', 500)->nullable();
            $table->string('attachment_path', 255)->nullable();
            $table->text('student_note')->nullable();
            $table->string('status', 25)->default('submitted');
            $table->unsignedSmallInteger('score')->nullable();
            $table->text('trainer_feedback')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['learning_module_id', 'enrollment_id'], 'lms_sub_module_enroll_uniq');
            $table->index(['student_id', 'status'], 'lms_sub_student_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_submissions');
    }
};
