<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\AuditLogger;
use App\Support\OperationalPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Configurable operational logic & 3-tier trainer honor rules (strict per-domain permission checks + AuditLog). */
class OperationalSettingController extends Controller
{
    private const PAYROLL_FIELDS = [
        'default_session_rate_utama', 'default_session_rate_asisten', 'default_session_rate_pengganti',
        'online_session_rate_multiplier', 'weekend_session_bonus', 'late_checkin_honor_deduction_pct',
        'overtime_divisor_hours', 'overtime_multiplier', 'unpaid_leave_workdays_divisor',
        'bpjs_kesehatan_cap', 'bpjs_jp_cap',
    ];

    private const ACADEMIC_FIELDS = [
        'trainer_checkin_max_hours_after_end', 'default_sessions_quota', 'low_quota_alert_threshold',
        'makeup_credit_notice_hours', 'makeup_credit_expiry_days', 'max_makeup_credits_per_cycle', 'max_trial_reschedules',
        'streak_freeze_on_excused', 'report_grade_sb_min', 'report_grade_bsh_min', 'report_grade_mb_min',
        'trainer_quick_tags_text',
    ];

    private const COMMERCE_FIELDS = [
        'allow_direct_enrollment', 'sibling_min_children', 'allow_partial_refund', 'refund_policy_summary',
    ];

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasAnyRole(['management', 'hr', 'finance', 'trainer'])) {
            abort(403);
        }

        $setting = OperationalPolicy::current();

        return response()->json([
            'data' => [
                ...$setting->toArray(),
                'trainer_quick_tags' => OperationalPolicy::trainerQuickTags(),
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'default_session_rate_utama' => ['sometimes', 'numeric', 'min:0', 'max:99999999'],
            'default_session_rate_asisten' => ['sometimes', 'numeric', 'min:0', 'max:99999999'],
            'default_session_rate_pengganti' => ['sometimes', 'numeric', 'min:0', 'max:99999999'],
            'online_session_rate_multiplier' => ['sometimes', 'numeric', 'min:0', 'max:5'],
            'weekend_session_bonus' => ['sometimes', 'numeric', 'min:0', 'max:99999999'],
            'late_checkin_honor_deduction_pct' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'overtime_divisor_hours' => ['sometimes', 'integer', 'min:1', 'max:500'],
            'overtime_multiplier' => ['sometimes', 'numeric', 'min:0.5', 'max:5'],
            'unpaid_leave_workdays_divisor' => ['sometimes', 'integer', 'min:1', 'max:31'],
            'bpjs_kesehatan_cap' => ['sometimes', 'numeric', 'min:100000', 'max:999999999'],
            'bpjs_jp_cap' => ['sometimes', 'numeric', 'min:100000', 'max:999999999'],
            'trainer_checkin_max_hours_after_end' => ['sometimes', 'integer', 'min:1', 'max:72'],
            'default_sessions_quota' => ['sometimes', 'integer', 'min:1', 'max:200'],
            'low_quota_alert_threshold' => ['sometimes', 'integer', 'min:0', 'max:20'],
            'makeup_credit_notice_hours' => ['sometimes', 'integer', 'min:0', 'max:72'],
            'makeup_credit_expiry_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'max_makeup_credits_per_cycle' => ['sometimes', 'integer', 'min:0', 'max:20'],
            'max_trial_reschedules' => ['sometimes', 'integer', 'min:0', 'max:10'],
            'streak_freeze_on_excused' => ['sometimes', 'boolean'],
            'report_grade_sb_min' => ['sometimes', 'integer', 'min:50', 'max:100'],
            'report_grade_bsh_min' => ['sometimes', 'integer', 'min:30', 'max:99'],
            'report_grade_mb_min' => ['sometimes', 'integer', 'min:1', 'max:98'],
            'trainer_quick_tags_text' => ['sometimes', 'nullable', 'string', 'max:3000'],
            'allow_direct_enrollment' => ['sometimes', 'boolean'],
            'sibling_min_children' => ['sometimes', 'integer', 'min:1', 'max:10'],
            'allow_partial_refund' => ['sometimes', 'boolean'],
            'refund_policy_summary' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $touched = array_keys($data);
        if (array_intersect($touched, self::PAYROLL_FIELDS) !== [] && ! $user->can('manage payroll')) {
            abort(403, 'Hanya HR/Payroll yang dapat mengubah aturan honor & payroll.');
        }
        if (array_intersect($touched, self::ACADEMIC_FIELDS) !== [] && ! $user->canAny(['manage classes', 'review reports', 'manage programs'])) {
            abort(403, 'Anda tidak berwenang mengubah aturan akademik & absensi.');
        }
        if (array_intersect($touched, self::COMMERCE_FIELDS) !== [] && ! $user->canAny(['manage invoices', 'manage programs'])) {
            abort(403, 'Anda tidak berwenang mengubah aturan pendaftaran & refund.');
        }

        $setting = OperationalPolicy::current();
        $data['updated_by'] = $user->id;
        $setting->update($data);

        AuditLogger::record(
            $request,
            'operational_settings.updated',
            'OperationalSetting',
            $setting->id,
            'Memperbarui pengaturan logika operasional: '.implode(', ', $touched)
        );

        $fresh = $setting->fresh();

        return response()->json([
            'data' => [
                ...$fresh->toArray(),
                'trainer_quick_tags' => OperationalPolicy::trainerQuickTags(),
            ],
        ]);
    }
}
