<?php

namespace App\Policies\Concerns;

use App\Models\Organization;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;

trait AuthorizesOrganization
{
    protected function canAccessCurrentOrganization(User $user): bool
    {
        $organization = Filament::getTenant();

        return $organization instanceof Organization
            && $organization->activa
            && $user->canAccessTenant($organization);
    }

    protected function canAccessRecord(User $user, Model $record): bool
    {
        $organization = $record->organization;

        return $organization instanceof Organization
            && $organization->activa
            && $user->canAccessTenant($organization)
            && (string) Filament::getTenant()?->getKey() === (string) $organization->getKey();
    }
}
