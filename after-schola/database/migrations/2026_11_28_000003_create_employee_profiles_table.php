<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('job_position_id')->nullable()->constrained('job_positions')->nullOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('employee_code', 30)->unique();
            $table->string('employment_type', 30);
            $table->string('employment_status', 30)->default('aktif');
            $table->date('join_date');
            $table->date('end_date')->nullable();
            $table->string('nik', 32)->nullable();
            $table->string('npwp', 32)->nullable();
            $table->string('ptkp_status', 10)->default('TK/0');
            $table->string('bank_name', 60)->nullable();
            $table->string('bank_account_number', 50)->nullable();
            $table->string('bank_account_holder', 120)->nullable();
            $table->string('emergency_contact_name', 120)->nullable();
            $table->string('emergency_contact_phone', 30)->nullable();
            $table->text('address')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'employment_status']);
            $table->index(['department_id', 'job_position_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_profiles');
    }
};
