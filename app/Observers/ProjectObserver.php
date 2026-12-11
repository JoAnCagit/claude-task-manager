<?php

namespace App\Observers;

use App\Models\Project;

class ProjectObserver
{
    /** Si no se indica un código, se propone uno a partir del nombre. */
    public function creating(Project $project): void
    {
        $project->assignCodeIfMissing();
    }
}
