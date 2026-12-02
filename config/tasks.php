<?php

return [
    // Días en «Esperando» a partir de los cuales una tarea aparece como aviso.
    'waiting_alert_after_days' => (int) env('TASK_WAITING_ALERT_AFTER_DAYS', 3),
    'digest_time' => env('TASK_DIGEST_TIME', '08:00'),
    'digest_upcoming_days' => (int) env('TASK_DIGEST_UPCOMING_DAYS', 3),
    // Canales de Laravel separados por comas; se pueden añadir otros (telegram, etc.).
    'notification_channels' => array_filter(explode(',', env('TASK_NOTIFICATION_CHANNELS', 'mail,database'))),
];
