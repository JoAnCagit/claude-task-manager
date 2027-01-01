<?php

namespace App\Filament\Resources\Tasks\Pages;

use App\Enums\TaskStatus;
use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Project;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\View\TablesRenderHook;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Blade;
use Livewire\Attributes\Url;

class ListTasks extends ListRecords
{
    protected static string $resource = TaskResource::class;

    #[Url(as: 'proyecto')]
    public ?string $projectId = null;

    /**
     * Las pestañas salen de su sitio habitual (sobre la tabla) y se pintan en la cabecera.
     */
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }

    public function boot(): void
    {
        FilamentView::registerRenderHook(
            PanelsRenderHook::PAGE_HEADER_ACTIONS_BEFORE,
            fn (): string => Blade::render(
                '<div class="me-auto">{{ $tabs }}</div>',
                ['tabs' => Schema::make($this)->components([$this->getTabsContentComponent()])],
            ),
            scopes: static::class,
        );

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

    public function getDefaultActiveTab(): string|int|null
    {
        return 'sin-resolver';
    }

    /**
     * Pestañas: sin resolver (por defecto), una por estado y todas, cada una con su cantidad.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $tabs = [
            'sin-resolver' => Tab::make('Sin resolver')
                ->badge(fn (): int => $this->countTasks(fn (Builder $query): Builder => $query->whereNotIn('estado', TaskStatus::closedValues())))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNotIn('estado', TaskStatus::closedValues())),
        ];

        foreach ([TaskStatus::Pendiente, TaskStatus::Esperando, TaskStatus::EnCurso, TaskStatus::Resuelta, TaskStatus::Implementada, TaskStatus::Cancelada] as $status) {
            $tabs[$status->value] = Tab::make($status->label())
                ->badge(fn (): int => $this->countTasks(fn (Builder $query): Builder => $query->where('estado', $status->value)))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('estado', $status->value));
        }

        $tabs['todas'] = Tab::make('Todas')->badge(fn (): int => $this->countTasks(fn (Builder $query): Builder => $query));

        return $tabs;
    }

    protected function countTasks(callable $scope): int
    {
        return $scope(static::getResource()::getEloquentQuery())
            ->when(filled($this->projectId), fn (Builder $query): Builder => $query->where('project_id', $this->projectId))
            ->count();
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
