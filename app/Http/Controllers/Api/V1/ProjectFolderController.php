<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ProjectResource;
use App\Models\Project;
use Illuminate\Http\Request;

/** Asocia un proyecto a la carpeta de su repositorio. */
class ProjectFolderController extends Controller
{
    public function update(Request $request): ProjectResource
    {
        $data = $request->validate([
            'proyecto' => ['required', 'string', 'max:255'],
            'carpeta' => ['required', 'string', 'max:255'],
        ]);

        $project = Project::findByReferenceOrFail($data['proyecto'], Project::query()->accessible());
        $project->update(['carpeta' => Project::normalizeFolder($data['carpeta'])]);

        return new ProjectResource($project->load('organization'));
    }
}
