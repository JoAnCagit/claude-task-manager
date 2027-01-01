<?php

namespace App\Services;

use App\Models\Task;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exportación de las tareas de la tabla a Excel o PDF, con las columnas elegidas, que se descarga al momento.
 */
class TaskExport
{
    public const Xlsx = 'xlsx';

    public const Pdf = 'pdf';

    /**
     * Columnas que se pueden exportar, en el orden en que salen en el archivo.
     *
     * @return array<string, string> Clave => título de la columna.
     */
    public function columns(): array
    {
        return [
            'codigo' => 'Código',
            'titulo' => 'Tarea',
            'descripcion' => 'Descripción',
            'proyecto' => 'Proyecto',
            'tipo' => 'Tipo',
            'estado' => 'Estado',
            'prioridad' => 'Prioridad',
            'esperando_a' => 'Esperando a',
            'fecha_inicio' => 'Fecha de inicio',
            'fecha_limite' => 'Fecha límite',
            'resuelta_en' => 'Resuelta el',
            'resuelta_por' => 'Resuelta por',
            'implementada_en' => 'Implementada el',
            'causa' => 'Causa del problema',
            'solucion' => 'Solución o motivo',
        ];
    }

    /**
     * Columnas marcadas de entrada: en Excel, todas; en PDF, las que caben bien en una página apaisada.
     *
     * @return list<string>
     */
    public function defaultColumns(string $format): array
    {
        return $format === self::Pdf
            ? ['codigo', 'titulo', 'descripcion', 'proyecto', 'tipo', 'estado', 'prioridad', 'esperando_a', 'fecha_inicio', 'fecha_limite']
            : array_keys($this->columns());
    }

    /**
     * Las columnas pedidas que existen, en el orden de `columns()`.
     *
     * @param  array<int, string>  $columns
     * @return list<string>
     */
    public function onlyKnownColumns(array $columns): array
    {
        return array_values(array_intersect(array_keys($this->columns()), $columns));
    }

    /**
     * @param  iterable<Task>  $tasks  Con el proyecto y quién la resolvió ya cargados, para no hacer una consulta por tarea.
     * @param  array<int, string>  $columns  Claves de `columns()`.
     * @param  string  $title  Qué se exporta (organización, proyecto, pestaña…); va en la cabecera del PDF.
     */
    public function download(iterable $tasks, string $format, array $columns, string $fileName, string $title): StreamedResponse
    {
        $columns = $this->onlyKnownColumns($columns);

        return match ($format) {
            self::Pdf => response()->streamDownload(
                function () use ($tasks, $columns, $title): void {
                    echo $this->pdf($tasks, $columns, $title);
                },
                "{$fileName}.pdf",
                ['Content-Type' => 'application/pdf'],
            ),
            default => response()->streamDownload(
                fn () => $this->xlsx($tasks, $columns),
                "{$fileName}.xlsx",
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            ),
        };
    }

    public function value(Task $task, string $column): ?string
    {
        return match ($column) {
            'codigo' => $task->codigo,
            'titulo' => $task->titulo,
            'descripcion' => $task->descripcion,
            'proyecto' => $task->project?->nombre,
            'tipo' => $task->tipo?->label(),
            'estado' => $task->estado?->label(),
            'prioridad' => $task->prioridad?->label(),
            'esperando_a' => $task->esperando_a,
            'fecha_inicio' => $task->fecha_inicio?->format('d/m/Y'),
            'fecha_limite' => $this->localDate($task->fecha_limite, 'd/m/Y'),
            'resuelta_en' => $this->localDate($task->resuelta_en, 'd/m/Y H:i'),
            'resuelta_por' => $task->resolverName(),
            'implementada_en' => $this->localDate($task->implementada_en, 'd/m/Y H:i'),
            'causa' => $task->causa,
            'solucion' => $task->solucion,
        };
    }

    /**
     * @param  list<string>  $columns
     * @return list<string|null>
     */
    public function row(Task $task, array $columns): array
    {
        return array_map(fn (string $column): ?string => $this->value($task, $column), $columns);
    }

    /**
     * @param  iterable<Task>  $tasks
     * @param  list<string>  $columns
     */
    public function pdf(iterable $tasks, array $columns, string $title): string
    {
        return Pdf::loadView('pdf.tareas', [
            'tasks' => collect($tasks),
            'columns' => array_intersect_key($this->columns(), array_flip($columns)),
            'title' => $title,
            'generatedAt' => now()->setTimezone(config('app.timezone')),
            'export' => $this,
        ])->setPaper('a4', 'landscape')->output();
    }

    /**
     * @param  iterable<Task>  $tasks
     * @param  list<string>  $columns
     */
    protected function xlsx(iterable $tasks, array $columns): void
    {
        $writer = new Writer;
        $writer->openToFile('php://output');
        $writer->addRow($this->makeRow(
            array_values(array_intersect_key($this->columns(), array_flip($columns))),
            (new Style)->setFontBold(),
        ));

        foreach ($tasks as $task) {
            $writer->addRow($this->makeRow($this->row($task, $columns)));
        }

        $writer->close();
    }

    /**
     * Todo se escribe como texto: un título que empiece por «=» no debe abrirse como fórmula.
     *
     * @param  list<string|null>  $values
     */
    protected function makeRow(array $values, ?Style $style = null): Row
    {
        return new Row(array_map(
            fn (?string $value) => blank($value) ? new EmptyCell(null, null) : new StringCell($value, null),
            $values,
        ), $style);
    }

    /** Fecha guardada en UTC, en la zona horaria de la aplicación. */
    protected function localDate(?Carbon $date, string $format): ?string
    {
        return $date?->copy()->setTimezone(config('app.timezone'))->format($format);
    }
}
