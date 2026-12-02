<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Models\User;
use App\Notifications\DailyDigestNotification;
use App\Services\OrganizationDigest;
use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;

#[AsCommand(name: 'tasks:send-digest', description: 'Envía el resumen diario, un aviso por organización')]
class SendDailyDigest extends Command
{
    protected $signature = 'tasks:send-digest {--organization= : ID de una sola organización} {--dry-run : Solo muestra qué se enviaría}';

    public function handle(): int
    {
        $organizations = Organization::query()
            ->where('activa', true)
            ->when($this->option('organization'), fn ($query, $id) => $query->whereKey($id))
            ->get();

        foreach ($organizations as $organization) {
            $digest = new OrganizationDigest($organization);

            if ($digest->isEmpty()) {
                $this->line("{$organization->nombre}: nada que avisar, no se envía.");

                continue;
            }

            $counts = collect($digest->sections)
                ->map(fn ($tasks, $key): string => OrganizationDigest::titles()[$key].' '.$tasks->count())
                ->implode(', ');
            // Los usuarios son globales: todos atienden todas las organizaciones.
            $users = User::all();

            if (! $this->option('dry-run')) {
                $users->each(fn ($user) => $user->notify(new DailyDigestNotification($organization, $digest->sections)));
            }

            $this->info("{$organization->nombre}: {$counts} → {$users->count()} destinatario(s)".($this->option('dry-run') ? ' (simulación)' : ''));
        }

        return self::SUCCESS;
    }
}
