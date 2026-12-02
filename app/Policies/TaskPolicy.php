<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;
use App\Policies\Concerns\AuthorizesOrganization;

class TaskPolicy
{
    use AuthorizesOrganization;

    public function viewAny(User $user): bool
    {
        return $this->canAccessCurrentOrganization($user);
    }

    public function view(User $user, Task $task): bool
    {
        return $this->canAccessRecord($user, $task);
    }

    public function create(User $user): bool
    {
        return $this->canAccessCurrentOrganization($user);
    }

    public function update(User $user, Task $task): bool
    {
        return $this->canAccessRecord($user, $task);
    }

    public function delete(User $user, Task $task): bool
    {
        return $this->canAccessRecord($user, $task);
    }

    public function restore(User $user, Task $task): bool
    {
        return $this->canAccessRecord($user, $task);
    }

    public function forceDelete(User $user, Task $task): bool
    {
        return $this->canAccessRecord($user, $task);
    }
}
