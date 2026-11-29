<?php

namespace App\Http\Requests;

use App\Models\ClassGroup;
use App\Models\Enrollment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** Transfer an active enrollment to another class/level (MGT-32 [v2]); enforces branch isolation before validation. */
class TransferEnrollmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Enrollment|null $enrollment */
        $enrollment = $this->route('enrollment');
        if ($enrollment) {
            Gate::authorize('view', $enrollment->classGroup);
        }

        if ($target = ClassGroup::find($this->input('target_class_group_id'))) {
            Gate::authorize('view', $target);
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'target_class_group_id' => ['required', 'integer', 'exists:class_groups,id'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
