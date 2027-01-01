<?php

use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Controllers\Api\V1\ProjectFolderController;
use App\Http\Controllers\Api\V1\TaskCancellationController;
use App\Http\Controllers\Api\V1\TaskController;
use App\Http\Controllers\Api\V1\TaskResolutionController;
use App\Http\Controllers\Api\V1\TaskScreenshotController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Middleware\EnsureApiUserCanWork;
use Illuminate\Support\Facades\Route;

/*
 * API que usa la skill «tareas-pendientes» cuando la aplicación está en un servidor.
 * Cada persona entra con su propio token (panel → Claude Code). «{tarea}» es su código (GES-12) o su id.
 */
Route::prefix('v1')
    ->name('api.v1.')
    ->middleware(['auth:api', EnsureApiUserCanWork::class, 'throttle:api'])
    ->group(function (): void {
        Route::get('yo', [UserController::class, 'show'])->name('user.show');

        Route::get('proyectos', [ProjectController::class, 'index'])->name('projects.index');
        Route::put('proyectos/carpeta', [ProjectFolderController::class, 'update'])->name('projects.folder.update');

        Route::get('tareas', [TaskController::class, 'index'])->name('tasks.index');
        Route::post('tareas', [TaskController::class, 'store'])->name('tasks.store');
        Route::get('tareas/{tarea}', [TaskController::class, 'show'])->name('tasks.show');
        Route::put('tareas/{tarea}/resolucion', [TaskResolutionController::class, 'update'])->name('tasks.resolution.update');
        Route::put('tareas/{tarea}/cancelacion', [TaskCancellationController::class, 'update'])->name('tasks.cancellation.update');
        Route::get('tareas/{tarea}/capturas/{numero}', [TaskScreenshotController::class, 'show'])
            ->whereNumber('numero')
            ->name('tasks.screenshots.show');
    });
