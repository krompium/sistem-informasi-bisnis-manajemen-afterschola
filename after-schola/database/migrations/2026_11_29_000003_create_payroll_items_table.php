<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();
            $table->foreignId('employee_profile_id')->constrained('employee_profiles')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('employee_code', 30);
            $table->string('employee_name', 150);
            $table->string('employment_type', 30);
            $table->string('ptkp_status', 10)->default('TK/0');
            $table->string('ter_category', 20)->default('TER A');
            $table->decimal('ter_rate_percent', 6, 2)->default(0);
            $table->unsignedSmallInteger('work_days_present')->default(0);
            $table->unsignedSmallInteger('late_days')->default(0);
            $table->unsignedSmallInteger('sessions_utama')->default(0);
            $table->unsignedSmallInteger('sessions_asisten')->default(0);
            $table->unsignedSmallInteger('sessions_pengganti')->default(0);
            $table->unsignedInteger('overtime_minutes')->default(0);
            $table->decimal('base_salary', 14, 2)->default(0);
            $table->decimal('fixed_allowance', 14, 2)->default(0);
            $table->decimal('variable_allowance', 14, 2)->default(0);
            $table->decimal('teaching_honor', 14, 2)->default(0);
            $table->decimal('overtime_pay', 14, 2)->default(0);
            $table->decimal('bonus_amount', 14, 2)->default(0);
            $table->decimal('reimbursement_total', 14, 2)->default(0);
            $table->decimal('taxable_gross', 14, 2)->default(0);
            $table->decimal('gross_income', 14, 2)->default(0);
            $table->decimal('bpjs_kesehatan_employee', 12, 2)->default(0);
            $table->decimal('bpjs_kesehatan_company', 12, 2)->default(0);
            $table->decimal('bpjs_jht_employee', 12, 2)->default(0);
            $table->decimal('bpjs_jht_company', 12, 2)->default(0);
            $table->decimal('bpjs_jp_employee', 12, 2)->default(0);
            $table->decimal('bpjs_jp_company', 12, 2)->default(0);
            $table->decimal('bpjs_jkk_company', 12, 2)->default(0);
            $table->decimal('bpjs_jkm_company', 12, 2)->default(0);
            $table->decimal('pph21_amount', 14, 2)->default(0);
            $table->decimal('other_deductions', 14, 2)->default(0);
            $table->decimal('total_deductions', 14, 2)->default(0);
            $table->decimal('net_salary', 14, 2)->default(0);
            $table->string('bank_name', 60)->nullable();
            $table->string('bank_account_number', 50)->nullable();
            $table->string('bank_account_holder', 120)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['payroll_run_id', 'employee_profile_id']);
            $table->index(['employee_profile_id', 'payroll_run_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_items');
    }
};
