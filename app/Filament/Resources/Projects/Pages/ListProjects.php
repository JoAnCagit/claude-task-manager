<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Resources\Projects\ProjectResource;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;

class ListProjects extends ListRecords
{
    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Crear proyecto')
                ->mutateDataUsing(function (array $data): array {
                    $data['organization_id'] = Filament::getTenant()->getKey();

                    return $data;
                }),
        ];
    }
}
