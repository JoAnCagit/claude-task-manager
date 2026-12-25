<?php

namespace App\Console\Commands\Concerns;

use App\Http\Middleware\FormatApiJson;
use Illuminate\Http\Resources\Json\JsonResource;
use Symfony\Component\Console\Output\OutputInterface;

/** Escribe un recurso con el mismo JSON que devuelve la API. */
trait WritesApiJson
{
    private function writeJson(JsonResource $resource): void
    {
        $response = $resource->toResponse(request());
        $response->setEncodingOptions($response->getEncodingOptions() | FormatApiJson::OPTIONS);

        // Sin formato: los textos de las tareas pueden llevar etiquetas como «<info>», que la consola interpretaría.
        $this->output->writeln($response->getContent(), OutputInterface::OUTPUT_RAW);
    }
}
