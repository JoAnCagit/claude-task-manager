<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\ExecutableFinder;

#[AsCommand(name: 'tasks:install-skill', description: 'Instala (o actualiza) en Claude Code las skills «tareas-pendientes» e «importar-tareas-reunion», apuntando a esta copia de la aplicación')]
class InstallTasksSkill extends Command
{
    /** Marcador de las plantillas que se sustituye por la ruta de esta aplicación. */
    public const APP_DIR_PLACEHOLDER = '{{APP_DIR}}';

    /** Skill que se instala junto a «tareas-pendientes», en su misma carpeta padre. */
    public const IMPORT_SKILL = 'importar-tareas-reunion';

    protected $signature = 'tasks:install-skill
        {--destino= : Carpeta donde instalar «tareas-pendientes» (por defecto, ~/.claude/skills/tareas-pendientes); la otra skill va a su lado}';

    public function handle(): int
    {
        $target = $this->option('destino') ?: $this->defaultTarget();

        if ($target === null) {
            $this->error('No sé cuál es tu carpeta personal. Indica dónde instalarla con --destino.');

            return self::FAILURE;
        }

        $target = rtrim($target, '/\\');

        // Barras normales también en Windows: las skills usan un script de bash (Git Bash) y C:/... funciona allí.
        $appDir = str_replace('\\', '/', base_path());

        $installs = [
            'tareas-pendientes' => $target,
            self::IMPORT_SKILL => dirname($target).DIRECTORY_SEPARATOR.self::IMPORT_SKILL,
        ];

        foreach ($installs as $skill => $skillTarget) {
            $existed = File::isDirectory($skillTarget);
            $this->install(resource_path("claude/skills/{$skill}"), $skillTarget, $appDir);
            $this->info("Skill «{$skill}» ".($existed ? 'actualizada' : 'instalada')." en {$skillTarget}");
        }

        $this->line('Apuntan a esta aplicación: '.$appDir);
        $this->line('En Claude Code, desde cualquier proyecto: /tareas-pendientes o /importar-tareas-reunion');

        if ((new ExecutableFinder)->find('mysql') === null) {
            $this->warn('No encuentro el cliente «mysql» en este equipo: las skills lo necesitan para leer las tareas.');
        }

        return self::SUCCESS;
    }

    private function install(string $source, string $target, string $appDir): void
    {
        File::ensureDirectoryExists($target);

        foreach (File::files($source) as $file) {
            $path = $target.DIRECTORY_SEPARATOR.$file->getFilename();
            File::put($path, str_replace(self::APP_DIR_PLACEHOLDER, $appDir, $file->getContents()));

            if ($file->getExtension() === 'sh') {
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
