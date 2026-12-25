<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WritesApiJson;
use App\Http\Resources\V1\ProjectResource;
use App\Models\Project;
use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

#[AsCommand(name: 'projects:assign-folder', description: 'Asocia un proyecto a la carpeta de su repositorio')]
class AssignProjectFolder extends Command
{
    use WritesApiJson;

    protected $signature = 'projects:assign-folder
        {proyecto : Código, id o nombre del proyecto}
        {carpeta : Carpeta del código (si es una ruta, se guarda solo el nombre)}';

    public function handle(): int
    {
        $folder = Project::normalizeFolder((string) $this->argument('carpeta'));

        if ($folder === null) {
            $this->error('La carpeta no puede estar vacía.');

            return self::FAILURE;
        }

        try {
            $project = Project::findByReferenceOrFail((string) $this->argument('proyecto'), Project::query()->accessible());
        } catch (ValidationException $exception) {
            $this->error(collect($exception->errors())->flatten()->implode(' '));

            return self::FAILURE;
        }

        $project->update(['carpeta' => $folder]);
        $this->writeJson(new ProjectResource($project->load('organization')));

        return self::SUCCESS;
    }
}
