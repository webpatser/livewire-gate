<?php

namespace Webpatser\LivewireGate;

use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Webpatser\LivewireGate\Http\Middleware\EnsureCaptchaPassed;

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
}
