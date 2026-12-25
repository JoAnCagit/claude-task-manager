<?php

use App\Console\Commands\BackupRestore;
use App\Models\Organization;
use App\Services\DatabaseBackup;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->dir = sys_get_temp_dir().'/backup-test-'.uniqid();
    $this->db = $this->dir.'/app.sqlite';
    mkdir($this->dir);
    touch($this->db);

    config([
        'database.connections.sqlite.database' => $this->db,
        'backup.path' => $this->dir.'/copias',
    ]);
    DB::purge();
    $this->artisan('migrate', ['--force' => true]);
    Organization::create(['nombre' => 'Original', 'color' => '#16A34A', 'activa' => true]);
});

afterEach(function (): void {
    DB::purge();
    foreach (glob($this->dir.'/copias/*') ?: [] as $file) {
        unlink($file);
    }
    @rmdir($this->dir.'/copias');
    @unlink($this->db);
    @rmdir($this->dir);
});

it('crea una copia comprimida y verificada', function (): void {
    $this->artisan('backup:run')->assertSuccessful();

    $files = app(DatabaseBackup::class)->list();

    expect($files)->toHaveCount(1)
        ->and($files[0])->toEndWith('.sqlite.gz')
        ->and(decoct(fileperms($files[0]) & 0777))->toBe('640')
        ->and(decoct(fileperms(dirname($files[0])) & 0777))->toBe('770');
    $this->artisan('backup:verify')->assertSuccessful();
});

it('la restauración recupera los datos tal como estaban en la copia', function (): void {
    $this->artisan('backup:run')->assertSuccessful();

    Organization::create(['nombre' => 'Posterior', 'color' => '#2563EB', 'activa' => true]);
    Organization::where('nombre', 'Original')->delete();
    expect(Organization::pluck('nombre')->all())->toBe(['Posterior']);

    $this->artisan('backup:restore', ['--force' => true])->assertSuccessful();
    DB::purge();

    expect(Organization::pluck('nombre')->all())->toBe(['Original']);
});

it('antes de restaurar guarda una copia del estado actual, que sirve para deshacer', function (): void {
    $this->artisan('backup:run')->assertSuccessful();
    Organization::create(['nombre' => 'Posterior', 'color' => '#2563EB', 'activa' => true]);

    // En el mismo segundo que la copia restaurada: el sufijo evita que la de seguridad la sobrescriba.
    $this->artisan('backup:restore', ['--force' => true])->assertSuccessful();
    DB::purge();
    expect(Organization::pluck('nombre')->all())->toBe(['Original']);

    $safety = collect(app(DatabaseBackup::class)->list())
        ->first(fn (string $file): bool => str_contains($file, '-'.BackupRestore::SAFETY_SUFFIX.'.'));
    expect($safety)->not->toBeNull()
        ->and(app(DatabaseBackup::class)->list())->toHaveCount(2);

    $this->artisan('backup:restore', ['file' => $safety, '--force' => true, '--sin-copia' => true])->assertSuccessful();
    DB::purge();
    expect(Organization::orderBy('nombre')->pluck('nombre')->all())->toBe(['Original', 'Posterior']);
});

it('con --sin-copia no guarda la copia del estado actual', function (): void {
    $this->artisan('backup:run')->assertSuccessful();

    $this->artisan('backup:restore', ['--force' => true, '--sin-copia' => true])->assertSuccessful();

    expect(app(DatabaseBackup::class)->list())->toHaveCount(1);
});

it('la prueba de restauración completa no toca los datos reales', function (): void {
    $this->artisan('backup:run')->assertSuccessful();
    Organization::create(['nombre' => 'Posterior', 'color' => '#2563EB', 'activa' => true]);

    $this->artisan('backup:verify', ['--full' => true])->assertSuccessful();

    expect(Organization::count())->toBe(2);
});

it('rechaza copias dañadas y no restaura con ellas', function (): void {
    $this->artisan('backup:run')->assertSuccessful();
    $file = app(DatabaseBackup::class)->latest();
    file_put_contents($file, 'esto no es gzip');

    $this->artisan('backup:verify')->assertFailed();
    $this->artisan('backup:restore', ['--force' => true])->assertFailed();
    expect(Organization::where('nombre', 'Original')->exists())->toBeTrue();
});

it('borra copias antiguas pero conserva siempre la más reciente', function (): void {
    $backup = app(DatabaseBackup::class);
    mkdir($backup->directory());
    foreach (['20260101-000000', '20260102-000000', '20260103-000000'] as $stamp) {
        $file = "{$backup->directory()}/claude-task-manager-{$stamp}.sqlite.gz";
        file_put_contents($file, 'x');
        touch($file, now()->subDays(60)->getTimestamp());
    }

    expect($backup->prune())->toBe(2)
        ->and($backup->list())->toBe(["{$backup->directory()}/claude-task-manager-20260103-000000.sqlite.gz"]);
    unlink($backup->latest());
});

it('lista también las copias con el nombre anterior, ordenadas por fecha', function (): void {
    $backup = app(DatabaseBackup::class);
    mkdir($backup->directory());
    $dir = $backup->directory();
    $files = [
        "{$dir}/mis-proyectos-20260101-000000.sqlite.gz",
        "{$dir}/claude-task-manager-20260102-000000.sqlite.gz",
        "{$dir}/mis-proyectos-20260103-000000.sqlite.gz",
    ];
    foreach ($files as $file) {
        file_put_contents($file, 'x');
    }

    expect($backup->list())->toBe(array_reverse($files));
    array_map('unlink', $files);
});

it('el comando falla sin copias', function (): void {
    $this->artisan('backup:verify')->assertFailed();
    $this->artisan('backup:restore', ['--force' => true])->assertFailed();
});
