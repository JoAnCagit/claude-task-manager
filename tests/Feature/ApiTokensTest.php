<?php

use App\Filament\Pages\ClaudeCodeAccess;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\ApiToken;
use App\Models\Organization;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->organization = Organization::create(['nombre' => 'Org', 'color' => '#16A34A', 'activa' => true]);
    $this->user = User::factory()->create(['name' => 'ana']);

    $this->openPanel = function (): void {
        $this->actingAs($this->user);
        Filament::setCurrentPanel('admin');
        Filament::setTenant($this->organization);
    };
});

it('un token válido identifica a su usuario y anota cuándo se usó', function (): void {
    $token = ApiToken::issue($this->user, 'Portátil');

    $this->withToken($token)->getJson('/api/v1/yo')->assertOk()->assertExactJson(['data' => ['nombre' => 'ana']]);

    expect(ApiToken::query()->sole()->ultimo_uso_en)->not->toBeNull();
});

it('responde 401 sin token, con uno inventado o con el hash guardado', function (?string $token): void {
    ApiToken::issue($this->user, 'Portátil');
    $token = $token === 'hash' ? ApiToken::query()->sole()->token_hash : $token;

    $this->withHeaders($token ? ['Authorization' => "Bearer {$token}"] : [])->getJson('/api/v1/tareas')->assertUnauthorized();
})->with(['sin token' => [null], 'inventado' => ['gdt_inventado'], 'el hash' => ['hash']]);

it('la sesión del panel no sirve para entrar en la API', function (): void {
    $this->actingAs($this->user, 'web')->get('/api/v1/tareas')->assertUnauthorized();
});

it('responde 403 mientras el usuario tenga una contraseña provisional', function (): void {
    $token = ApiToken::issue($this->user, 'Portátil');
    $this->user->forceFill(['must_change_password' => true])->save();

    $this->withToken($token)->getJson('/api/v1/tareas')
        ->assertForbidden()
        ->assertJsonPath('message', 'Tienes una contraseña provisional: entra en el panel y cámbiala para volver a usar este acceso.');
});

it('desde el panel crea un acceso, enseña el token una vez y guarda solo su hash', function (): void {
    ($this->openPanel)();

    $page = Livewire::test(ClaudeCodeAccess::class)
        ->callAction(TestAction::make('crear')->table(), ['nombre' => 'Portátil'])
        ->assertHasNoActionErrors()
        ->assertActionMounted('token');

    $plain = $page->get('mountedActions')[0]['data']['token'];
    $token = ApiToken::query()->sole();

    expect($token->user_id)->toBe($this->user->id)
        ->and($token->nombre)->toBe('Portátil')
        ->and($token->token_hash)->toBe(hash('sha256', $plain));
});

it('el panel muestra el comando de instalación y solo los accesos propios', function (): void {
    $mine = ApiToken::factory()->for($this->user)->create();
    $other = ApiToken::factory()->create();
    ($this->openPanel)();

    Livewire::test(ClaudeCodeAccess::class)
        ->assertSee('/claude/instalar | bash')
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$other]);
});

it('un acceso revocado deja de funcionar', function (): void {
    $plain = ApiToken::issue($this->user, 'Portátil');
    ($this->openPanel)();

    Livewire::test(ClaudeCodeAccess::class)->callAction(TestAction::make('delete')->table(ApiToken::query()->sole()));

    $this->withToken($plain)->getJson('/api/v1/yo')->assertUnauthorized();
});

it('restablecer la contraseña de un usuario revoca sus accesos', function (): void {
    $other = User::factory()->create();
    ApiToken::issue($other, 'Portátil');
    ($this->openPanel)();

    Livewire::test(ListUsers::class)
        ->callAction(TestAction::make('resetPassword')->table($other), ['password' => 'Provisional2']);

    expect($other->apiTokens()->count())->toBe(0);
});

it('eliminar un usuario elimina sus accesos', function (): void {
    ApiToken::issue($this->user, 'Portátil');

    $this->user->delete();

    expect(ApiToken::query()->count())->toBe(0);
});
