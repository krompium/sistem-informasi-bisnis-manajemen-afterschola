<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\BranchRoom;
use App\Models\Department;
use App\Models\EmployeeProfile;
use App\Models\EmploymentContract;
use App\Models\JobPosition;
use App\Models\KpiTemplate;
use App\Models\LeaveType;
use App\Models\Voucher;
use App\Models\WorkShift;
use Illuminate\Support\Str;

/**
 * Centralized collision-safe code generator for all After Schola entities.
 * Ensures users never have to invent unique codes manually unless Management overrides them.
 */
class CodeGenerator
{
    /** Generate a 2-10 char uppercase alphanumeric branch code from its name (e.g. "Cabang Bekasi" -> "BEK"). */
    public static function branch(string $name): string
    {
        $clean = preg_replace('/\b(cabang|branch|unit|after\s*schola)\b/i', '', $name) ?? $name;
        $letters = Str::upper(preg_replace('/[^A-Za-z0-9]/', '', $clean) ?? '');
        $base = substr($letters !== '' ? $letters : 'CBG', 0, 4);
        if (strlen($base) < 2) {
            $base = str_pad($base, 2, 'X');
        }

        $candidate = $base;
        $seq = 2;
        while (Branch::where('code', $candidate)->exists()) {
            $suffix = (string) $seq;
            $candidate = substr($base, 0, max(2, 10 - strlen($suffix))).$suffix;
            $seq++;
        }

        return $candidate;
    }

    /** Generate a unique room code per branch (e.g. "RM-BDG-01"). */
    public static function branchRoom(int $branchId, string $name = ''): string
    {
        $branchCode = Str::upper((string) (Branch::whereKey($branchId)->value('code') ?? 'CBG'));
        $prefix = 'RM-'.substr(preg_replace('/[^A-Z0-9]/', '', $branchCode) ?: 'CBG', 0, 5);
        $seq = BranchRoom::where('branch_id', $branchId)->count() + 1;

        do {
            $candidate = $prefix.'-'.str_pad((string) $seq, 2, '0', STR_PAD_LEFT);
            $seq++;
        } while (BranchRoom::where('branch_id', $branchId)->where('code', $candidate)->exists());

        return $candidate;
    }

    /** Generate a unique promotional voucher code (e.g. "PROMO-7K4M2"). */
    public static function voucher(?string $name = null): string
    {
        $word = Str::upper(preg_replace('/[^A-Za-z0-9]/', '', (string) $name) ?? '');
        $prefix = substr($word !== '' ? $word : 'PROMO', 0, 6);
        if (strlen($prefix) < 3) {
            $prefix = 'PROMO';
        }

        do {
            $candidate = $prefix.'-'.Str::upper(Str::random(4));
        } while (Voucher::where('code', $candidate)->exists());

        return $candidate;
    }

    /** Generate a unique employee code / NIP (e.g. "EMP-BDG-0001"). */
    public static function employee(?int $branchId = null): string
    {
        $branchCode = $branchId
            ? Str::upper((string) (Branch::whereKey($branchId)->value('code') ?? 'HQ'))
            : 'HQ';
        $prefix = 'EMP-'.substr(preg_replace('/[^A-Z0-9]/', '', $branchCode) ?: 'HQ', 0, 5);
        $seq = EmployeeProfile::count() + 1;

        do {
            $candidate = $prefix.'-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $seq++;
        } while (EmployeeProfile::where('employee_code', $candidate)->exists());

        return $candidate;
    }

    /** Generate a unique employment contract number (e.g. "PKWT/BDG/2026/001"). */
    public static function contract(string $contractType, ?int $branchId = null): string
    {
        $typeCode = match (strtolower($contractType)) {
            'pkwtt' => 'PKWTT',
            'mitra_trainer' => 'MITRA',
            'addendum' => 'ADD',
            default => 'PKWT',
        };
        $branchCode = $branchId
            ? Str::upper((string) (Branch::whereKey($branchId)->value('code') ?? 'HQ'))
            : 'HQ';
        $year = now(config('app.display_timezone', 'Asia/Jakarta'))->format('Y');
        $prefix = "{$typeCode}/{$branchCode}/{$year}/";
        $seq = EmploymentContract::count() + 1;

        do {
            $candidate = $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            $seq++;
        } while (EmploymentContract::where('contract_number', $candidate)->exists());

        return $candidate;
    }

    /** Generate a unique KPI template code (e.g. "KPI-001"). */
    public static function kpiTemplate(string $name = ''): string
    {
        $seq = KpiTemplate::count() + 1;
        do {
            $candidate = 'KPI-'.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            $seq++;
        } while (KpiTemplate::where('code', $candidate)->exists());

        return $candidate;
    }

    /** Generate a unique department code (e.g. "DEP-01"). */
    public static function department(string $name = ''): string
    {
        $letters = Str::upper(preg_replace('/[^A-Za-z]/', '', $name) ?? '');
        $prefix = substr($letters !== '' ? $letters : 'DEP', 0, 4);
        $candidate = $prefix;
        $seq = 2;
        while (Department::where('code', $candidate)->exists()) {
            $candidate = substr($prefix, 0, 3).$seq;
            $seq++;
        }

        return $candidate;
    }

    /** Generate a unique job position code (e.g. "POS-001"). */
    public static function jobPosition(string $title = ''): string
    {
        $seq = JobPosition::count() + 1;
        do {
            $candidate = 'POS-'.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            $seq++;
        } while (JobPosition::where('code', $candidate)->exists());

        return $candidate;
    }

    /** Generate a unique work shift code (e.g. "SHF-01"). */
    public static function workShift(string $name = ''): string
    {
        $seq = WorkShift::count() + 1;
        do {
            $candidate = 'SHF-'.str_pad((string) $seq, 2, '0', STR_PAD_LEFT);
            $seq++;
        } while (WorkShift::where('code', $candidate)->exists());

        return $candidate;
    }

    /** Generate a unique leave type code (e.g. "LV-01"). */
    public static function leaveType(string $name = ''): string
    {
        $seq = LeaveType::count() + 1;
        do {
            $candidate = 'LV-'.str_pad((string) $seq, 2, '0', STR_PAD_LEFT);
            $seq++;
        } while (LeaveType::where('code', $candidate)->exists());

        return $candidate;
    }
}
