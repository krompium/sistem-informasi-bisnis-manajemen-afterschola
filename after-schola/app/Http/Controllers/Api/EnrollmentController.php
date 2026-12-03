<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreEnrollmentRequest;
use App\Http\Requests\TransferEnrollmentRequest;
use App\Http\Resources\EnrollmentResource;
use App\Models\ClassGroup;
use App\Models\Enrollment;
use App\Models\Registration;
use App\Models\Student;
use App\Models\StudentPortalToken;
use App\Support\AuditLogger;
use App\Support\ScheduleNotifier;
use Illuminate\Validation\ValidationException;
use App\Support\StudentPlacement;
use Illuminate\Http\Request;

/** Penempatan siswa ke kelas (Modul 6b, MGT-32). Permission manage classes di route; scope cabang di FormRequest/query. */
class EnrollmentController extends Controller
{
    private const WITH = ['student:id,name', 'classGroup:id,name'];

    public function index(Request $request)
    {
        $query = Enrollment::visibleTo($request->user())->with(self::WITH)->orderBy('id');

        if ($request->filled('class_group_id')) {
            $query->where('class_group_id', $request->integer('class_group_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        return EnrollmentResource::collection($query->paginate(min($request->integer('per_page', 25), 100)));
    }

    public function store(StoreEnrollmentRequest $request, StudentPlacement $placement, ScheduleNotifier $notifier)
    {
        $enrollment = $placement->place(
            Registration::findOrFail($request->integer('registration_id')),
            ClassGroup::findOrFail($request->integer('class_group_id')),
            $request->input('level_override_reason'),
        );

        $notifier->studentPlaced($enrollment);

        return (new EnrollmentResource($enrollment->load(self::WITH)))->response()->setStatusCode(201);
    }

    /** Move an active student to another class or level while keeping past enrollment history (MGT-32 [v2]). */
    public function transfer(TransferEnrollmentRequest $request, Enrollment $enrollment, StudentPlacement $placement, ScheduleNotifier $notifier)
    {
        $moved = $placement->transfer(
            $enrollment,
            ClassGroup::findOrFail($request->integer('target_class_group_id')),
            $request->string('reason')->toString(),
        );

        $notifier->studentPlaced($moved);

        return (new EnrollmentResource($moved->load(self::WITH)))->response()->setStatusCode(201);
    }

    /** Complete or withdraw an active enrollment so seat capacity is released cleanly. */
    public function complete(Request $request, Enrollment $enrollment)
    {
        $enrollment->load('classGroup', 'student');
        if (! $request->user()->handlesBranch($enrollment->classGroup->branch_id)) {
            abort(404);
        }
        if ($enrollment->status !== 'aktif') {
            throw ValidationException::withMessages(['status' => ['Hanya enrollment aktif yang dapat diselesaikan.']]);
        }

        $data = $request->validate([
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $enrollment->update([
            'status' => 'selesai',
            'end_date' => $data['end_date'] ?? now(config('app.display_timezone'))->toDateString(),
        ]);

        // MF-43: Revoke Student Portal tokens & disable PIN if student has no remaining active classes.
        $stillActive = Enrollment::where('student_id', $enrollment->student_id)
            ->where('status', 'aktif')
            ->exists();
        if (! $stillActive) {
            Student::whereKey($enrollment->student_id)->update(['pin_enabled' => false]);
            StudentPortalToken::where('student_id', $enrollment->student_id)->delete();
        }

        AuditLogger::record(
            $request,
            'enrollment.completed',
            'Enrollment',
            $enrollment->id,
            "Menyelesaikan enrollment {$enrollment->student?->name} di {$enrollment->classGroup?->name}".(! empty($data['reason']) ? ": {$data['reason']}" : ''),
            $enrollment->classGroup->branch_id,
        );

        return new EnrollmentResource($enrollment->fresh()->load(self::WITH));
    }
}
