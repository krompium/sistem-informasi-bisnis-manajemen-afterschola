<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('communication_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('channel', 20);
            $table->string('provider', 30);
            $table->string('event', 60);
            $table->string('recipient', 160);
            $table->string('template_name', 120)->nullable();
            $table->string('subject', 200)->nullable();
            $table->text('body_preview');
            $table->string('status', 20)->default('logged');
            $table->string('external_message_id', 120)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'channel', 'created_at'], 'comm_logs_branch_channel_idx');
            $table->index(['event', 'status'], 'comm_logs_event_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('communication_logs');
    }
};
