<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ProjectResource;
use App\Services\TaskListing;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProjectController extends Controller
{
    public function index(TaskListing $listing): AnonymousResourceCollection
    {
        return ProjectResource::collection($listing->projects());
    }
}
