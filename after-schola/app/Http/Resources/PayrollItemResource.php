<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PayrollItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'payroll_run_id' => $this->payroll_run_id,
            'employee_profile_id' => $this->employee_profile_id,
            'branch_id' => $this->branch_id,
            'branch' => $this->whenLoaded('branch', fn () => ['id' => $this->branch->id, 'name' => $this->branch->name]),
            'period_month' => $this->whenLoaded('payrollRun', fn () => $this->payrollRun->period_month),
            'run_status' => $this->whenLoaded('payrollRun', fn () => $this->payrollRun->status),
            'employee_code' => $this->employee_code,
            'employee_name' => $this->employee_name,
            'employment_type' => $this->employment_type,
            'ptkp_status' => $this->ptkp_status,
            'ter_category' => $this->ter_category,
            'ter_rate_percent' => (float) $this->ter_rate_percent,
            'work_days_present' => (int) $this->work_days_present,
            'late_days' => (int) $this->late_days,
            'sessions_utama' => (int) $this->sessions_utama,
            'sessions_asisten' => (int) $this->sessions_asisten,
            'sessions_pengganti' => (int) $this->sessions_pengganti,
            'overtime_minutes' => (int) $this->overtime_minutes,
            'base_salary' => (float) $this->base_salary,
            'fixed_allowance' => (float) $this->fixed_allowance,
            'variable_allowance' => (float) $this->variable_allowance,
            'teaching_honor' => (float) $this->teaching_honor,
            'overtime_pay' => (float) $this->overtime_pay,
            'bonus_amount' => (float) $this->bonus_amount,
            'reimbursement_total' => (float) $this->reimbursement_total,
            'taxable_gross' => (float) $this->taxable_gross,
            'gross_income' => (float) $this->gross_income,
            'bpjs_kesehatan_employee' => (float) $this->bpjs_kesehatan_employee,
            'bpjs_kesehatan_company' => (float) $this->bpjs_kesehatan_company,
            'bpjs_jht_employee' => (float) $this->bpjs_jht_employee,
            'bpjs_jht_company' => (float) $this->bpjs_jht_company,
            'bpjs_jp_employee' => (float) $this->bpjs_jp_employee,
            'bpjs_jp_company' => (float) $this->bpjs_jp_company,
            'bpjs_jkk_company' => (float) $this->bpjs_jkk_company,
            'bpjs_jkm_company' => (float) $this->bpjs_jkm_company,
            'bpjs_employee_total' => $this->bpjsEmployeeTotal(),
            'bpjs_company_total' => $this->bpjsCompanyTotal(),
            'pph21_amount' => (float) $this->pph21_amount,
            'other_deductions' => (float) $this->other_deductions,
            'total_deductions' => (float) $this->total_deductions,
            'net_salary' => (float) $this->net_salary,
            'bank_name' => $this->bank_name,
            'bank_account_number' => $this->bank_account_number,
            'bank_account_holder' => $this->bank_account_holder,
            'notes' => $this->notes,
        ];
    }
}
