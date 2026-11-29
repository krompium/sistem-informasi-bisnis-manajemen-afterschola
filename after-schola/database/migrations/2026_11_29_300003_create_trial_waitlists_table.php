<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trial_waitlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained('programs')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('trial_slot_id')->nullable()->constrained('trial_slots')->nullOnDelete();
            $table->string('child_name', 150);
            $table->string('education_level', 20);
            $table->string('origin_school', 150);
            $table->string('parent_name', 150);
            $table->string('parent_email', 150);
            $table->string('parent_phone', 30);
            $table->string('preferred_schedule', 160)->nullable();
            $table->string('status', 20)->default('waiting');
            $table->timestamp('notified_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status'], 'waitlist_branch_status_idx');
            $table->index(['program_id', 'status'], 'waitlist_program_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trial_waitlists');
    }
};
