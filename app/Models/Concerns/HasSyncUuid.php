<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Concerns\HasUuids;

/**
 * Identificador estable (`uuid`) para sincronizar registros entre instalaciones, sin tocar la clave primaria numérica.
 */
trait HasSyncUuid
{
    use HasUuids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }
}
