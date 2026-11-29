<?php

namespace App\Http\Requests;

use App\Models\BranchRoom;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Holiday;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Generate recurring regular sessions with trainer clash, room clash, and national holiday auto-skip. */
class StoreRecurringClassSessionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($group = ClassGroup::find($this->input('class_group_id'))) {
            Gate::authorize('view', $group);
        }

        return true;
    }

    public function rules(): array
    {
        $group = ClassGroup::find($this->input('class_group_id'));
        $isOnline = $this->input('mode') === 'online';

        return [
            'class_group_id' => ['bail', 'required', 'integer', Rule::exists('class_groups', 'id')->where('is_active', true)],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'start_meeting_no' => ['required', 'integer', 'min:1', 'max:200'],
            'count' => ['required', 'integer', 'min:2', 'max:24'],
            'interval_days' => ['nullable', 'integer', 'min:1', 'max:30'],
            'skip_holidays' => ['sometimes', 'boolean'],
            'mode' => ['required', Rule::in(['onsite', 'online'])],
            'branch_room_id' => $isOnline ? ['prohibited'] : ['nullable', 'integer', function (string $attr, mixed $value, \Closure $fail) use ($group) {
                $room = BranchRoom::where('is_active', true)->find($value);
                if (! $room) {
                    $fail('Ruangan tidak ditemukan atau nonaktif.');
                } elseif ($group && (int) $room->branch_id !== (int) $group->branch_id) {
                    $fail('Ruangan bukan milik cabang kelas ini.');
                }
            }],
            'trainer_id' => [
                'bail', 'required', 'integer',
                function (string $attribute, mixed $value, \Closure $fail) use ($group) {
                    $trainer = User::role('trainer')->where('is_active', true)->find($value);
                    if (! $trainer) {
                        $fail('Trainer tidak valid.');
                    } elseif ($group && ! $trainer->handlesBranch($group->branch_id)) {
                        $fail('Trainer tidak ditugaskan di cabang kelas ini.');
                    }
                },
            ],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'class_group_id.exists' => 'Kelas tidak ditemukan atau sudah diarsipkan.',
            'end_time.after' => 'Jam selesai harus setelah jam mulai.',
            'count.min' => 'Jadwal berulang minimal terdiri dari 2 sesi.',
            'count.max' => 'Sekali generate maksimal 24 sesi.',
        ];
    }

    /** Build scheduled dates, automatically skipping national/branch holidays when skip_holidays is enabled. */
    public function targetDates(): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $this->input('start_date'));
        $count = $this->integer('count');
        $interval = $this->integer('interval_days', 7) ?: 7;
        $skipHolidays = $this->has('skip_holidays') ? $this->boolean('skip_holidays') : true;

        $holidaySet = [];
        if ($skipHolidays) {
            $branchId = ClassGroup::whereKey($this->integer('class_group_id'))->value('branch_id');
            $horizonEnd = $start->copy()->addDays(($count + 12) * $interval)->toDateString();
            $holidayDates = Holiday::applicableToBranch($branchId ? (int) $branchId : null)
                ->whereDate('date', '>=', $start->toDateString())
                ->whereDate('date', '<=', $horizonEnd)
                ->pluck('date')
                ->map(fn ($d) => $d->toDateString())
                ->all();
            $holidaySet = array_flip($holidayDates);
        }

        $dates = [];
        $cursor = $start->copy();
        $guard = 0;
        while (count($dates) < $count && $guard < 120) {
            $ymd = $cursor->toDateString();
            if (! isset($holidaySet[$ymd])) {
                $dates[] = $ymd;
            }
            $cursor->addDays($interval);
            $guard++;
        }

        return $dates;
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->integer('start_meeting_no') + $this->integer('count') - 1 > 200) {
                $validator->errors()->add('start_meeting_no', 'Nomor pertemuan akhir melebihi batas maksimal 200.');
                return;
            }

            $dates = $this->targetDates();
            $dateSet = array_flip($dates);
            $existing = ClassSession::where('trainer_id', $this->integer('trainer_id'))
                ->whereDate('date', '>=', $dates[0])
                ->whereDate('date', '<=', end($dates))
                ->whereNotNull('start_time')->whereNotNull('end_time')
                ->get(['date', 'start_time', 'end_time']);

            $conflicts = [];
            foreach ($existing as $other) {
                $d = $other->date->toDateString();
                if (! isset($dateSet[$d])) continue;
                if (substr($other->start_time, 0, 5) < $this->input('end_time')
                    && substr($other->end_time, 0, 5) > $this->input('start_time')) {
                    $conflicts[] = $d;
                }
            }
            if ($conflicts !== []) {
                $unique = implode(', ', array_unique($conflicts));
                $validator->errors()->add('trainer_id', "Trainer sudah memiliki sesi lain pada tanggal: {$unique}.");
            }

            if ($this->filled('branch_room_id')) {
                $roomExisting = ClassSession::where('branch_room_id', $this->integer('branch_room_id'))
                    ->whereDate('date', '>=', $dates[0])
                    ->whereDate('date', '<=', end($dates))
                    ->whereNotNull('start_time')->whereNotNull('end_time')
                    ->get(['date', 'start_time', 'end_time']);
                $roomConflicts = [];
                foreach ($roomExisting as $other) {
                    $d = $other->date->toDateString();
                    if (! isset($dateSet[$d])) continue;
                    if (substr($other->start_time, 0, 5) < $this->input('end_time')
                        && substr($other->end_time, 0, 5) > $this->input('start_time')) {
                        $roomConflicts[] = $d;
                    }
                }
                if ($roomConflicts !== []) {
                    $unique = implode(', ', array_unique($roomConflicts));
                    $validator->errors()->add('branch_room_id', "Ruangan sudah dipakai kelas lain pada tanggal: {$unique}.");
                }
            }
        }];
    }
}
