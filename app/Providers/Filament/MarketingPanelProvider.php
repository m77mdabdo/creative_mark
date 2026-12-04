<?php

namespace App\Providers\Filament;

use App\Auth\EmailSignInCode;
use App\Filament\Marketing\Pages\Dashboard;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetMarketingLocale;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Media buyers' dashboard (docs/media-buying/ARCHITECTURE.md): tracking tags, landing pages, campaign leads and
 * reports. Separate from the staff dashboard: entry needs marketing.access (User::canAccessPanel), which content and
 * sales roles do not have, and media buyers do not have admin.access. Same sign-in code (MFA) as the staff dashboard.
 */
class MarketingPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('marketing')
            ->path(config('marketing.path'))
            ->login()
            ->passwordReset()
            ->profile(isSimple: false)
            // Every sign-in is finished with a one-time code emailed to the person signing in.
            ->multiFactorAuthentication([EmailSignInCode::make()], isRequired: true)
            ->brandName('Creative Mark · Marketing')
            ->brandLogo(asset('brand/wordmark-gold.png'))
            ->brandLogoHeight('2.4rem')
            ->favicon(asset('brand/wordmark-gold.png'))
            ->darkMode(true)
            ->defaultThemeMode(ThemeMode::Light)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->colors([
                'primary' => Color::hex('#EBBD6C'),
                'gray' => Color::Zinc,
            ])
            ->sidebarCollapsibleOnDesktop()
            // Language switch (Arabic / English) next to the user menu
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn () => Blade::render('filament.locale-switch'))
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->discoverResources(in: app_path('Filament/Marketing/Resources'), for: 'App\Filament\Marketing\Resources')
            ->discoverPages(in: app_path('Filament/Marketing/Pages'), for: 'App\Filament\Marketing\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Marketing/Widgets'), for: 'App\Filament\Marketing\Widgets')
            ->widgets([])
            ->middleware([
                SecurityHeaders::class,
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
                SetMarketingLocale::class,
            ]);
    }
}
