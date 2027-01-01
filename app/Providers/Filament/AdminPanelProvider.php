<?php

namespace App\Providers\Filament;

use App\Filament\Actions\EditProfileAction;
use App\Filament\Pages\Auth\ChangePassword;
use App\Filament\Pages\Auth\Login;
use App\Http\Controllers\DownloadBackupController;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\RememberLastPage;
use App\Models\Organization;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            ->userMenuItems([
                // Orden negativo: el perfil va arriba del todo, antes del selector de tema.
                'profile' => EditProfileAction::make()->sort(-1),
            ])
            ->breadcrumbs(false)
            ->maxContentWidth(Width::Full)
            ->brandName(config('app.name'))
            ->brandLogo(fn () => view('filament.brand'))
            ->brandLogoHeight('2.5rem')
            ->favicon(asset('favicon.ico'))
            ->databaseNotifications()
            ->databaseNotificationsPolling('60s')
            ->tenant(Organization::class, 'id', 'organization')
            ->tenantRoutePrefix('organizacion')
            ->tenantMiddleware([RememberLastPage::class], isPersistent: true)
            ->colors([
                'primary' => Color::Green,
                'warning' => Color::Blue,
                'info' => Color::Violet,
                'teal' => Color::Teal,
                'amber' => Color::Amber,
            ])
            ->sidebarWidth('15rem')
            // El selector de organización va en la barra superior, no en el menú lateral.
            ->tenantMenu(false)
            ->renderHook(
                PanelsRenderHook::TOPBAR_LOGO_AFTER,
                fn (): string => Filament::getTenant()
                    ? Blade::render("@include('filament.hooks.tenant-switcher')")
                    : '',
            )
            ->renderHook(
                PanelsRenderHook::USER_MENU_PROFILE_BEFORE,
                fn (): string => view('filament.hooks.user-menu-identity')->render(),
            )
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => '<style>'.static::tenantTopbarCss().'
                    .fi-sidebar { background-color: var(--gray-100); }
                    .fi-sidebar-nav { background-color: transparent; row-gap: .5rem; padding-block: .75rem; }
                    .fi-sidebar-nav-groups { row-gap: .5rem; }
                    .fi-sidebar-group { row-gap: 0; }
                    .fi-sidebar-group-btn { padding-block: .25rem; }
                    .fi-sidebar-group-items { row-gap: 0; margin-top: .125rem; }
                    .fi-sidebar-item-btn { padding-block: .3rem; }
                    .fi-sidebar-group-btn { background-color: var(--gray-200); border-radius: .5rem; }
                    .dark .fi-sidebar { background-color: rgba(0,0,0,.25); }
                    .dark .fi-sidebar-group-btn { background-color: rgba(255,255,255,.07); }
                    .fi-page-header-main-ctn { padding-top: 1rem; row-gap: 1rem; }
                    .fi-header-subheading { max-width: none; }
                    .fi-user-menu-identity { padding: .5rem; margin-bottom: .25rem; border-bottom: 1px solid var(--gray-200); font-size: .875rem; line-height: 1.25rem; overflow-wrap: anywhere; }
                    .fi-user-menu-identity-name { font-weight: 600; color: var(--gray-950); }
                    .fi-user-menu-identity-email { font-size: .8125rem; color: var(--gray-500); }
                    .dark .fi-user-menu-identity { border-color: rgba(255,255,255,.1); }
                    .dark .fi-user-menu-identity-name { color: #fff; }
                    .dark .fi-user-menu-identity-email { color: var(--gray-400); }
                    .fi-main { padding-inline: 1rem; }
                    .fi-resumen-page .fi-wi { gap: 1.75rem; }
                    .fi-resumen-page .fi-wi-stats-overview .fi-sc-has-gap { gap: 1rem; }
                    .fi-resumen-page .fi-wi-stats-overview-stat { padding: .75rem 1rem; }
                    .fi-resumen-page .fi-wi-stats-overview-stat-content { row-gap: .25rem; }
                    .fi-resumen-page .fi-wi-stats-overview-stat-value { font-size: 1.5rem; line-height: 2rem; }
                    '.static::dashboardTablesCss().'
                </style>',
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => Filament::getTenant()
                    ? Blade::render("@livewire('quick-capture')")
                    : '',
            )
            // Todas las ventanas modales se pueden mover arrastrando su barra de título.
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => view('filament.hooks.draggable-modals')->render(),
            )
            ->navigationGroups(['Tareas', 'Configuración'])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
                FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                EnsurePasswordIsChanged::class,
            ])
            ->authenticatedRoutes(function (): void {
                Route::get('cambiar-contrasena', ChangePassword::class)->name(EnsurePasswordIsChanged::ROUTE);
                Route::get('copias/{archivo}', DownloadBackupController::class)
                    ->where('archivo', '[A-Za-z0-9._-]+')
                    ->name(DownloadBackupController::ROUTE);
            });
    }

    /**
     * Tablas del Resumen: cada una es una tarjeta con franja de color arriba,
     * cabecera tintada con icono y contador, y encabezados de columna sombreados,
     * para que se distinga dónde acaba una tabla y empieza la siguiente.
     * El color de cada tabla llega en las variables --dash-400/500/600.
     */
    protected static function dashboardTablesCss(): string
    {
        return '
            .fi-dash-table .fi-ta-ctn {
                border-top: 3px solid var(--dash-500);
                box-shadow: 0 0 0 1px rgb(15 23 42 / .08), 0 1px 2px rgb(15 23 42 / .05), 0 6px 16px -8px rgb(15 23 42 / .12);
            }
            .dark .fi-dash-table .fi-ta-ctn { box-shadow: 0 0 0 1px rgb(255 255 255 / .1); }

            .fi-dash-table .fi-ta-header {
                padding-block: .5rem;
                background-color: color-mix(in oklab, var(--dash-500) 6%, transparent);
            }
            .fi-dash-heading { display: flex; align-items: center; gap: .625rem; font-size: .9375rem; }
            .fi-dash-heading-icon {
                display: inline-flex; align-items: center; justify-content: center;
                width: 1.875rem; height: 1.875rem; border-radius: .5rem;
                background-color: color-mix(in oklab, var(--dash-500) 15%, transparent);
                color: var(--dash-600);
            }
            .dark .fi-dash-heading-icon { color: var(--dash-400); }
            .fi-dash-heading-icon svg { width: 1.125rem; height: 1.125rem; }
            .fi-dash-heading-count {
                min-width: 1.5rem; padding-inline: .5rem; border-radius: 9999px;
                font-size: .75rem; line-height: 1.375rem; font-weight: 600; text-align: center;
                font-variant-numeric: tabular-nums;
                background-color: var(--gray-100); color: var(--gray-600);
                box-shadow: inset 0 0 0 1px rgb(15 23 42 / .06);
            }
            .dark .fi-dash-heading-count { background-color: rgb(255 255 255 / .08); color: var(--gray-300); box-shadow: none; }

            .fi-dash-table .fi-ta-table > thead > tr { background-color: var(--gray-100); }
            .dark .fi-dash-table .fi-ta-table > thead > tr { background-color: rgb(255 255 255 / .06); }
            .fi-dash-table .fi-ta-header-cell {
                padding-block: .375rem;
                font-size: .8125rem; line-height: 1.25rem; font-weight: 600;
                color: var(--gray-950);
            }
            .fi-dash-table .fi-ta-header-cell :is(span, button) { color: inherit; font-size: inherit; }
            .dark .fi-dash-table .fi-ta-header-cell { color: #fff; }

            /* Filas compactas; en móvil las filas se apilan y conservan su separación. */
            @media (min-width: 40rem) {
                .fi-dash-table .fi-ta-table > tbody > .fi-ta-row > .fi-ta-cell .fi-ta-text:not(.fi-inline),
                .fi-dash-table .fi-ta-table > tbody > .fi-ta-row > .fi-ta-cell:has(> .fi-ta-actions) { padding-block: .5rem; }
            }

            .fi-dash-table .fi-ta-ctn:has(.fi-ta-empty-state) .fi-ta-table > thead { display: none; }
            .fi-dash-table .fi-ta-empty-state { padding-block: 1rem; border-top: 0; }
            .fi-dash-table .fi-ta-empty-state-icon-bg { margin-bottom: .375rem; padding: .375rem; }
            .fi-dash-table .fi-ta-empty-state-heading { font-size: .875rem; font-weight: 500; color: var(--gray-500); }
        ';
    }

    /**
     * Pinta la barra superior con el color de la organización actual,
     * eligiendo texto claro u oscuro según su luminosidad.
     */
    protected static function tenantTopbarCss(): string
    {
        $color = Filament::getTenant()?->color;

        if (! is_string($color) || ! preg_match('/^#([0-9a-f]{6})$/i', $color, $m)) {
            return '';
        }

        [$r, $g, $b] = array_map('hexdec', str_split($m[1], 2));
        $foreground = (0.299 * $r + 0.587 * $g + 0.114 * $b) > 150 ? '#111827' : '#ffffff';

        return ".fi-topbar { background-color: {$color} !important; --tb-fg: {$foreground}; }
            .fi-topbar, .fi-topbar :is(a, button, span, svg):not(.fi-dropdown-panel *, .fi-input-wrp *, .fi-global-search-field *, .fi-badge, .fi-badge *) { color: var(--tb-fg) !important; }
            .fi-topbar button:not(.fi-dropdown-panel *, .fi-input-wrp *):hover { background-color: color-mix(in oklab, var(--tb-fg) 15%, transparent) !important; }";
    }
}
