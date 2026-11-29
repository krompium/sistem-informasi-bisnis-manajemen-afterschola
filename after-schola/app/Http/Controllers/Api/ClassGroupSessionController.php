<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveClassSessionRequest;
use App\Http\Requests\StoreRecurringClassSessionsRequest;
use App\Http\Resources\ClassGroupSessionResource;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Support\AuditLogger;
use App\Support\EnrollmentQuotaTracker;
use App\Support\ScheduleNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sesi dan jadwal kelas reguler (Modul 6c, MGT-34/35). Baca: staf per cabang, trainer untuk kelas yang ditugaskan
 * atau sesi yang ia isi sebagai pengganti. Tulis: permission manage schedule di route.
 * Pertemuan sekolah tetap di /sessions (ClassSessionController); keduanya berbagi tabel class_sessions.
 */
class ClassGroupSessionController extends Controller
{
    private const WITH = ['classGroup:id,name', 'classGroup.assignments:id,class_group_id,trainer_id', 'trainer:id,name', 'branchRoom:id,code,name'];

    public function index(Request $request)
    {
        $this->authorize('viewAny', ClassGroup::class);

        $query = ClassSession::visibleToRegular($request->user())
            ->with(self::WITH)->orderBy('date')->orderBy('start_time')->orderBy('id');

        foreach (['class_group_id', 'trainer_id'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->integer($filter));
            }
        }
        if ($request->filled('from')) {
            $query->whereDate('date', '>=', $request->date('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('date', '<=', $request->date('to'));
        }

        return ClassGroupSessionResource::collection($query->paginate(min($request->integer('per_page', 25), 100)));
    }

    public function show(ClassSession $classSession)
    {
        $this->authorize('viewAny', ClassGroup::class);
        $this->authorize('viewRegular', $classSession);

        return new ClassGroupSessionResource($classSession->load(self::WITH));
    }

    public function store(SaveClassSessionRequest $request, ScheduleNotifier $notifier)
    {
        $links = $request->validate([
            'meeting_url' => ['nullable', 'url', 'max:500'],
            'material_url' => ['nullable', 'url', 'max:500'],
        ]);
        $session = ClassSession::create($request->validated() + $links);
        $notifier->sessionScheduled($session);

        return (new ClassGroupSessionResource($session->load(self::WITH)))->response()->setStatusCode(201);
    }

    /** Generate multiple recurring sessions atomically (MGT-34 [v2]). */
    public function storeRecurring(StoreRecurringClassSessionsRequest $request, ScheduleNotifier $notifier)
    {
        $data = $request->validated();
        $dates = $request->targetDates();
        $meetingNo = (int) $data['start_meeting_no'];

        $ids = DB::transaction(function () use ($data, $dates, $meetingNo) {
            $createdIds = [];
            foreach ($dates as $index => $date) {
                $session = ClassSession::create([
                    'class_group_id' => $data['class_group_id'],
                    'trainer_id' => $data['trainer_id'],
                    'date' => $date,
                    'start_time' => $data['start_time'],
                    'end_time' => $data['end_time'],
                    'meeting_no' => $meetingNo + $index,
                    'mode' => $data['mode'],
                    'branch_room_id' => $data['branch_room_id'] ?? null,
                    'note' => $data['note'] ?? null,
                ]);
                $createdIds[] = $session->id;
            }

            return $createdIds;
        });

        $sessions = ClassSession::whereIn('id', $ids)->with(self::WITH)->orderBy('date')->orderBy('meeting_no')->get();
        if ($first = $sessions->first()) {
            $notifier->sessionScheduled($first);
        }

        return ClassGroupSessionResource::collection($sessions)->response()->setStatusCode(201);
    }

    public function update(SaveClassSessionRequest $request, ClassSession $classSession, ScheduleNotifier $notifier)
    {
        if ($classSession->is_locked) {
            throw ValidationException::withMessages(['session' => ['Sesi sudah dikunci dan tidak dapat diubah.']]);
        }

        $links = $request->validate([
            'meeting_url' => ['nullable', 'url', 'max:500'],
            'material_url' => ['nullable', 'url', 'max:500'],
        ]);
        $before = ScheduleNotifier::signature($classSession);
        $classSession->update($request->validated() + $links);
        $notifier->sessionChanged($classSession, $before);

        return new ClassGroupSessionResource($classSession->load(self::WITH));
    }

    // Kunci sesi (Modul 7a): setelah terkunci, jadwal dan absensi siswa tidak dapat diubah.
    public function lock(ClassSession $classSession)
    {
        $this->authorize('lockRegular', $classSession);
        $classSession->update(['is_locked' => true]);
        if ($classSession->class_group_id) {
            EnrollmentQuotaTracker::syncForClassGroup((int) $classSession->class_group_id);
        }

        return new ClassGroupSessionResource($classSession->load(self::WITH));
    }

    public function unlock(Request $request, ClassSession $classSession)
    {
        $this->authorize('unlockRegular', $classSession);
        $classSession->update(['is_locked' => false]);
        if ($classSession->class_group_id) {
            EnrollmentQuotaTracker::syncForClassGroup((int) $classSession->class_group_id);
        }
        AuditLogger::record($request, 'session.unlocked', 'ClassSession', $classSession->id, "Membuka kunci sesi #{$classSession->meeting_no} ({$classSession->classGroup?->name})", $classSession->classGroup?->branch_id);

        return new ClassGroupSessionResource($classSession->load(self::WITH));
    }

    /** Update online meeting & material links for a regular class session (staff or assigned trainer). */
    public function updateLinks(Request $request, ClassSession $classSession)
    {
        $this->authorize('viewRegular', $classSession);
        $data = $request->validate([
            'meeting_url' => ['nullable', 'url', 'max:500'],
            'material_url' => ['nullable', 'url', 'max:500'],
        ]);
        $classSession->update($data);

        return response()->json([
            'data' => [
                'id' => $classSession->id,
                'meeting_url' => $classSession->meeting_url,
                'material_url' => $classSession->material_url,
            ],
        ]);
    }
}
