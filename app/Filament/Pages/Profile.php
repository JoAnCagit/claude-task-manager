<?php

namespace App\Filament\Pages;

use Filament\Auth\Pages\EditProfile;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Support\Facades\Route;

/**
 * Perfil del usuario dentro de la organización, con la barra superior y el menú lateral.
 *
 * El perfil integrado de Filament vive fuera de las organizaciones y por eso solo puede
 * mostrarse en un diseño sin barra; esta página se registra como una más del panel.
 */
class Profile extends EditProfile
{
    protected static bool $isDiscovered = true;

    protected static bool $shouldRegisterNavigation = false;

    public static function isSimple(): bool
    {
        return false;
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return 'perfil';
    }

    public static function getRouteName(?Panel $panel = null): string
    {
        $panel ??= Filament::getCurrentOrDefaultPanel();

        return $panel->generateRouteName('pages.profile');
    }

    public static function registerRoutes(Panel $panel, $configuration = null): void
    {
        Route::name('pages.')->group(fn () => static::routes($panel, $configuration));
    }
}
