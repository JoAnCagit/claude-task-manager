<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ProjectResource;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProjectController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $projects = Project::query()
            ->accessible()
            ->with('organization')
            ->withCount(['tasks as abiertas_count' => fn (Builder $query) => $query->active()])
            ->orderByDesc('abiertas_count')
            ->orderBy('nombre')
            ->orderBy('id')
            ->get();

        return ProjectResource::collection($projects);
    }
}
