<?php

namespace App\Models\Concerns;

use App\Casts\UtcDateTime;

trait HasUtcTimestamps
{
    public function initializeHasUtcTimestamps(): void
    {
        $this->mergeCasts([
            'created_at' => UtcDateTime::class,
            'updated_at' => UtcDateTime::class,
        ]);
    }
}
