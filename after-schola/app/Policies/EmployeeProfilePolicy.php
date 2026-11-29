<?php

namespace App\Policies;

use App\Models\EmployeeProfile;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class EmployeeProfilePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('manage employees');
    }

    public function view(User $user, EmployeeProfile $employee): Response
    {
        if (! $user->can('manage employees')) {
            return Response::deny();
        }

        return $user->handlesBranch($employee->branch_id)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $user->can('manage employees');
    }

    public function update(User $user, EmployeeProfile $employee): Response
    {
        return $this->view($user, $employee);
    }
}
