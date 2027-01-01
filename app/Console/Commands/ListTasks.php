<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WritesApiJson;
use App\Http\Resources\V1\TaskSummaryResource;
use App\Services\TaskListing;
use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[AsCommand(name: 'tasks:list', description: 'Lista en JSON las tareas abiertas (con --todas, también las cerradas)')]
class ListTasks extends Command
{
    use WritesApiJson;

    /** Código de salida que la skill reconoce: ningún proyecto tiene la carpeta. */
    public const NO_PROJECT = 3;

    protected $signature = 'tasks:list
        {--carpeta= : Solo las de los proyectos con esa carpeta del código}
        {--proyecto= : Solo las de un proyecto (código, id o nombre)}
        {--buscar= : Solo las que contienen el texto en el título o la descripción}
        {--todas : Incluye las resueltas, implementadas y canceladas}';

    public function handle(TaskListing $listing): int
    {
        try {
            $tasks = $listing->tasks(
                $this->option('carpeta'),
                $this->option('proyecto'),
                $this->option('buscar'),
                (bool) $this->option('todas'),
            );
        } catch (NotFoundHttpException $exception) {
            $this->error($exception->getMessage());

            return self::NO_PROJECT;
        } catch (ValidationException $exception) {
            $this->error(collect($exception->errors())->flatten()->implode(' '));

            return self::FAILURE;
        }

        $this->writeJson(TaskSummaryResource::collection($tasks));

        return self::SUCCESS;
    }
}
