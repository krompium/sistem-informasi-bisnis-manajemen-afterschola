<?php

namespace App\Support;

use App\Models\SalaryStructure;
use App\Models\TrainerAssignment;
use App\Models\TrainerAttendance;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * 3-tier cascading trainer teaching honor engine:
 * Personal SalaryStructure rate (>0) -> OperationalPolicy default rate -> online multiplier, late deduction & weekend bonus.
 */
class TrainerHonorCalculator
{
    /**
     * @param  Collection<int, TrainerAttendance>  $attendances
     * @param  Collection<string, TrainerAssignment>  $assignmentsByKey
     * @return array{sessions_utama: int, sessions_asisten: int, sessions_pengganti: int, teaching_honor: float}
     */
    public static function calculate(int $trainerUserId, ?SalaryStructure $structure, Collection $attendances, Collection $assignmentsByKey): array
    {
        $policy = OperationalPolicy::current();

        $rateUtama = ($structure && (float) $structure->session_rate_utama > 0)
            ? (float) $structure->session_rate_utama
            : (float) $policy->default_session_rate_utama;
        $rateAsisten = ($structure && (float) $structure->session_rate_asisten > 0)
            ? (float) $structure->session_rate_asisten
            : (float) $policy->default_session_rate_asisten;
        $ratePengganti = ($structure && (float) $structure->session_rate_pengganti > 0)
            ? (float) $structure->session_rate_pengganti
            : (float) $policy->default_session_rate_pengganti;

        $onlineMult = max(0.0, (float) $policy->online_session_rate_multiplier);
        $weekendBonus = max(0.0, (float) $policy->weekend_session_bonus);
        $lateDedPct = min(100.0, max(0.0, (float) $policy->late_checkin_honor_deduction_pct));

        $sUtama = 0;
        $sAsisten = 0;
        $sPengganti = 0;
        $totalHonor = 0.0;

        foreach ($attendances as $ta) {
            $session = $ta->classSession;
            $cgId = $session?->class_group_id;
            $role = 'utama';
            if ($cgId) {
                $assignment = $assignmentsByKey->get($trainerUserId.':'.$cgId) ?? $assignmentsByKey->get($cgId);
                $role = $assignment?->role ?? 'pengganti';
            }

            if ($role === 'utama') {
                $sUtama++;
                $baseRate = $rateUtama;
            } elseif ($role === 'asisten') {
                $sAsisten++;
                $baseRate = $rateAsisten;
            } else {
                $sPengganti++;
                $baseRate = $ratePengganti;
            }

            $sessionPay = $baseRate;
            if ($session && strtolower((string) $session->mode) === 'online') {
                $sessionPay *= $onlineMult;
            }
            if ($ta->status === 'terlambat' && $lateDedPct > 0) {
                $sessionPay *= (1.0 - ($lateDedPct / 100.0));
            }
            if ($session?->date) {
                $carbonDate = $session->date instanceof Carbon ? $session->date : Carbon::parse((string) $session->date);
                if ($carbonDate->isWeekend() && $weekendBonus > 0) {
                    $sessionPay += $weekendBonus;
                }
            }

            $totalHonor += round(max(0.0, $sessionPay), 2);
        }

        return [
            'sessions_utama' => $sUtama,
            'sessions_asisten' => $sAsisten,
            'sessions_pengganti' => $sPengganti,
            'teaching_honor' => round($totalHonor, 2),
        ];
    }
}
