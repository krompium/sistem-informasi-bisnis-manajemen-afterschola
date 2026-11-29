<?php

namespace App\Policies;

use App\Models\HotIssue;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class HotIssuePolicy
{
    public function viewAny(User $user): bool
    {
        return true; // semua role login boleh melihat hot issue aktif miliknya
    }

    public function view(User $user, HotIssue $hotIssue): Response
    {
        return HotIssue::visibleTo($user)->whereKey($hotIssue->id)->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $user->can('manage hot issues');
    }

    public function update(User $user, HotIssue $hotIssue): Response
    {
        if (! $user->can('manage hot issues')) {
            return Response::deny();
        }

        return HotIssue::manageableBy($user)->whereKey($hotIssue->id)->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function delete(User $user, HotIssue $hotIssue): Response
    {
        return $this->update($user, $hotIssue);
    }

    // Dismiss popup for self — only for hot issues visible within user's scope (otherwise 404).
    public function dismiss(User $user, HotIssue $hotIssue): Response
    {
        return $this->view($user, $hotIssue);
    }
}
