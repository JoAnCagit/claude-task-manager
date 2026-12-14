<?php

namespace App\Providers;

use App\Models\Project;
use App\Models\Task;
use App\Observers\ProjectObserver;
use App\Observers\TaskObserver;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Support\View\Components\ModalComponent;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void {}

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->isProduction()) {
            URL::forceHttps();
        }

        $this->configureFormModals();
        ModalComponent::closedByClickingAway(false);

        Project::observe(ProjectObserver::class);
        Task::observe(TaskObserver::class);
        FilamentTimezone::set(config('app.timezone'));
    }

    /** Crear/editar siempre en modal, con un ancho proporcional al número de campos del formulario. */
    private function configureFormModals(): void
    {
        $width = function (Action $action, HasSchemas $livewire): Width {
            $resource = method_exists($livewire, 'getResource') ? $livewire->getResource() : null;
            $fields = $resource ? count($resource::form(Schema::make($livewire))->getComponents(withHidden: true)) : 0;

            return match (true) {
                $fields <= 3 => Width::Medium,
                $fields <= 5 => Width::ThreeExtraLarge,
                default => Width::FiveExtraLarge,
            };
        };

        CreateAction::configureUsing(fn (CreateAction $action) => $action
            ->modalWidth($width)
            ->modalSubmitActionLabel('Guardar')
            ->createAnotherAction(fn (Action $action) => $action->label('Guardar y crear otro')));
        EditAction::configureUsing(fn (EditAction $action) => $action->modalWidth($width));
    }
}
