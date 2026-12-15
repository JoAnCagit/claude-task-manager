<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Task;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Una captura de la tarea, por su posición (1, 2, 3…). */
class TaskScreenshotController extends Controller
{
    public function show(Task $tarea, string $numero): StreamedResponse
    {
        $path = array_values($tarea->imagenes ?? [])[(int) $numero - 1] ?? null;
        $disk = Storage::disk('public');

        abort_if($path === null || ! $disk->exists($path), 404, "La tarea {$tarea->codigo} no tiene la captura {$numero}.");

        return $disk->response($path);
    }
}
