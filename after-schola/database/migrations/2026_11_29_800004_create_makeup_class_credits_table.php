<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('makeup_class_credits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('source_session_id')->nullable()->constrained('class_sessions')->nullOnDelete();
            $table->foreignId('absence_notice_id')->nullable()->unique()->constrained('student_absence_notices')->nullOnDelete();
            $table->foreignId('makeup_session_id')->nullable()->constrained('class_sessions')->nullOnDelete();
            $table->string('status', 20)->default('available');
            $table->date('expires_at');
            $table->string('notes', 500)->nullable();
            $table->foreignId('scheduled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['branch_id', 'status'], 'makeup_branch_status_idx');
            $table->index(['student_id', 'status'], 'makeup_student_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('makeup_class_credits');
    }
};
