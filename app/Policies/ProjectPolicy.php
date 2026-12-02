<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use App\Policies\Concerns\AuthorizesOrganization;

class ProjectPolicy
{
    use AuthorizesOrganization;

    public function viewAny(User $user): bool
    {
        return $this->canAccessCurrentOrganization($user);
    }

    public function view(User $user, Project $project): bool
    {
        return $this->canAccessRecord($user, $project);
    }

    public function create(User $user): bool
    {
        return $this->canAccessCurrentOrganization($user);
    }

    public function update(User $user, Project $project): bool
    {
        return $this->canAccessRecord($user, $project);
    }

    public function delete(User $user, Project $project): bool
    {
        return $this->canAccessRecord($user, $project);
    }

    public function restore(User $user, Project $project): bool
    {
        return $this->canAccessRecord($user, $project);
    }

    public function forceDelete(User $user, Project $project): bool
    {
        return $this->canAccessRecord($user, $project);
    }
}
