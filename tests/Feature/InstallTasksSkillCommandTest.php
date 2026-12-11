<?php

use App\Console\Commands\InstallTasksSkill;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->root = sys_get_temp_dir().'/skill-test-'.uniqid();
    $this->target = "{$this->root}/tareas-pendientes";
});

afterEach(function (): void {
    File::deleteDirectory($this->root);
});

it('instala la skill con la ruta de esta aplicación y el script ejecutable', function (): void {
    $this->artisan('tasks:install-skill', ['--destino' => $this->target])
        ->expectsOutputToContain('Skill «tareas-pendientes» instalada')
        ->assertSuccessful();

    $skill = File::get("{$this->target}/SKILL.md");
    $script = File::get("{$this->target}/tareas.sh");

    expect($skill)->toContain('name: tareas-pendientes')->toContain(base_path())
        ->and($script)->toContain(base_path())
        ->and($skill.$script)->not->toContain(InstallTasksSkill::APP_DIR_PLACEHOLDER)
        ->and(is_executable("{$this->target}/tareas.sh"))->toBeTrue();
});

it('instala también la skill de importación junto a la de tareas, con la ruta de esta aplicación', function (): void {
    $this->artisan('tasks:install-skill', ['--destino' => $this->target])->assertSuccessful();

    $skill = File::get("{$this->root}/importar-tareas-reunion/SKILL.md");

    expect($skill)->toContain('name: importar-tareas-reunion')->toContain(base_path())
        ->not->toContain(InstallTasksSkill::APP_DIR_PLACEHOLDER);
});

it('al reinstalar sobrescribe la copia instalada', function (): void {
    File::ensureDirectoryExists($this->target);
    File::put("{$this->target}/SKILL.md", 'versión vieja');

    $this->artisan('tasks:install-skill', ['--destino' => $this->target])
        ->expectsOutputToContain('Skill «tareas-pendientes» actualizada')
        ->assertSuccessful();

    expect(File::get("{$this->target}/SKILL.md"))->toContain('name: tareas-pendientes');
});

it('las plantillas del repositorio no llevan rutas de ningún equipo', function (): void {
    foreach (File::files(resource_path('claude/skills/tareas-pendientes')) as $file) {
        expect($file->getContents())->not->toContain(base_path())->not->toMatch('#/home/\w+/#');
    }
});
