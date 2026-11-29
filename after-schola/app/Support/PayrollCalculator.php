<?php

namespace App\Support;

/**
 * Indonesian Payroll Engine compliant with:
 * - PP 58/2023 & PMK 168/2023: Monthly PPh 21 TER (Categories A, B, C) & Bukan Pegawai (50% x Pasal 17 UU HPP)
 * - BPJS Kesehatan (4% company / 1% employee, wage cap Rp12.000.000)
 * - BPJS Ketenagakerjaan 2026 (JHT 3.7%/2%, JP 2%/1% cap Rp11.086.300 per Mar 2026, JKK 0.24%+, JKM 0.30%)
 */
class PayrollCalculator
{
    public const BPJS_KESEHATAN_CAP = 12_000_000.0;

    /** Annual PTKP thresholds (UU HPP / PMK 168/2023) for December PPh 21 reconciliation. */
    public const PTKP_ANNUAL = [
        'TK/0' => 54_000_000.0, 'TK/1' => 58_500_000.0, 'TK/2' => 63_000_000.0, 'TK/3' => 67_500_000.0,
        'K/0' => 58_500_000.0, 'K/1' => 63_000_000.0, 'K/2' => 67_500_000.0, 'K/3' => 72_000_000.0,
    ];

    // Surat BPJS Ketenagakerjaan No. B/1226/022026 (effective March 1, 2026).
    public const BPJS_JP_CAP_2026 = 11_086_300.0;

    /** @var array<int, array{0: float, 1: float}> [upper_bound_inclusive, rate_percent] */
    private const TER_A = [
        [5_400_000, 0.00], [5_650_000, 0.25], [5_950_000, 0.50], [6_300_000, 0.75],
        [6_750_000, 1.00], [7_500_000, 1.25], [8_550_000, 1.50], [9_650_000, 1.75],
        [10_050_000, 2.00], [10_350_000, 2.25], [10_700_000, 2.50], [11_050_000, 3.00],
        [11_600_000, 3.50], [12_500_000, 4.00], [13_750_000, 5.00], [15_100_000, 6.00],
        [16_950_000, 7.00], [19_750_000, 8.00], [24_150_000, 9.00], [26_450_000, 10.00],
        [28_000_000, 11.00], [30_050_000, 12.00], [32_400_000, 13.00], [35_400_000, 14.00],
        [39_100_000, 15.00], [43_850_000, 16.00], [47_800_000, 17.00], [51_400_000, 18.00],
        [56_300_000, 19.00], [62_200_000, 20.00], [68_600_000, 21.00], [77_500_000, 22.00],
        [89_000_000, 23.00], [103_000_000, 24.00], [125_000_000, 25.00], [157_000_000, 26.00],
        [206_000_000, 27.00], [337_000_000, 28.00], [454_000_000, 29.00], [550_000_000, 30.00],
        [695_000_000, 31.00], [910_000_000, 32.00], [1_400_000_000, 33.00], [INF, 34.00],
    ];

    /** @var array<int, array{0: float, 1: float}> */
    private const TER_B = [
        [6_200_000, 0.00], [6_500_000, 0.25], [6_850_000, 0.50], [7_300_000, 0.75],
        [9_200_000, 1.00], [10_750_000, 1.50], [11_250_000, 2.00], [11_600_000, 2.50],
        [12_600_000, 3.00], [13_600_000, 4.00], [14_950_000, 5.00], [16_400_000, 6.00],
        [18_450_000, 7.00], [21_850_000, 8.00], [26_000_000, 9.00], [27_700_000, 10.00],
        [29_350_000, 11.00], [31_450_000, 12.00], [33_950_000, 13.00], [37_100_000, 14.00],
        [41_100_000, 15.00], [45_800_000, 16.00], [49_500_000, 17.00], [53_800_000, 18.00],
        [58_500_000, 19.00], [64_000_000, 20.00], [71_000_000, 21.00], [80_000_000, 22.00],
        [93_000_000, 23.00], [109_000_000, 24.00], [129_000_000, 25.00], [163_000_000, 26.00],
        [211_000_000, 27.00], [374_000_000, 28.00], [459_000_000, 29.00], [555_000_000, 30.00],
        [704_000_000, 31.00], [957_000_000, 32.00], [1_405_000_000, 33.00], [INF, 34.00],
    ];

    /** @var array<int, array{0: float, 1: float}> */
    private const TER_C = [
        [6_600_000, 0.00], [6_950_000, 0.25], [7_350_000, 0.50], [7_800_000, 0.75],
        [8_850_000, 1.00], [9_800_000, 1.25], [10_950_000, 1.50], [11_200_000, 1.75],
        [12_050_000, 2.00], [12_950_000, 3.00], [14_150_000, 4.00], [15_550_000, 5.00],
        [17_050_000, 6.00], [19_500_000, 7.00], [22_700_000, 8.00], [26_600_000, 9.00],
        [28_100_000, 10.00], [30_100_000, 11.00], [32_600_000, 12.00], [35_400_000, 13.00],
        [38_900_000, 14.00], [43_000_000, 15.00], [47_400_000, 16.00], [51_200_000, 17.00],
        [55_800_000, 18.00], [60_400_000, 19.00], [66_700_000, 20.00], [74_500_000, 21.00],
        [83_200_000, 22.00], [95_600_000, 23.00], [110_000_000, 24.00], [134_000_000, 25.00],
        [169_000_000, 26.00], [221_000_000, 27.00], [390_000_000, 28.00], [463_000_000, 29.00],
        [561_000_000, 30.00], [709_000_000, 31.00], [965_000_000, 32.00], [1_419_000_000, 33.00],
        [INF, 34.00],
    ];

    public static function terCategoryFor(string $ptkpStatus): string
    {
        return match (strtoupper(trim($ptkpStatus))) {
            'TK/2', 'TK/3', 'K/1', 'K/2' => 'TER B',
            'K/3' => 'TER C',
            default => 'TER A',
        };
    }

    public static function lookupTerRate(string $category, float $taxableGross): float
    {
        if ($taxableGross <= 0) {
            return 0.0;
        }
        $table = match ($category) {
            'TER B' => self::TER_B,
            'TER C' => self::TER_C,
            default => self::TER_A,
        };
        foreach ($table as [$upper, $rate]) {
            if ($taxableGross <= $upper) {
                return $rate;
            }
        }

        return 34.0;
    }

    /** Progressive Pasal 17 UU HPP tax on DPP (used for Mitra Trainer / Bukan Pegawai: DPP = 50% x gross). */
    public static function calculatePasal17(float $dpp): float
    {
        if ($dpp <= 0) {
            return 0.0;
        }
        $brackets = [
            [60_000_000, 0.05],
            [250_000_000, 0.15],
            [500_000_000, 0.25],
            [5_000_000_000, 0.30],
            [INF, 0.35],
        ];
        $remaining = $dpp;
        $prev = 0.0;
        $tax = 0.0;
        foreach ($brackets as [$limit, $rate]) {
            $span = is_infinite($limit) ? $remaining : min($remaining, $limit - $prev);
            if ($span <= 0) {
                break;
            }
            $tax += $span * $rate;
            $remaining -= $span;
            $prev = $limit;
        }

        return round($tax, 0);
    }

    /**
     * Calculate full monthly payroll breakdown for one employee.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, float|string>
     */
    public static function calculate(array $input): array
    {
        $employmentType = (string) ($input['employment_type'] ?? 'pkwt');
        $ptkpStatus = (string) ($input['ptkp_status'] ?? 'TK/0');
        $baseSalary = max(0.0, (float) ($input['base_salary'] ?? 0));
        $fixedAllowance = max(0.0, (float) ($input['fixed_allowance'] ?? 0));
        $variableAllowance = max(0.0, (float) ($input['variable_allowance'] ?? 0));
        $teachingHonor = max(0.0, (float) ($input['teaching_honor'] ?? 0));
        $overtimePay = max(0.0, (float) ($input['overtime_pay'] ?? 0));
        $bonusAmount = max(0.0, (float) ($input['bonus_amount'] ?? 0));
        $reimbursementTotal = max(0.0, (float) ($input['reimbursement_total'] ?? 0));
        $otherDeductions = max(0.0, (float) ($input['other_deductions'] ?? 0));

        $isMitra = $employmentType === 'mitra_trainer';
        $bpjsKesEnrolled = ! $isMitra && (bool) ($input['bpjs_kesehatan_enrolled'] ?? false);
        $bpjsTkEnrolled = ! $isMitra && (bool) ($input['bpjs_tk_enrolled'] ?? false);
        $jkkRate = max(0.0, (float) ($input['jkk_rate_percent'] ?? 0.24));

        // BPJS wage base = base salary + fixed allowances (not overtime/variable/reimbursement).
        $fixedWageBase = $baseSalary + $fixedAllowance;

        $bpjsKesBase = $bpjsKesEnrolled ? min($fixedWageBase, self::BPJS_KESEHATAN_CAP) : 0.0;
        $bpjsKesEmp = round($bpjsKesBase * 0.01, 0);
        $bpjsKesComp = round($bpjsKesBase * 0.04, 0);

        $bpjsJhtEmp = $bpjsTkEnrolled ? round($fixedWageBase * 0.02, 0) : 0.0;
        $bpjsJhtComp = $bpjsTkEnrolled ? round($fixedWageBase * 0.037, 0) : 0.0;
        $bpjsJpBase = $bpjsTkEnrolled ? min($fixedWageBase, self::BPJS_JP_CAP_2026) : 0.0;
        $bpjsJpEmp = round($bpjsJpBase * 0.01, 0);
        $bpjsJpComp = round($bpjsJpBase * 0.02, 0);
        $bpjsJkkComp = $bpjsTkEnrolled ? round($fixedWageBase * ($jkkRate / 100), 0) : 0.0;
        $bpjsJkmComp = $bpjsTkEnrolled ? round($fixedWageBase * 0.003, 0) : 0.0;

        // Cash earnings excluding non-taxable expense reimbursements.
        $cashEarnings = round($baseSalary + $fixedAllowance + $variableAllowance + $teachingHonor + $overtimePay + $bonusAmount, 2);
        $grossIncome = round($cashEarnings + $reimbursementTotal, 2);

        if ($isMitra) {
            $terCategory = 'BUKAN PEGAWAI';
            $taxableGross = $cashEarnings;
            $dpp = round($taxableGross * 0.50, 0);
            $pph21 = self::calculatePasal17($dpp);
            $terRate = $taxableGross > 0 ? round(($pph21 / $taxableGross) * 100, 2) : 0.0;
        } else {
            $terCategory = self::terCategoryFor($ptkpStatus);
            // Employer BPJS Kesehatan (4%), JKK, and JKM are taxable benefits per PMK 168/2023.
            $taxableGross = round($cashEarnings + $bpjsKesComp + $bpjsJkkComp + $bpjsJkmComp, 2);
            $terRate = self::lookupTerRate($terCategory, $taxableGross);
            $pph21 = round($taxableGross * ($terRate / 100), 0);
        }

        $totalDeductions = round($bpjsKesEmp + $bpjsJhtEmp + $bpjsJpEmp + $pph21 + $otherDeductions, 2);
        $netSalary = max(0.0, round($grossIncome - $totalDeductions, 2));

        return [
            'ter_category' => $terCategory,
            'ter_rate_percent' => $terRate,
            'taxable_gross' => $taxableGross,
            'gross_income' => $grossIncome,
            'bpjs_kesehatan_employee' => $bpjsKesEmp,
            'bpjs_kesehatan_company' => $bpjsKesComp,
            'bpjs_jht_employee' => $bpjsJhtEmp,
            'bpjs_jht_company' => $bpjsJhtComp,
            'bpjs_jp_employee' => $bpjsJpEmp,
            'bpjs_jp_company' => $bpjsJpComp,
            'bpjs_jkk_company' => $bpjsJkkComp,
            'bpjs_jkm_company' => $bpjsJkmComp,
            'pph21_amount' => $pph21,
            'total_deductions' => $totalDeductions,
            'net_salary' => $netSalary,
        ];
    }

    /**
     * Prorate monthly fixed wages when an employee joins after period start or leaves before period end.
     *
     * @return array{ratio: float, active_days: int, total_days: int, is_prorated: bool}
     */
    public static function prorateFactor(string $joinDate, ?string $endDate, string $periodStart, string $periodEnd): array
    {
        $pStart = \Carbon\Carbon::parse($periodStart)->startOfDay();
        $pEnd = \Carbon\Carbon::parse($periodEnd)->startOfDay();
        $totalDays = (int) ($pStart->diffInDays($pEnd) + 1);

        $jDate = \Carbon\Carbon::parse($joinDate)->startOfDay();
        $eDate = $endDate ? \Carbon\Carbon::parse($endDate)->startOfDay() : null;

        $effStart = $jDate->gt($pStart) ? $jDate : $pStart;
        $effEnd = ($eDate && $eDate->lt($pEnd)) ? $eDate : $pEnd;

        if ($effEnd->lt($effStart)) {
            return ['ratio' => 0.0, 'active_days' => 0, 'total_days' => $totalDays, 'is_prorated' => true];
        }

        $activeDays = (int) ($effStart->diffInDays($effEnd) + 1);
        $isProrated = $activeDays < $totalDays;
        $ratio = $isProrated ? round($activeDays / max(1, $totalDays), 6) : 1.0;

        return ['ratio' => $ratio, 'active_days' => $activeDays, 'total_days' => $totalDays, 'is_prorated' => $isProrated];
    }

    /** Permenaker No. 6/2016 THR Pro-rata: >=12 mos = 1x fixed wage; 1..11 mos = (months/12) x fixed wage; <1 mo = 0. */
    public static function calculateThrProrata(float $baseSalary, float $fixedAllowance, string $joinDate, string $referenceDate): float
    {
        $fixedWage = max(0.0, $baseSalary + $fixedAllowance);
        if ($fixedWage <= 0) {
            return 0.0;
        }
        $join = \Carbon\Carbon::parse($joinDate)->startOfDay();
        $ref = \Carbon\Carbon::parse($referenceDate)->startOfDay();
        if ($ref->lt($join)) {
            return 0.0;
        }
        $fullMonths = (int) floor($join->diffInMonths($ref));
        if ($fullMonths < 1) {
            return 0.0;
        }
        if ($fullMonths >= 12) {
            return round($fixedWage, 0);
        }

        return round(($fullMonths / 12.0) * $fixedWage, 0);
    }

    /**
     * PMK 168/2023 December PPh 21 Annual Reconciliation for permanent/contract employees.
     *
     * @return array{annual_pph21: float, december_pph21: float, biaya_jabatan: float, pkp: float}
     */
    public static function calculateDecemberReconciliation(
        float $annualTaxableGross,
        float $annualJhtJpEmployee,
        float $ytdPph21Paid,
        string $ptkpStatus,
        int $monthsWorked = 12,
    ): array {
        $months = max(1, min(12, $monthsWorked));
        $biayaJabatan = min(round($annualTaxableGross * 0.05, 0), 500_000.0 * $months);
        $netAnnual = max(0.0, $annualTaxableGross - $biayaJabatan - max(0.0, $annualJhtJpEmployee));
        $ptkp = self::PTKP_ANNUAL[strtoupper(trim($ptkpStatus))] ?? 54_000_000.0;
        $rawPkp = max(0.0, $netAnnual - $ptkp);
        // PKP is rounded down to the nearest Rp1.000 per UU PPh.
        $pkp = floor($rawPkp / 1000.0) * 1000.0;
        $annualPph21 = self::calculatePasal17($pkp);
        $decemberPph21 = max(0.0, round($annualPph21 - max(0.0, $ytdPph21Paid), 0));

        return [
            'annual_pph21' => $annualPph21,
            'december_pph21' => $decemberPph21,
            'biaya_jabatan' => $biayaJabatan,
            'pkp' => $pkp,
        ];
    }
}
