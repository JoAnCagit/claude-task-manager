<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Copias de seguridad comprimidas de la base de datos (MySQL con mysqldump, SQLite con VACUUM INTO).
 * Las credenciales de MySQL se pasan por variable de entorno, nunca en la línea de comandos.
 */
class DatabaseBackup
{
    public const PREFIX = 'claude-task-manager-';

    /** Prefijos de copias hechas antes de renombrar la aplicación: se siguen listando y rotando. */
    public const LEGACY_PREFIXES = ['mis-proyectos-'];

    public function directory(): string
    {
        return rtrim((string) config('backup.path'), '/');
    }

    public function driver(): string
    {
        return (string) config('database.connections.'.config('database.default').'.driver');
    }

    /**
     * @param  string|null  $suffix  Se añade tras la fecha (p. ej. «antes-de-restaurar»), para distinguir la copia
     *                               y que no coincida en nombre con otra hecha en el mismo segundo.
     */
    public function create(?string $suffix = null): string
    {
        if (! is_dir($this->directory()) && ! mkdir($this->directory(), 0700, true) && ! is_dir($this->directory())) {
            throw new RuntimeException("No se pudo crear la carpeta de copias: {$this->directory()}");
        }

        $driver = $this->driver();
        $extension = match ($driver) {
            'mysql', 'mariadb' => 'sql.gz',
            'sqlite' => 'sqlite.gz',
            default => throw new RuntimeException("Motor de base de datos no soportado para copias: {$driver}"),
        };
        $suffix = filled($suffix) ? '-'.$suffix : '';
        $file = $this->directory().'/'.self::PREFIX.now()->utc()->format('Ymd-His').$suffix.'.'.$extension;

        try {
            $driver === 'sqlite' ? $this->dumpSqlite($file) : $this->dumpMysql($file);
        } catch (\Throwable $e) {
            @unlink($file);

            throw $e;
        }

        chmod($file, 0600);

        return $file;
    }

    /** @return list<string> Copias de la más reciente a la más antigua. */
    public function list(): array
    {
        $files = [];

        foreach ([self::PREFIX, ...self::LEGACY_PREFIXES] as $prefix) {
            array_push($files, ...(glob($this->directory().'/'.$prefix.'*.gz') ?: []));
        }

        // Se ordena por la fecha del nombre (Ymd-His), no por la ruta, para mezclar bien los prefijos.
        $stamp = fn (string $file): string => preg_match('/(\d{8}-\d{6})[.-]/', basename($file), $m) ? $m[1] : '';
        usort($files, fn (string $a, string $b): int => $stamp($b) <=> $stamp($a));

        return $files;
    }

    public function latest(): ?string
    {
        return $this->list()[0] ?? null;
    }

    public function prune(): int
    {
        $limit = now()->subDays(max(1, (int) config('backup.keep_days', 14)))->getTimestamp();
        $removed = 0;
        $files = $this->list();

        // Nunca se borra la copia más reciente, aunque sea antigua.
        foreach (array_slice($files, 1) as $file) {
            if (filemtime($file) < $limit && unlink($file)) {
                $removed++;
            }
        }

        return $removed;
    }

    /** Comprueba que el archivo se lee entero y tiene contenido de base de datos. */
    public function verify(string $file): void
    {
        $this->assertReadable($file);

        if (str_ends_with($file, '.sqlite.gz')) {
            $tmp = $this->gunzipToTemp($file);

            try {
                $pdo = new PDO('sqlite:'.$tmp);
                if ($pdo->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
                    throw new RuntimeException('La copia SQLite no pasa la comprobación de integridad.');
                }
                if (! $pdo->query("SELECT name FROM sqlite_master WHERE name = 'tasks'")->fetchColumn()) {
                    throw new RuntimeException('La copia no contiene la tabla de tareas.');
                }
            } finally {
                @unlink($tmp);
            }

            return;
        }

        $head = '';
        $tail = '';
        $handle = gzopen($file, 'rb');

        while (! gzeof($handle)) {
            $chunk = gzread($handle, 1 << 20);
            if ($chunk === false) {
                throw new RuntimeException('El archivo comprimido está dañado.');
            }
            $head = strlen($head) < 4 << 20 ? $head.$chunk : $head;
            $tail = substr($tail.$chunk, -512);
        }
        gzclose($handle);

        if (! str_contains($head, 'CREATE TABLE `tasks`')) {
            throw new RuntimeException('La copia no contiene la tabla de tareas.');
        }
        if (! str_contains($tail, 'Dump completed')) {
            throw new RuntimeException('La copia está incompleta (no termina correctamente).');
        }
    }

    /** Restaura sobre la base de datos configurada. DESTRUCTIVO: reemplaza los datos actuales. */
    public function restore(string $file): void
    {
        $this->assertReadable($file);

        if ($this->driver() === 'sqlite') {
            $path = (string) config('database.connections.sqlite.database');
            DB::purge();
            $tmp = $this->gunzipToTemp($file);
            rename($tmp, $path);

            return;
        }

        $this->importMysql($file, (string) config('database.connections.'.config('database.default').'.database'));
    }

    /**
     * Prueba de restauración sin tocar los datos reales: carga la copia en una base temporal,
     * cuenta registros y la elimina.
     *
     * @return array<string, int>
     */
    public function restoreTest(string $file): array
    {
        $this->verify($file);

        if ($this->driver() === 'sqlite') {
            $tmp = $this->gunzipToTemp($file);

            try {
                $pdo = new PDO('sqlite:'.$tmp);

                return $this->countRows(fn (string $sql) => $pdo->query($sql)->fetchColumn());
            } finally {
                @unlink($tmp);
            }
        }

        $connection = config('database.connections.'.config('database.default'));
        $temp = $connection['database'].'_restore_test';

        $this->runMysql(['-e', "DROP DATABASE IF EXISTS `{$temp}`; CREATE DATABASE `{$temp}` CHARACTER SET utf8mb4"]);

        try {
            $this->importMysql($file, $temp);

            return $this->countRows(function (string $sql) use ($temp) {
                $process = $this->mysqlProcess(['-N', '-B', $temp, '-e', $sql]);
                $process->mustRun();

                return (int) trim($process->getOutput());
            });
        } finally {
            $this->runMysql(['-e', "DROP DATABASE IF EXISTS `{$temp}`"]);
        }
    }

    private function countRows(callable $scalar): array
    {
        $counts = [];

        foreach (['organizations', 'projects', 'tasks'] as $table) {
            $counts[$table] = (int) $scalar("SELECT COUNT(*) FROM {$table}");
        }

        return $counts;
    }

    private function dumpSqlite(string $file): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'bk');
        unlink($tmp);

        DB::statement('VACUUM INTO '.DB::getPdo()->quote($tmp));
        $this->gzipFile($tmp, $file);
        unlink($tmp);
    }

    private function dumpMysql(string $file): void
    {
        $c = config('database.connections.'.config('database.default'));
        $args = ['mysqldump', '--single-transaction', '--routines', '--no-tablespaces', '--default-character-set=utf8mb4'];
        $args = [...$args, ...$this->mysqlConnectionArgs($c), $c['database']];

        $out = gzopen($file, 'wb9');
        $process = new Process($args, null, ['MYSQL_PWD' => (string) ($c['password'] ?? '')], null, 3600);
        $error = '';

        $process->run(function (string $type, string $buffer) use ($out, &$error): void {
            $type === Process::OUT ? gzwrite($out, $buffer) : $error .= $buffer;
        });
        gzclose($out);

        if (! $process->isSuccessful()) {
            throw new RuntimeException('mysqldump falló: '.trim($error));
        }
    }

    private function importMysql(string $file, string $database): void
    {
        $input = fopen('compress.zlib://'.$file, 'rb');
        $process = $this->mysqlProcess([$database]);
        $process->setInput($input);
        $process->setTimeout(3600);
        $process->run();
        fclose($input);

        if (! $process->isSuccessful()) {
            throw new RuntimeException('La restauración falló: '.trim($process->getErrorOutput()));
        }
    }

    /** @param list<string> $extra */
    private function runMysql(array $extra): void
    {
        $this->mysqlProcess($extra)->mustRun();
    }

    /** @param list<string> $extra */
    private function mysqlProcess(array $extra): Process
    {
        $c = config('database.connections.'.config('database.default'));

        return new Process(
            ['mysql', ...$this->mysqlConnectionArgs($c), '--default-character-set=utf8mb4', ...$extra],
            null,
            ['MYSQL_PWD' => (string) ($c['password'] ?? '')],
            null,
            300,
        );
    }

    /** @return list<string> */
    private function mysqlConnectionArgs(array $c): array
    {
        $args = ['-u', (string) ($c['username'] ?? 'root')];

        if (! empty($c['unix_socket'])) {
            return [...$args, '--socket='.$c['unix_socket']];
        }

        return [...$args, '-h', (string) ($c['host'] ?? '127.0.0.1'), '-P', (string) ($c['port'] ?? '3306')];
    }

    private function assertReadable(string $file): void
    {
        if (! is_file($file) || filesize($file) === 0) {
            throw new RuntimeException("La copia no existe o está vacía: {$file}");
        }
    }

    private function gzipFile(string $source, string $target): void
    {
        $in = fopen($source, 'rb');
        $out = gzopen($target, 'wb9');

        while (! feof($in)) {
            gzwrite($out, fread($in, 1 << 20));
        }

        fclose($in);
        gzclose($out);
    }

    private function gunzipToTemp(string $file): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'bk');
        $in = gzopen($file, 'rb');
        $out = fopen($tmp, 'wb');

        while (! gzeof($in)) {
            $chunk = gzread($in, 1 << 20);
            if ($chunk === false) {
                fclose($out);
                @unlink($tmp);
                throw new RuntimeException('El archivo comprimido está dañado.');
            }
            fwrite($out, $chunk);
        }

        gzclose($in);
        fclose($out);

        return $tmp;
    }
}
