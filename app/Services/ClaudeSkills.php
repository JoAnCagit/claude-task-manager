<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Skills de Claude Code que trae la aplicación. Se instalan de dos formas: apuntando a esta copia, en el mismo
 * equipo (`tasks:install-skill`), o a su API, desde cualquier equipo (el instalador que sirve la aplicación).
 */
class ClaudeSkills
{
    public const TASKS = 'tareas-pendientes';

    public const IMPORT = 'importar-tareas-reunion';

    /** Marcadores de las plantillas. */
    public const PLACEHOLDERS = ['{{GESTOR}}', '{{APP_DIR}}', '{{API_URL}}', '{{TOKEN_NAME}}'];

    /**
     * Archivos de una skill para usar la aplicación en este mismo equipo.
     *
     * @return array<string, string> Contenido por nombre de archivo.
     */
    public function local(string $skill): array
    {
        // Barras normales también en Windows: las skills usan un script de bash (Git Bash) y C:/... funciona allí.
        $appDir = str_replace('\\', '/', base_path());

        return $this->render($skill, [$appDir, $appDir, '', '']);
    }

    /**
     * Archivos de una skill para usar la aplicación a través de su API.
     *
     * @return array<string, string> Contenido por nombre de archivo.
     */
    public function remote(string $skill, string $apiUrl): array
    {
        return $this->render($skill, [$apiUrl, '', $apiUrl, $this->tokenName($apiUrl)]);
    }

    /** Script de bash que instala las skills en el equipo de un miembro del equipo y guarda su token. */
    public function installer(string $apiUrl): string
    {
        $apiUrl = rtrim($apiUrl, '/');
        $files = '';

        foreach ([self::TASKS, self::IMPORT] as $skill) {
            $files .= "  mkdir -p \"\$SKILLS_DIR/{$skill}\"\n";

            foreach ($this->remote($skill, $apiUrl) as $name => $content) {
                $target = "\"\$SKILLS_DIR/{$skill}/{$name}\"";
                $files .= "  cat > {$target} <<'FIN_DE_ARCHIVO'\n".rtrim($content, "\n")."\nFIN_DE_ARCHIVO\n";

                if (str_ends_with($name, '.sh')) {
                    $files .= "  chmod 755 {$target}\n";
                }
            }
        }

        return str_replace(
            ['{{API_URL}}', '{{TOKEN_NAME}}', '{{FILES}}'],
            [$apiUrl, $this->tokenName($apiUrl), rtrim($files, "\n")],
            File::get(resource_path('claude/instalar.sh')),
        );
    }

    /** Un archivo por servidor, para no enviar nunca a uno el token de otro. */
    private function tokenName(string $apiUrl): string
    {
        return Str::of($apiUrl)->after('://')->replaceMatches('/[^A-Za-z0-9.-]+/', '_')->append('.token')->toString();
    }

    /**
     * @param  array{string, string, string, string}  $values  Valores de PLACEHOLDERS, en el mismo orden.
     * @return array<string, string>
     */
    private function render(string $skill, array $values): array
    {
        $files = [];

        foreach (File::files(resource_path("claude/skills/{$skill}")) as $file) {
            $files[$file->getFilename()] = str_replace(self::PLACEHOLDERS, $values, $file->getContents());
        }

        return $files;
    }
}
