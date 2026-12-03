<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperationalSetting extends Model
{
    protected $fillable = [
        'default_session_rate_utama', 'default_session_rate_asisten', 'default_session_rate_pengganti',
        'online_session_rate_multiplier', 'weekend_session_bonus', 'late_checkin_honor_deduction_pct',
        'overtime_divisor_hours', 'overtime_multiplier', 'unpaid_leave_workdays_divisor',
        'bpjs_kesehatan_cap', 'bpjs_jp_cap',
        'trainer_checkin_max_hours_after_end', 'default_sessions_quota', 'low_quota_alert_threshold',
        'makeup_credit_notice_hours', 'makeup_credit_expiry_days', 'max_makeup_credits_per_cycle', 'max_trial_reschedules',
        'streak_freeze_on_excused', 'report_grade_sb_min', 'report_grade_bsh_min', 'report_grade_mb_min',
        'trainer_quick_tags_text', 'allow_direct_enrollment', 'sibling_min_children',
        'allow_partial_refund', 'refund_policy_summary', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'default_session_rate_utama' => 'float',
            'default_session_rate_asisten' => 'float',
            'default_session_rate_pengganti' => 'float',
            'online_session_rate_multiplier' => 'float',
            'weekend_session_bonus' => 'float',
            'late_checkin_honor_deduction_pct' => 'float',
            'overtime_divisor_hours' => 'integer',
            'overtime_multiplier' => 'float',
            'unpaid_leave_workdays_divisor' => 'integer',
            'bpjs_kesehatan_cap' => 'float',
            'bpjs_jp_cap' => 'float',
            'trainer_checkin_max_hours_after_end' => 'integer',
            'default_sessions_quota' => 'integer',
            'low_quota_alert_threshold' => 'integer',
            'makeup_credit_notice_hours' => 'integer',
            'makeup_credit_expiry_days' => 'integer',
            'max_makeup_credits_per_cycle' => 'integer',
            'max_trial_reschedules' => 'integer',
            'streak_freeze_on_excused' => 'boolean',
            'report_grade_sb_min' => 'integer',
            'report_grade_bsh_min' => 'integer',
            'report_grade_mb_min' => 'integer',
            'allow_direct_enrollment' => 'boolean',
            'sibling_min_children' => 'integer',
            'allow_partial_refund' => 'boolean',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
