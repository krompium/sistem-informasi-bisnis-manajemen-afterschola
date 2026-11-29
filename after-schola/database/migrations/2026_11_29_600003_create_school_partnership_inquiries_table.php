<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_partnership_inquiries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('school_name', 160);
            $table->string('city', 100);
            $table->string('education_level', 30);
            $table->string('contact_name', 150);
            $table->string('contact_role', 80)->nullable();
            $table->string('contact_email', 150);
            $table->string('contact_phone', 30);
            $table->string('partnership_type', 40)->default('ekstrakurikuler');
            $table->unsignedInteger('estimated_students')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 30)->default('new');
            $table->text('internal_note')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status'], 'school_partner_branch_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_partnership_inquiries');
    }
};
