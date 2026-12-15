<?php

use App\Services\ClaudeSkills;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

it('sirve sin iniciar sesión un instalador que apunta a este servidor', function (): void {
    $script = $this->get('https://tareas.example.com/claude/instalar')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->getContent();

    expect($script)->toStartWith('#!/usr/bin/env bash')
        ->toContain('API_URL="https://tareas.example.com"')
        ->toContain('tareas.example.com.token')
        ->not->toContain(base_path())
        ->not->toContain('{{');
});

it('el instalador y los scripts de la skill son bash válido', function (): void {
    $skills = app(ClaudeSkills::class);
    $scripts = [
        $skills->installer('https://tareas.example.com'),
        $skills->remote(ClaudeSkills::TASKS, 'https://tareas.example.com')['tareas.sh'],
        $skills->local(ClaudeSkills::TASKS)['tareas.sh'],
    ];

    foreach ($scripts as $script) {
        $process = new Process(['bash', '-n'], input: $script);
        $process->run();

        expect($process->getErrorOutput())->toBe('')->and($process->isSuccessful())->toBeTrue();
    }
});

it('la instalación local no usa la API y la remota no conoce la ruta de la aplicación', function (): void {
    $skills = app(ClaudeSkills::class);

    expect($skills->local(ClaudeSkills::TASKS)['tareas.sh'])->toContain('API_URL=""')->toContain(base_path())
        ->and($skills->remote(ClaudeSkills::TASKS, 'https://tareas.example.com')['tareas.sh'])
        ->toContain('API_URL="https://tareas.example.com"')->not->toContain(base_path());
});

it('sin acceso guardado, el script remoto explica cómo conseguirlo', function (): void {
    $home = sys_get_temp_dir().'/skill-remote-'.uniqid();
    File::ensureDirectoryExists($home);
    File::put("{$home}/tareas.sh", app(ClaudeSkills::class)->remote(ClaudeSkills::TASKS, 'https://tareas.example.com')['tareas.sh']);

    try {
        $process = new Process(['bash', "{$home}/tareas.sh", 'listar'], env: ['HOME' => $home, 'XDG_CONFIG_HOME' => '']);
        $process->run();

        expect($process->getExitCode())->toBe(1)
            ->and($process->getErrorOutput())->toContain('Falta tu acceso')->toContain('https://tareas.example.com');
    } finally {
        File::deleteDirectory($home);
    }
});
