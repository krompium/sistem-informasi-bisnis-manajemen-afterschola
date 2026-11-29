<?php

namespace App\Console\Commands;

use App\Models\EmploymentContract;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/** Daily HR reminder for PKWT/Mitra contracts expiring within 30 days. */
class NotifyExpiringContractsCommand extends Command
{
    protected $signature = 'hr:notify-expiring-contracts {--days=30 : Lookahead window in days}';

    protected $description = 'Log and notify HR about active employment contracts expiring within N days';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $contracts = EmploymentContract::expiringWithin($days)
            ->with(['employeeProfile.user:id,name', 'employeeProfile.branch:id,name'])
            ->orderBy('end_date')
            ->get();

        foreach ($contracts as $c) {
            Log::info('Kontrak karyawan akan berakhir.', [
                'contract_number' => $c->contract_number,
                'employee' => $c->employeeProfile?->user?->name,
                'branch' => $c->employeeProfile?->branch?->name,
                'end_date' => $c->end_date?->toDateString(),
            ]);
        }

        $this->info("Ditemukan {$contracts->count()} kontrak aktif berakhir dalam {$days} hari.");

        return self::SUCCESS;
    }
}
