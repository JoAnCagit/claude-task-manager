<?php

namespace App\Console\Commands;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Throwable;

#[AsCommand(name: 'tasks:create', description: 'Crea una tarea en un proyecto (con --dry-run solo muestra lo que crearía)')]
class CreateTask extends Command
{
    protected $signature = 'tasks:create
        {proyecto : Código, id o nombre del proyecto}
        {titulo : Título de la tarea}
        {--tipo=funcionalidad : funcionalidad, correccion, refactorizacion, rendimiento, estilo, pruebas, documentacion o mantenimiento}
        {--prioridad=normal : baja, normal o alta}
        {--estado=pendiente : pendiente, en curso, esperando, resuelta o implementada}
        {--limite= : Fecha límite (por ejemplo 2026-12-31 o "2026-12-31 18:00", hora local)}
        {--esperando-a= : A quién o a qué se espera (obligatorio con el estado esperando)}
        {--descripcion= : Descripción de la tarea}
        {--dry-run : Muestra lo que se crearía sin escribir nada}';

    public function handle(): int
    {
        $project = $this->findProject(trim((string) $this->argument('proyecto')));

        if (! $project) {
            return self::FAILURE;
        }

        $titulo = trim((string) $this->argument('titulo'));

        if ($titulo === '') {
            $this->error('El título no puede estar vacío.');

            return self::FAILURE;
        }

        $tipo = TaskType::tryFrom((string) $this->option('tipo'));
        $prioridad = TaskPriority::tryFrom((string) $this->option('prioridad'));
        $estado = TaskStatus::tryFrom((string) $this->option('estado'));

        if (! $tipo || ! $prioridad || ! $estado) {
            $this->error(match (true) {
                ! $tipo => 'Tipo no válido. Usa: '.$this->values(TaskType::cases()).'.',
                ! $prioridad => 'Prioridad no válida. Usa: '.$this->values(TaskPriority::cases()).'.',
                default => 'Estado no válido. Usa: '.$this->values(TaskStatus::cases()).'.',
            });

            return self::FAILURE;
        }

        $limite = null;

        if (filled($this->option('limite'))) {
            try {
                $limite = Carbon::parse((string) $this->option('limite'), config('app.timezone'));
            } catch (Throwable) {
                $this->error("La fecha límite «{$this->option('limite')}» no es válida.");

                return self::FAILURE;
            }
        }

        $esperandoA = trim((string) $this->option('esperando-a'));

        if ($estado === TaskStatus::Esperando && $esperandoA === '') {
            $this->error('Con el estado «esperando» hay que indicar --esperando-a.');

            return self::FAILURE;
        }

        $descripcion = trim((string) $this->option('descripcion'));

        $task = new Task([
            'organization_id' => $project->organization_id,
            'project_id' => $project->id,
            'titulo' => $titulo,
            'tipo' => $tipo,
            'prioridad' => $prioridad,
            'estado' => $estado,
            'fecha_limite' => $limite,
            'esperando_a' => $estado === TaskStatus::Esperando ? $esperandoA : null,
            'descripcion' => $descripcion === '' ? null : $descripcion,
        ]);

        if ($this->option('dry-run')) {
            $this->line("[simulación] Se crearía «{$titulo}» en {$project->nombre} ({$tipo->label()}, prioridad {$prioridad->label()}, {$estado->label()}).");

            return self::SUCCESS;
        }

        try {
            // `fecha_inicio` y los campos de «esperando» los ajusta TaskObserver.
            $task->save();
        } catch (ValidationException $exception) {
            $this->error(collect($exception->errors())->flatten()->implode(' '));

            return self::FAILURE;
        }

        $this->info("Tarea {$task->codigo} «{$task->titulo}» ({$project->nombre}) creada.");

        return self::SUCCESS;
    }

    /** Busca por código o id; si no, por nombre exacto y, en su defecto, por coincidencia parcial única. */
    private function findProject(string $reference): ?Project
    {
        if ($reference === '') {
            $this->error('Indica el proyecto.');

            return null;
        }

        if ($project = Project::query()->where('codigo', mb_strtoupper($reference))->first()) {
            return $project;
        }

        if (ctype_digit($reference) && $project = Project::query()->find((int) $reference)) {
            return $project;
        }

        $exact = Project::query()->whereRaw('lower(nombre) = ?', [mb_strtolower($reference)])->get();
        $matches = $exact->isNotEmpty()
            ? $exact
            : Project::query()->where('nombre', 'like', '%'.addcslashes($reference, '%_\\').'%')->get();

        if ($matches->count() === 1) {
            return $matches->first();
        }

        $this->error($matches->isEmpty()
            ? "No existe el proyecto «{$reference}»."
            : "«{$reference}» coincide con varios proyectos: {$matches->pluck('nombre')->implode(', ')}. Usa el id.");

        return null;
    }

    /**
     * @param  array<int, TaskType|TaskPriority|TaskStatus>  $cases
     */
    private function values(array $cases): string
    {
        return collect($cases)->map(fn ($case): string => $case->value)->implode(', ');
    }
}
