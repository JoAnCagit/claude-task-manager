<?php

namespace App\Services;

use Carbon\CarbonImmutable;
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

    /** Sufijo de las copias hechas desde la página «Base de datos». */
    public const SUFFIX_MANUAL = 'manual';

    /** Sufijo de la copia del estado actual que se guarda antes de restaurar otra. */
    public const SUFFIX_SAFETY = 'antes-de-restaurar';

    /** Sufijo de las copias subidas desde otro equipo o instalación. */
    public const SUFFIX_UPLOADED = 'subida';

    /**
     * El grupo puede leer las copias y crear o borrar archivos en la carpeta: el programador (cron) y el servidor web
     * pueden ser usuarios distintos. El resto de usuarios del equipo no tiene acceso.
     */
    private const FILE_MODE = 0640;

    /** Con setgid (2), las copias heredan el grupo de la carpeta y no el de quien las crea. */
    private const DIRECTORY_MODE = 02770;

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
        $this->ensureDirectory();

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

        chmod($file, self::FILE_MODE);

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

    /**
     * Ruta de la copia con ese nombre de archivo. Solo acepta copias de la carpeta de copias:
     * un nombre con rutas («../») o de otro archivo devuelve null.
     */
    public function find(string $name): ?string
    {
        foreach ($this->list() as $file) {
            if (basename($file) === $name) {
                return $file;
            }
        }

        return null;
    }

    /**
     * Añade a la lista una copia traída de otro lugar. Se guarda como «…-subida», con la fecha de su nombre
     * original si la tiene (la de cuando se hizo) o, si no, la de ahora. Se rechaza si no es válida
     * o es de otro motor de base de datos.
     *
     * @param  string  $path  Archivo subido (temporal).
     * @param  string  $originalName  Nombre con el que se subió; solo se usa su extensión y su fecha.
     */
    public function import(string $path, string $originalName): string
    {
        $originalName = strtolower(basename($originalName));
        $extension = match (true) {
            str_ends_with($originalName, '.sql.gz') => 'sql.gz',
            str_ends_with($originalName, '.sqlite.gz') => 'sqlite.gz',
            default => throw new RuntimeException('El archivo tiene que ser una copia comprimida: .sql.gz (MySQL) o .sqlite.gz (SQLite).'),
        };
        $this->assertSameEngine('copia.'.$extension);

        $stamp = now()->utc()->format('Ymd-His');
        if (preg_match('/(\d{8}-\d{6})/', $originalName, $m)) {
            $date = CarbonImmutable::createFromFormat('Ymd-His', $m[1], 'UTC');
            $stamp = $date && $date->format('Ymd-His') === $m[1] ? $m[1] : $stamp;
        }

        $this->ensureDirectory();
        $target = $this->directory().'/'.self::PREFIX.$stamp.'-'.self::SUFFIX_UPLOADED.'.'.$extension;

        if (file_exists($target)) {
            throw new RuntimeException('Esa copia ya está en la lista: '.basename($target));
        }

        if (! copy($path, $target)) {
            throw new RuntimeException('No se pudo guardar la copia en la carpeta de copias.');
        }

        chmod($target, self::FILE_MODE);

        try {
            $this->verify($target);
        } catch (\Throwable $e) {
            @unlink($target);

            throw $e;
        }

        return $target;
    }

    public function delete(string $name): void
    {
        $file = $this->find($name) ?? throw new RuntimeException("No existe la copia: {$name}");

        if (! unlink($file)) {
            throw new RuntimeException("No se pudo borrar la copia: {$name}");
        }
    }

    /**
     * Fecha (UTC, tomada del nombre) y sufijo de una copia: null si no lo tiene (copia diaria o de backup:run).
     *
     * @return array{date: CarbonImmutable|null, suffix: string|null}
     */
    public function describe(string $file): array
    {
        if (! preg_match('/(\d{8}-\d{6})(?:-([a-z0-9-]+))?\.(?:sql|sqlite)\.gz$/', basename($file), $m)) {
            return ['date' => null, 'suffix' => null];
        }

        return [
            'date' => CarbonImmutable::createFromFormat('Ymd-His', $m[1], 'UTC') ?: null,
            'suffix' => ($m[2] ?? '') !== '' ? $m[2] : null,
        ];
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
        $pending = '';
        $handle = gzopen($file, 'rb');

        while (! gzeof($handle)) {
            $chunk = gzread($handle, 1 << 20);
            if ($chunk === false) {
                throw new RuntimeException('El archivo comprimido está dañado.');
            }
            $head = strlen($head) < 4 << 20 ? $head.$chunk : $head;
            $tail = substr($tail.$chunk, -512);

            // Se revisan solo líneas completas; la última, a medias, espera al siguiente trozo.
            $text = $pending.$chunk;
            $cut = strrpos($text, "\n");
            $pending = $cut === false ? $text : substr($text, $cut + 1);
            if ($cut !== false) {
                $this->assertNoClientCommands(substr($text, 0, $cut + 1));
            }
        }
        gzclose($handle);
        $this->assertNoClientCommands($pending);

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
        $this->assertSameEngine($file);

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
        $this->assertSameEngine($file);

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
        $process = $this->mysqlProcess([...$this->clientCommandsOff(), $database]);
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

    /**
     * El cliente mysql ejecuta comandos propios que no son SQL, como «\!» o «system» (lanzan un programa
     * en el servidor) o «source» y «tee» (leen o escriben archivos). mysqldump nunca los escribe, así que
     * una copia que los tenga está manipulada: se rechaza antes de restaurarla.
     */
    private function assertNoClientCommands(string $sql): void
    {
        $shortForm = '/(?<!\\\\)(?:\\\\\\\\)*\\\\[!.TPe]/';
        $longForm = '/^[ \t]*(?:system|source|tee|pager|edit)\b/mi';

        if (preg_match($shortForm, $sql) || preg_match($longForm, $sql)) {
            throw new RuntimeException('La copia contiene comandos del cliente mysql (ejecutar programas o leer y escribir archivos): no es una copia de mysqldump y no se acepta.');
        }
    }

    /**
     * Opciones del cliente mysql para que, al restaurar, no ejecute sus comandos propios
     * (segunda barrera, además de assertNoClientCommands). Depende de la versión instalada.
     *
     * @return list<string>
     */
    private function clientCommandsOff(): array
    {
        static $args = null;

        if ($args === null) {
            $help = new Process(['mysql', '--help']);
            $help->run();
            $text = $help->getOutput();

            $args = match (true) {
                str_contains($text, '--commands') => ['--commands=OFF'],          // MySQL 8.0.43+ / 8.4.6+
                str_contains($text, '--sandbox') => ['--sandbox'],                // MariaDB 10.5.25+
                str_contains($text, '--system-command') => ['--skip-system-command'], // MySQL 8.0.40+
                default => [],
            };
        }

        return $args;
    }

    /** Una copia SQLite no se puede restaurar sobre MySQL ni al revés: dejaría la base inservible. */
    private function assertSameEngine(string $file): void
    {
        $isSqliteCopy = str_ends_with($file, '.sqlite.gz');

        if ($isSqliteCopy !== ($this->driver() === 'sqlite')) {
            $engine = $isSqliteCopy ? 'SQLite' : 'MySQL';

            throw new RuntimeException("La copia es de una base {$engine} y esta aplicación usa {$this->driver()}: no se puede restaurar aquí.");
        }
    }

    private function ensureDirectory(): void
    {
        if (is_dir($this->directory())) {
            return;
        }

        if (! mkdir($this->directory(), 0770, true) && ! is_dir($this->directory())) {
            throw new RuntimeException("No se pudo crear la carpeta de copias: {$this->directory()}");
        }

        // `mkdir` aplica la umask, que suele quitar la escritura al grupo. Una carpeta que ya existía no se toca.
        @chmod($this->directory(), self::DIRECTORY_MODE);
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
