<?php

namespace App\Http\Controllers;

use App\Services\DatabaseBackup;
use Filament\Facades\Filament;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Descarga de una copia de seguridad, para guardarla en otro lugar. Solo para usuarios del panel. */
class DownloadBackupController extends Controller
{
    public const ROUTE = 'backups.download';

    public static function url(string $name): string
    {
        return route(Filament::getPanel('admin')->generateRouteName(self::ROUTE), ['archivo' => $name]);
    }

    public function __invoke(string $archivo, DatabaseBackup $backup): BinaryFileResponse
    {
        // find() solo devuelve copias de la carpeta de copias: un nombre con rutas da 404.
        $file = $backup->find($archivo);

        abort_unless($file !== null, 404);

        return response()->download($file, basename($file), ['Content-Type' => 'application/gzip']);
    }
}
