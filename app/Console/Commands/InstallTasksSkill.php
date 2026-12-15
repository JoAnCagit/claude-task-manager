<?php

namespace App\Console\Commands;

use App\Services\ClaudeSkills;
use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\ExecutableFinder;

#[AsCommand(name: 'tasks:install-skill', description: 'Instala (o actualiza) en Claude Code las skills «tareas-pendientes» e «importar-tareas-reunion», apuntando a esta copia de la aplicación')]
class InstallTasksSkill extends Command
{
    protected $signature = 'tasks:install-skill
        {--destino= : Carpeta donde instalar «tareas-pendientes» (por defecto, ~/.claude/skills/tareas-pendientes); la otra skill va a su lado}';

    public function handle(ClaudeSkills $skills): int
    {
        $target = $this->option('destino') ?: $this->defaultTarget();

        if ($target === null) {
            $this->error('No sé cuál es tu carpeta personal. Indica dónde instalarla con --destino.');

            return self::FAILURE;
        }

        $target = rtrim($target, '/\\');

        $installs = [
            ClaudeSkills::TASKS => $target,
            ClaudeSkills::IMPORT => dirname($target).DIRECTORY_SEPARATOR.ClaudeSkills::IMPORT,
        ];

        foreach ($installs as $skill => $skillTarget) {
            $existed = File::isDirectory($skillTarget);
            $this->install($skills->local($skill), $skillTarget);
            $this->info("Skill «{$skill}» ".($existed ? 'actualizada' : 'instalada')." en {$skillTarget}");
        }

        $this->line('Apuntan a esta aplicación: '.base_path());
        $this->line('En Claude Code, desde cualquier proyecto: /tareas-pendientes o /importar-tareas-reunion');

        if ((new ExecutableFinder)->find('mysql') === null) {
            $this->warn('No encuentro el cliente «mysql» en este equipo: las skills lo necesitan para leer las tareas.');
        }

        return self::SUCCESS;
    }

    /** @param array<string, string> $files */
    private function install(array $files, string $target): void
    {
        File::ensureDirectoryExists($target);

        foreach ($files as $name => $content) {
            $path = $target.DIRECTORY_SEPARATOR.$name;
            File::put($path, $content);

            if (str_ends_with($name, '.sh')) {
                File::chmod($path, 0755);
            }
        }
    }

    private function defaultTarget(): ?string
    {
        $home = $_SERVER['HOME'] ?? getenv('HOME') ?: getenv('USERPROFILE') ?: null;

        return $home ? $home.'/.claude/skills/tareas-pendientes' : null;
    }
}
