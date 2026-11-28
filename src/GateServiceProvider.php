<?php

namespace Webpatser\LivewireGate;

use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Webpatser\LivewireGate\Drivers\AltchaDriver;
use Webpatser\LivewireGate\Http\Controllers\AltchaChallengeController;
use Webpatser\LivewireGate\Http\Middleware\EnsureCaptchaPassed;
use Webpatser\LivewireGate\Livewire\GateCaptcha;

class GateServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/livewire-gate.php', 'livewire-gate');

        $this->app->singleton(CaptchaManager::class, fn ($app): CaptchaManager => new CaptchaManager($app));
        $this->app->alias(CaptchaManager::class, 'livewire-gate');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'gate');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'gate');

        $this->app->make(Router::class)->aliasMiddleware('captcha', EnsureCaptchaPassed::class);

        Livewire::component('gate-captcha', GateCaptcha::class);

        $this->registerAltchaRoute();

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/livewire-gate.php' => config_path('livewire-gate.php'),
            ], 'gate-config');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/gate'),
            ], 'gate-views');

            $this->publishes([
                __DIR__.'/../lang' => lang_path('vendor/gate'),
            ], 'gate-lang');
        }
    }

    /**
     * The ALTCHA challenge endpoint, only when that driver has its HMAC key.
     */
    protected function registerAltchaRoute(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        $driver = new AltchaDriver('altcha', $this->app->make(CaptchaManager::class)->configFor('altcha'));

        if (! $driver->enabled()) {
            return;
        }

        $throttle = (string) config('livewire-gate.drivers.altcha.challenge_throttle', '30,1');

        $router = $this->app->make(Router::class);

        $router->get($driver->challengePath(), AltchaChallengeController::class)
            ->middleware($throttle !== '' ? ['throttle:'.$throttle] : [])
            ->name(AltchaDriver::ROUTE_NAME);

        $router->getRoutes()->refreshNameLookups();
    }
}
