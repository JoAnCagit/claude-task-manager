<?php

return [
    // Carpeta de copias (fuera de public). Conviene montarla en un disco distinto al de la base de datos.
    'path' => env('BACKUP_PATH') ?: storage_path('app/private/backups'),
    'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),
    // Hora local de la aplicación (America/Havana).
    'time' => env('BACKUP_TIME', '02:00'),
];
