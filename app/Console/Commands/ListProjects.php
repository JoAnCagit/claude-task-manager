<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WritesApiJson;
use App\Http\Resources\V1\ProjectResource;
use App\Services\TaskListing;
use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;

#[AsCommand(name: 'projects:list', description: 'Lista en JSON los proyectos, con su carpeta y su número de tareas abiertas')]
class ListProjects extends Command
{
    use WritesApiJson;

    protected $signature = 'projects:list';

    public function handle(TaskListing $listing): int
    {
        $this->writeJson(ProjectResource::collection($listing->projects()));

        return self::SUCCESS;
    }
}
