<?php

namespace App\Models;

use App\Models\Concerns\HasSyncUuid;
use App\Models\Concerns\HasUtcTimestamps;
use Database\Factories\OrganizationFactory;
use Filament\Models\Contracts\HasName;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Organization extends Model implements HasName
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory, HasSyncUuid, HasUtcTimestamps, SoftDeletes;

    protected $attributes = ['activa' => true];

    protected $fillable = ['nombre', 'color', 'activa'];

    protected function casts(): array
    {
        return ['activa' => 'boolean'];
    }

    public function getFilamentName(): string|Htmlable
    {
        return $this->nombre;
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }
}
