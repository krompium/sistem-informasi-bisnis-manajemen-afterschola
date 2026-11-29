<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollItem extends Model
{
    protected $fillable = [
        'payroll_run_id', 'employee_profile_id', 'branch_id', 'employee_code', 'employee_name',
        'employment_type', 'ptkp_status', 'ter_category', 'ter_rate_percent',
        'work_days_present', 'late_days', 'sessions_utama', 'sessions_asisten', 'sessions_pengganti',
        'overtime_minutes', 'base_salary', 'fixed_allowance', 'variable_allowance',
        'teaching_honor', 'overtime_pay', 'bonus_amount', 'reimbursement_total',
        'taxable_gross', 'gross_income',
        'bpjs_kesehatan_employee', 'bpjs_kesehatan_company',
        'bpjs_jht_employee', 'bpjs_jht_company',
        'bpjs_jp_employee', 'bpjs_jp_company',
        'bpjs_jkk_company', 'bpjs_jkm_company',
        'pph21_amount', 'other_deductions', 'total_deductions', 'net_salary',
        'bank_name', 'bank_account_number', 'bank_account_holder', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'ter_rate_percent' => 'float',
            'work_days_present' => 'integer',
            'late_days' => 'integer',
            'sessions_utama' => 'integer',
            'sessions_asisten' => 'integer',
            'sessions_pengganti' => 'integer',
            'overtime_minutes' => 'integer',
            'base_salary' => 'float',
            'fixed_allowance' => 'float',
            'variable_allowance' => 'float',
            'teaching_honor' => 'float',
            'overtime_pay' => 'float',
            'bonus_amount' => 'float',
            'reimbursement_total' => 'float',
            'taxable_gross' => 'float',
            'gross_income' => 'float',
            'bpjs_kesehatan_employee' => 'float',
            'bpjs_kesehatan_company' => 'float',
            'bpjs_jht_employee' => 'float',
            'bpjs_jht_company' => 'float',
            'bpjs_jp_employee' => 'float',
            'bpjs_jp_company' => 'float',
            'bpjs_jkk_company' => 'float',
            'bpjs_jkm_company' => 'float',
            'pph21_amount' => 'float',
            'other_deductions' => 'float',
            'total_deductions' => 'float',
            'net_salary' => 'float',
        ];
    }

    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class);
    }

    public function employeeProfile(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function bpjsEmployeeTotal(): float
    {
        return round($this->bpjs_kesehatan_employee + $this->bpjs_jht_employee + $this->bpjs_jp_employee, 2);
    }

    public function bpjsCompanyTotal(): float
    {
        return round($this->bpjs_kesehatan_company + $this->bpjs_jht_company + $this->bpjs_jp_company + $this->bpjs_jkk_company + $this->bpjs_jkm_company, 2);
    }
}
