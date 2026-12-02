<?php

namespace App\Filament\Resources\Tasks\Pages;

use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Project;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Schema;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\View\TablesRenderHook;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Blade;
use Livewire\Attributes\Url;

class ListTasks extends ListRecords
{
    protected static string $resource = TaskResource::class;

    #[Url(as: 'proyecto')]
    public ?string $projectId = null;

    public function boot(): void
    {
        FilamentView::registerRenderHook(
            TablesRenderHook::TOOLBAR_START,
            fn (): string => Blade::render(<<<'BLADE'
                <div class="w-56">
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="projectId">
                            <option value="">Todos los proyectos</option>
                            @foreach ($projects as $id => $nombre)
                                <option value="{{ $id }}">{{ $nombre }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
            BLADE, [
                'projects' => Project::query()
                    ->where('organization_id', Filament::getTenant()?->getKey())
                    ->orderBy('nombre')
                    ->pluck('nombre', 'id'),
            ]),
            scopes: static::class,
        );
    }

    public function mount(): void
    {
        parent::mount();

        // Sin ?proyecto= en la URL, se recupera el último proyecto elegido en esta organización.
        if (! request()->has('proyecto')) {
            $saved = session($this->projectSessionKey());

            $this->projectId = filled($saved) && Project::query()
                ->where('organization_id', Filament::getTenant()?->getKey())
                ->whereKey($saved)
                ->exists() ? (string) $saved : null;
        }

        session([$this->projectSessionKey() => $this->projectId]);
    }

    public function updatedProjectId(): void
    {
        session([$this->projectSessionKey() => $this->projectId]);

        $this->resetPage();
    }

    protected function projectSessionKey(): string
    {
        return 'tareas.proyecto.'.Filament::getTenant()?->getKey();
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Crear tarea')
                // Con la lista filtrada por proyecto, la tarea nueva sale ya asignada a él.
                ->mountUsing(function (Schema $schema): void {
                    $schema->fill();

                    if (filled($this->projectId)) {
                        $schema->fillPartially(['project_id' => (int) $this->projectId], ['project_id']);
                    }
                })
                ->preserveFormDataWhenCreatingAnother(fn (array $data): array => filled($this->projectId)
                    ? Arr::only($data, ['project_id'])
                    : [])
                ->mutateDataUsing(function (array $data): array {
                    $data['organization_id'] = Filament::getTenant()->getKey();

                    return $data;
                }),
        ];
    }
}
