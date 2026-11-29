<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_posting_id')->constrained('job_postings')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('applicant_name', 150);
            $table->string('email', 150);
            $table->string('phone', 30);
            $table->string('education', 120)->nullable();
            $table->unsignedSmallInteger('experience_years')->default(0);
            $table->string('portfolio_url', 500)->nullable();
            $table->text('cover_letter')->nullable();
            $table->string('resume_path', 255);
            $table->string('stage', 30)->default('applied');
            $table->unsignedTinyInteger('rating')->nullable();
            $table->timestamp('interview_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('hired_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('hired_employee_profile_id')->nullable()->constrained('employee_profiles')->nullOnDelete();
            $table->timestamp('hired_at')->nullable();
            $table->timestamps();

            $table->unique(['job_posting_id', 'email']);
            $table->index(['branch_id', 'stage']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_applications');
    }
};
