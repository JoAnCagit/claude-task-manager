<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\ExecutableFinder;

#[AsCommand(name: 'tasks:install-skill', description: 'Instala (o actualiza) en Claude Code la skill «tareas-pendientes», apuntando a esta copia de la aplicación')]
class InstallTasksSkill extends Command
{
    /** Marcador de las plantillas que se sustituye por la ruta de esta aplicación. */
    public const APP_DIR_PLACEHOLDER = '{{APP_DIR}}';

    protected $signature = 'tasks:install-skill
        {--destino= : Carpeta donde instalarla (por defecto, ~/.claude/skills/tareas-pendientes)}';

    public function handle(): int
    {
        $source = resource_path('claude/skills/tareas-pendientes');
        $target = $this->option('destino') ?: $this->defaultTarget();

        if ($target === null) {
            $this->error('No sé cuál es tu carpeta personal. Indica dónde instalarla con --destino.');

            return self::FAILURE;
        }

        $existed = File::isDirectory($target);
        File::ensureDirectoryExists($target);

        // Barras normales también en Windows: la skill es un script de bash (Git Bash) y C:/... funciona allí.
        $appDir = str_replace('\\', '/', base_path());

        foreach (File::files($source) as $file) {
            $path = $target.DIRECTORY_SEPARATOR.$file->getFilename();
            File::put($path, str_replace(self::APP_DIR_PLACEHOLDER, $appDir, $file->getContents()));

            if ($file->getExtension() === 'sh') {
                File::chmod($path, 0755);
            }
        }

        $this->info(($existed ? 'Skill actualizada' : 'Skill instalada')." en {$target}");
        $this->line('Apunta a esta aplicación: '.$appDir);
        $this->line('En Claude Code, desde cualquier proyecto: /tareas-pendientes');

        if ((new ExecutableFinder)->find('mysql') === null) {
            $this->warn('No encuentro el cliente «mysql» en este equipo: la skill lo necesita para leer las tareas.');
        }

        return self::SUCCESS;
    }

    private function defaultTarget(): ?string
    {
        $home = $_SERVER['HOME'] ?? getenv('HOME') ?: getenv('USERPROFILE') ?: null;

        return $home ? $home.'/.claude/skills/tareas-pendientes' : null;
    }
}
