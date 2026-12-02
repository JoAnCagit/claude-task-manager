<?php

namespace App\Livewire;

use App\Enums\TaskStatus;
use App\Filament\Resources\Tasks\Schemas\TaskForm;
use App\Models\Project;
use App\Models\Task;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class QuickCapture extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public function captureAction(): Action
    {
        return Action::make('capture')
            ->label('Nueva tarea')
            ->icon(Heroicon::Plus)
            ->modalHeading('Captura rápida')
            ->modalSubmitActionLabel('Guardar tarea')
            ->modalWidth('lg')
            ->schema([
                TextInput::make('titulo')
                    ->label('Título')
                    ->required()
                    ->maxLength(255)
                    ->autofocus(),
                TaskForm::projectSelect(),
                TaskForm::typeSelect(),
                TaskForm::startDatePicker(),
                TaskForm::dueDatePicker(),
            ])
            ->action(function (array $data): void {
                $tenant = Filament::getTenant();
                $project = Project::query()
                    ->where('organization_id', $tenant->getKey())
                    ->findOrFail($data['project_id']);

                Task::create($data + [
                    'organization_id' => $tenant->getKey(),
                    'project_id' => $project->getKey(),
                    'estado' => TaskStatus::Pendiente,
                ]);

                Notification::make()->title('Tarea creada')->success()->send();
            });
    }

    public function render(): View
    {
        return view('livewire.quick-capture');
    }
}
