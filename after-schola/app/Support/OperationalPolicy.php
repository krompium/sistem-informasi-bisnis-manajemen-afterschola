<?php

namespace App\Support;

use App\Models\OperationalSetting;
use Illuminate\Support\Facades\Schema;

/** Centralized accessor for configurable AfterSchola operational, academic, commerce & payroll logic. */
class OperationalPolicy
{
    public const DEFAULT_QUICK_TAGS = [
        'Fokus sangat baik selama sesi.',
        'Aktif bertanya dan antusias berdiskusi.',
        'Berhasil menyelesaikan latihan mandiri.',
        'Kerja sama tim sangat baik.',
        'Perlu latihan tambahan di rumah.',
    ];

    public static function current(): OperationalSetting
    {
        if (! Schema::hasTable('operational_settings')) {
            return new OperationalSetting(self::defaults());
        }

        $existing = OperationalSetting::query()->first();
        if ($existing) {
            return $existing;
        }

        return OperationalSetting::create(self::defaults());
    }

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'default_session_rate_utama' => 0.0,
            'default_session_rate_asisten' => 0.0,
            'default_session_rate_pengganti' => 0.0,
            'online_session_rate_multiplier' => 1.0,
            'weekend_session_bonus' => 0.0,
            'late_checkin_honor_deduction_pct' => 0.0,
            'overtime_divisor_hours' => 173,
            'overtime_multiplier' => 1.5,
            'unpaid_leave_workdays_divisor' => 22,
            'bpjs_kesehatan_cap' => 12_000_000.0,
            'bpjs_jp_cap' => 11_086_300.0,
            'trainer_checkin_max_hours_after_end' => (int) config('app.trainer_checkin_max_hours_after_end', 4),
            'default_sessions_quota' => 8,
            'low_quota_alert_threshold' => 1,
            'makeup_credit_notice_hours' => 4,
            'makeup_credit_expiry_days' => 60,
            'max_makeup_credits_per_cycle' => 2,
            'max_trial_reschedules' => 2,
            'streak_freeze_on_excused' => true,
            'report_grade_sb_min' => 90,
            'report_grade_bsh_min' => 75,
            'report_grade_mb_min' => 60,
            'trainer_quick_tags_text' => implode("\n", self::DEFAULT_QUICK_TAGS),
            'allow_direct_enrollment' => true,
            'sibling_min_children' => 2,
            'allow_partial_refund' => true,
            'refund_policy_summary' => 'Pengembalian dana (refund) dapat diajukan sebelum pertemuan pertama dimulai atau sesuai persetujuan Keuangan.',
        ];
    }

    /** @return array<int, string> */
    public static function trainerQuickTags(): array
    {
        $raw = (string) (self::current()->trainer_quick_tags_text ?? '');
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $raw) ?: [])));

        return $lines !== [] ? $lines : self::DEFAULT_QUICK_TAGS;
    }

    /** @return array{code: string, label: string} */
    public static function reportPredicate(float $pct): array
    {
        $p = self::current();
        if ($pct >= (int) $p->report_grade_sb_min) {
            return ['code' => 'SB', 'label' => 'Sangat Berkembang'];
        }
        if ($pct >= (int) $p->report_grade_bsh_min) {
            return ['code' => 'BSH', 'label' => 'Berkembang Sesuai Harapan'];
        }
        if ($pct >= (int) $p->report_grade_mb_min) {
            return ['code' => 'MB', 'label' => 'Mulai Berkembang'];
        }

        return ['code' => 'PP', 'label' => 'Perlu Pendampingan'];
    }

    public static function bpjsKesehatanCap(): float { return max(1.0, (float) self::current()->bpjs_kesehatan_cap); }
    public static function bpjsJpCap(): float { return max(1.0, (float) self::current()->bpjs_jp_cap); }
    public static function overtimeDivisorHours(): int { return max(1, (int) self::current()->overtime_divisor_hours); }
    public static function overtimeMultiplier(): float { return max(0.5, (float) self::current()->overtime_multiplier); }
    public static function unpaidLeaveWorkdaysDivisor(): int { return max(1, (int) self::current()->unpaid_leave_workdays_divisor); }
    public static function trainerCheckinMaxHours(): int { return max(1, (int) self::current()->trainer_checkin_max_hours_after_end); }
    public static function defaultSessionsQuota(): int { return max(1, (int) self::current()->default_sessions_quota); }
    public static function lowQuotaAlertThreshold(): int { return max(0, (int) self::current()->low_quota_alert_threshold); }
    public static function makeupCreditNoticeHours(): int { return max(0, (int) self::current()->makeup_credit_notice_hours); }
    public static function makeupCreditExpiryDays(): int { return max(1, (int) self::current()->makeup_credit_expiry_days); }
    public static function maxMakeupCreditsPerCycle(): int { return max(0, (int) (self::current()->max_makeup_credits_per_cycle ?? 2)); }
    public static function maxTrialReschedules(): int { return max(0, (int) self::current()->max_trial_reschedules); }
    public static function streakFreezeOnExcused(): bool { return (bool) self::current()->streak_freeze_on_excused; }
    public static function allowDirectEnrollment(): bool { return (bool) self::current()->allow_direct_enrollment; }
    public static function siblingMinChildren(): int { return max(1, (int) self::current()->sibling_min_children); }
    public static function allowPartialRefund(): bool { return (bool) self::current()->allow_partial_refund; }
}
