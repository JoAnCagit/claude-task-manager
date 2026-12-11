<?php

namespace App\Models;

use App\Enums\ProjectStatus;
use App\Models\Concerns\HasSyncUuid;
use App\Models\Concerns\HasUtcTimestamps;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory, HasSyncUuid, HasUtcTimestamps, SoftDeletes;

    protected $fillable = ['organization_id', 'nombre', 'carpeta', 'descripcion', 'estado'];

    /** Deja solo el nombre de la carpeta, aunque se pegue la ruta completa. */
    public static function normalizeFolder(?string $value): ?string
    {
        $folder = basename(str_replace('\\', '/', rtrim(trim((string) $value), '/\\')));

        return $folder === '' ? null : $folder;
    }

    protected function casts(): array
    {
        return ['estado' => ProjectStatus::class];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }
}
