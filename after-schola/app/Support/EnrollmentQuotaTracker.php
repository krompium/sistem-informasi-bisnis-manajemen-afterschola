<?php

namespace App\Support;

use App\Models\ClassSession;
use App\Models\Enrollment;

/** Idempotently syncs enrollment sessions_used from locked sessions & dispatches configurable low-quota alerts. */
class EnrollmentQuotaTracker
{
    public static function syncForClassGroup(int $classGroupId): void
    {
        $enrollments = Enrollment::where('class_group_id', $classGroupId)
            ->where('status', 'aktif')
            ->with(['student.parent', 'classGroup.program', 'classGroup.branch'])
            ->get();

        if ($enrollments->isEmpty()) {
            return;
        }

        $lockedDates = ClassSession::where('class_group_id', $classGroupId)
            ->where('is_locked', true)
            ->pluck('date')
            ->map(fn ($d) => $d->toDateString())
            ->all();

        $notifier = app(ParentNotifier::class);
        $whatsapp = app(QontakWhatsAppService::class);
        $alertThreshold = OperationalPolicy::lowQuotaAlertThreshold();
        $fallbackQuota = OperationalPolicy::defaultSessionsQuota();

        foreach ($enrollments as $enrollment) {
            $start = $enrollment->start_date->toDateString();
            $used = count(array_filter($lockedDates, fn (string $d) => $d >= $start));
            $quota = $enrollment->sessions_quota ?? $enrollment->classGroup?->program?->sessions_quota ?? $fallbackQuota;

            $updates = ['sessions_used' => $used];
            if ($enrollment->sessions_quota === null && $quota !== null) {
                $updates['sessions_quota'] = $quota;
            }

            $shouldAlert = $quota !== null && $quota > 0 && ($quota - $used) <= $alertThreshold && $enrollment->quota_alerted_at === null;
            if ($shouldAlert) {
                $updates['quota_alerted_at'] = now();
            }

            $enrollment->update($updates);

            if ($shouldAlert) {
                $parent = $enrollment->student?->parent;
                $remaining = max(0, $quota - $used);
                $studentName = $enrollment->student?->name ?? 'Ananda';
                $progName = $enrollment->classGroup?->program?->name ?? 'kelas';
                $msg = "Kuota pertemuan {$studentName} pada {$progName} tersisa {$remaining} sesi ({$used}/{$quota}). Segera ajukan perpanjangan di Portal Orang Tua agar belajar tidak terputus.";
                try {
                    $notifier->notify($parent, 'quota_low', 'Sisa kuota pertemuan hampir habis', $msg, ['enrollment_id' => $enrollment->id]);
                    if ($parent?->phone) {
                        $whatsapp->send($parent->phone, $parent->name, 'quota_low', $msg, $enrollment->classGroup?->branch_id, $parent);
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }
    }
}
