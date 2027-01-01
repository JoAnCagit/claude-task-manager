<?php

namespace App\Providers;

use App\Models\ApiToken;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Observers\ProjectObserver;
use App\Observers\TaskObserver;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Support\View\Components\ModalComponent;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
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

        $this->configureApi();
        $this->configureFormModals();
        $this->configureNotifications();
        ModalComponent::closedByClickingAway(false);

        Project::observe(ProjectObserver::class);
        Task::observe(TaskObserver::class);
        FilamentTimezone::set(config('app.timezone'));
    }

    /** API que usa el Claude Code de cada miembro del equipo cuando la aplicación está en un servidor. */
    private function configureApi(): void
    {
        Auth::viaRequest('api-token', fn (Request $request): ?User => ApiToken::authenticate($request->bearerToken()));

        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(120)->by($request->user()?->getKey() ?: $request->ip()));

        Route::bind('tarea', fn (string $reference): Task => Task::findByReference($reference, Task::query()->accessible())
            ?? abort(404, "No existe la tarea {$reference}."));
    }

    /**
     * Los avisos de éxito se cierran a los 3 segundos; el resto, a los 6 que trae Filament.
     * Los que fijan su propia duración (por ejemplo, los persistentes) la conservan.
     */
    private function configureNotifications(): void
    {
        Notification::configureUsing(fn (Notification $notification) => $notification
            ->duration(fn (): int => $notification->getStatus() === 'success' ? 3000 : 6000));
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
