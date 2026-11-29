<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TrainerAttendanceResource;
use App\Models\ClassSession;
use App\Models\TrainerAttendance;
use App\Support\CheckInWindowGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TrainerAttendanceController extends Controller
{
    /**
     * Trainer check-in dirinya pada satu pertemuan.
     * Onsite: foto wajib + GPS. Online: screenshot (tanpa GPS).
     */
    public function checkIn(Request $request, ClassSession $classSession)
    {
        $this->authorize('trainerCheckin', $classSession);
        CheckInWindowGuard::assertWithinWindow($classSession);

        $isOnsite = $classSession->mode === 'onsite';

        $data = $request->validate([
            'status' => ['required', 'in:hadir,terlambat,tidak_hadir'],
            // Enforce safe upload MIME whitelist (PRD 5.3) and reject GPS on online sessions (BR-15).
            'photo' => [$isOnsite ? 'required' : 'nullable', 'file', 'mimes:jpeg,jpg,png', 'max:5120'],
            'latitude' => $isOnsite ? ['required', 'numeric', 'between:-90,90'] : ['prohibited'],
            'longitude' => $isOnsite ? ['required', 'numeric', 'between:-180,180'] : ['prohibited'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $attributes = [
            'check_in_at' => now(),
            'status' => $data['status'],
            'latitude' => $isOnsite ? $data['latitude'] : null,
            'longitude' => $isOnsite ? $data['longitude'] : null,
            'note' => $data['note'] ?? null,
        ];

        // Simpan foto/screenshot baru bila diupload (jangan hapus yang lama tanpa alasan).
        if ($request->hasFile('photo')) {
            $photo = $request->file('photo');
            $attributes['photo_path'] = $photo->storeAs('trainer-attendances', Str::uuid().'.'.$photo->extension(), 'public');
        }

        $attendance = TrainerAttendance::updateOrCreate(
            ['class_session_id' => $classSession->id, 'trainer_id' => $request->user()->id],
            $attributes,
        );

        return (new TrainerAttendanceResource($attendance))->response()->setStatusCode(201);
    }

    public function index(Request $request, ClassSession $classSession)
    {
        $this->authorize('view', $classSession);

        return TrainerAttendanceResource::collection(
            $classSession->trainerAttendances()->with('trainer')->get()
        );
    }
}
