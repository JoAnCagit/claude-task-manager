<?php

namespace App\Notifications;

use App\Services\OrganizationDigest;

class DailyDigestNotification extends TaskNotification
{
    protected function subject(): string
    {
        return "Resumen diario · {$this->organization->nombre}";
    }

    protected function sectionTitles(): array
    {
        return OrganizationDigest::titles();
    }
}
