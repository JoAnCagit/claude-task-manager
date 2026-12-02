<?php

use App\Filament\Pages\DatabaseBackups;
use App\Http\Controllers\DownloadBackupController;
use App\Models\Organization;
use App\Models\User;
use App\Services\DatabaseBackup;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->dir = sys_get_temp_dir().'/backup-page-test-'.uniqid();
    $this->db = $this->dir.'/app.sqlite';
    mkdir($this->dir);
    touch($this->db);

    config([
        'database.connections.sqlite.database' => $this->db,
        'backup.path' => $this->dir.'/copias',
    ]);
    DB::purge();
    $this->artisan('migrate', ['--force' => true]);

    $this->organization = Organization::create(['nombre' => 'Original', 'color' => '#16A34A', 'activa' => true]);
    $this->actingAs(User::factory()->create());
    Filament::setCurrentPanel('admin');
    Filament::setTenant($this->organization);

    $this->backup = app(DatabaseBackup::class);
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

it('aparece en el menú del panel y lista las copias con su tipo', function (): void {
    $this->backup->create();
    $this->backup->create(DatabaseBackup::SUFFIX_SAFETY);

    $this->get(DatabaseBackups::getUrl(tenant: $this->organization))
        ->assertOk()
        ->assertSee('Base de datos');

    Livewire::test(DatabaseBackups::class)
        ->assertSee('Automática')
        ->assertSee('Antes de restaurar')
        ->assertCanSeeTableRecords(array_map('basename', $this->backup->list()));
});

it('crea una copia manual verificada', function (): void {
    Livewire::test(DatabaseBackups::class)
        ->callAction(TestAction::make('crear')->table())
        ->assertNotified('Copia creada y verificada')
        ->assertSee('Manual');

    expect($this->backup->list())->toHaveCount(1)
        ->and($this->backup->latest())->toEndWith('-manual.sqlite.gz');
});

it('verifica una copia sin tocar los datos actuales', function (): void {
    $name = basename($this->backup->create());
    Organization::create(['nombre' => 'Posterior', 'color' => '#2563EB', 'activa' => true]);

    Livewire::test(DatabaseBackups::class)
        ->callAction(TestAction::make('verificar')->table($name))
        ->assertNotified('Copia correcta');

    expect(Organization::count())->toBe(2);
});

it('restaura una copia y antes guarda el estado actual', function (): void {
    $name = basename($this->backup->create());
    Organization::create(['nombre' => 'Posterior', 'color' => '#2563EB', 'activa' => true]);

    Livewire::test(DatabaseBackups::class)
        ->callAction(TestAction::make('restaurar')->table($name))
        ->assertNotified('Base de datos restaurada')
        ->assertRedirect();

    DB::purge();
    expect(Organization::pluck('nombre')->all())->toBe(['Original'])
        ->and($this->backup->list())->toHaveCount(2)
        ->and($this->backup->latest())->toContain('-'.DatabaseBackup::SUFFIX_SAFETY.'.');
});

it('no restaura una copia dañada', function (): void {
    $file = $this->backup->create();
    file_put_contents($file, 'esto no es gzip');

    Livewire::test(DatabaseBackups::class)
        ->callAction(TestAction::make('restaurar')->table(basename($file)))
        ->assertNotified('La copia no es válida, no se ha restaurado');

    expect(Organization::where('nombre', 'Original')->exists())->toBeTrue()
        ->and($this->backup->list())->toHaveCount(1);
});

it('elimina una copia', function (): void {
    $keep = basename($this->backup->create());
    $remove = basename($this->backup->create(DatabaseBackup::SUFFIX_MANUAL));

    Livewire::test(DatabaseBackups::class)
        ->callAction(TestAction::make('eliminar')->table($remove))
        ->assertNotified('Copia eliminada')
        ->assertCanNotSeeTableRecords([$remove]);

    expect(array_map('basename', $this->backup->list()))->toBe([$keep]);
});

it('descarga una copia', function (): void {
    $file = $this->backup->create();

    $this->get(DownloadBackupController::url(basename($file)))
        ->assertOk()
        ->assertDownload(basename($file));
});

it('solo descarga archivos de la carpeta de copias', function (): void {
    $this->backup->create();

    $this->get(DownloadBackupController::url('claude-task-manager-20990101-000000.sqlite.gz'))->assertNotFound();
    $this->get('/admin/copias/..%2Fapp.sqlite')->assertNotFound();
    expect($this->backup->find('../app.sqlite'))->toBeNull();
});

it('la descarga exige haber iniciado sesión', function (): void {
    $file = $this->backup->create();
    auth()->logout();

    $this->get(DownloadBackupController::url(basename($file)))->assertRedirect();
});

it('no restaura una copia de otro motor de base de datos', function (): void {
    mkdir($this->backup->directory(), 0700, true);
    $file = $this->backup->directory().'/claude-task-manager-20260101-000000.sql.gz';
    $gz = gzopen($file, 'wb');
    gzwrite($gz, "CREATE TABLE `tasks` (id int);\n-- Dump completed\n");
    gzclose($gz);

    expect(fn () => $this->backup->restore($file))->toThrow(RuntimeException::class, 'no se puede restaurar aquí');

    DB::purge();
    expect(Organization::where('nombre', 'Original')->exists())->toBeTrue();
});

/** Copia de SQLite hecha y retirada de la carpeta, como si viniera de otra instalación. */
function copiaExterna(DatabaseBackup $backup, string $name): UploadedFile
{
    $file = $backup->create();
    $content = file_get_contents($file);
    unlink($file);

    return UploadedFile::fake()->createWithContent($name, $content);
}

function sqlGz(string $path, string $sql): string
{
    $gz = gzopen($path, 'wb');
    gzwrite($gz, $sql);
    gzclose($gz);

    return $path;
}

it('sube una copia de otra instalación con su fecha original y la puede restaurar', function (): void {
    $upload = copiaExterna($this->backup, 'claude-task-manager-20261115-093000-manual.sqlite.gz');
    Organization::create(['nombre' => 'Posterior', 'color' => '#2563EB', 'activa' => true]);

    Livewire::test(DatabaseBackups::class)
        ->callAction(TestAction::make('subir')->table(), ['archivo' => $upload])
        ->assertHasNoFormErrors()
        ->assertNotified('Copia subida y verificada')
        ->assertSee('Subida');

    $name = 'claude-task-manager-20261115-093000-subida.sqlite.gz';
    expect(array_map('basename', $this->backup->list()))->toBe([$name])
        ->and(decoct(fileperms($this->backup->latest()) & 0777))->toBe('600');

    Livewire::test(DatabaseBackups::class)
        ->callAction(TestAction::make('restaurar')->table($name))
        ->assertNotified('Base de datos restaurada');

    DB::purge();
    expect(Organization::pluck('nombre')->all())->toBe(['Original']);
});

it('una copia subida sin fecha en el nombre toma la de ahora', function (): void {
    $upload = copiaExterna($this->backup, 'mi-copia.sqlite.gz');

    Livewire::test(DatabaseBackups::class)
        ->callAction(TestAction::make('subir')->table(), ['archivo' => $upload])
        ->assertNotified('Copia subida y verificada');

    expect($this->backup->latest())->toEndWith('-subida.sqlite.gz')
        ->and($this->backup->describe($this->backup->latest())['date']->isToday())->toBeTrue();
});

it('no acepta la misma copia subida dos veces', function (): void {
    $content = copiaExterna($this->backup, 'x.sqlite.gz')->getContent();
    $name = 'claude-task-manager-20261115-093000.sqlite.gz';

    foreach (['Copia subida y verificada', 'No se ha subido la copia'] as $notification) {
        Livewire::test(DatabaseBackups::class)
            ->callAction(TestAction::make('subir')->table(), ['archivo' => UploadedFile::fake()->createWithContent($name, $content)])
            ->assertNotified($notification);
    }

    expect($this->backup->list())->toHaveCount(1);
});

it('rechaza al subir lo que no es una copia válida, sin añadirlo a la lista', function (string $name, string $content): void {
    Livewire::test(DatabaseBackups::class)
        ->callAction(TestAction::make('subir')->table(), ['archivo' => UploadedFile::fake()->createWithContent($name, $content)])
        ->assertNotified('No se ha subido la copia');

    expect($this->backup->list())->toBe([]);
})->with([
    'otra extensión' => ['copia.zip', 'PK'],
    'no es gzip' => ['copia.sqlite.gz', 'esto no es gzip'],
    'de otro motor' => ['copia.sql.gz', gzencode("CREATE TABLE `tasks` (id int);\n-- Dump completed\n")],
]);

it('rechaza una copia sql con comandos del cliente mysql', function (string $command): void {
    $file = sqlGz(
        sys_get_temp_dir().'/'.uniqid().'.sql.gz',
        "CREATE TABLE `tasks` (id int);\nINSERT INTO `tasks` VALUES (1,'texto con \\\\! escapado');\n{$command}\n-- Dump completed\n",
    );

    try {
        expect(fn () => $this->backup->verify($file))->toThrow(RuntimeException::class, 'comandos del cliente mysql');
    } finally {
        unlink($file);
    }
})->with([
    'system corto' => ['\\! touch /tmp/hackeado'],
    'system largo' => ['system touch /tmp/hackeado'],
    'source' => ['SELECT 1; \\. /etc/passwd'],
    'tee' => ['tee /tmp/salida'],
]);

it('acepta una copia sql normal, con barras escapadas en los datos', function (): void {
    $file = sqlGz(
        sys_get_temp_dir().'/'.uniqid().'.sql.gz',
        "CREATE TABLE `tasks` (id int);\nINSERT INTO `tasks` VALUES (1,'C:\\\\carpeta\\\\! y \\'comillas\\' \\n');\n-- Dump completed\n",
    );

    try {
        $this->backup->verify($file);
        expect(true)->toBeTrue();
    } finally {
        unlink($file);
    }
});
