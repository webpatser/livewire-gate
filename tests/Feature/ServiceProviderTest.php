<?php

use Illuminate\Support\ServiceProvider;
use Webpatser\LivewireGate\GateServiceProvider;
use Webpatser\LivewireGate\Http\Middleware\EnsureCaptchaPassed;

it('merges the config', function () {
    expect(config('livewire-gate.default'))->toBe('turnstile')
        ->and(config('livewire-gate.pass_ttl'))->toBe(600)
        ->and(config('livewire-gate.max_uses'))->toBe(5)
        ->and(config('livewire-gate.single_use'))->toBeTrue()
        ->and(config('livewire-gate.timeout'))->toBe(5)
        ->and(config('livewire-gate.rate_limit'))->toBe(10)
        ->and(config('livewire-gate.drivers'))->toHaveKeys(['turnstile', 'hcaptcha', 'recaptcha'])
        ->and(config('livewire-gate.drivers.recaptcha.min_score'))->toBe(0.5);
});

it('registers the captcha middleware alias', function () {
    expect(app('router')->getMiddleware())->toHaveKey('captcha', EnsureCaptchaPassed::class);
});

it('registers the gate view and translation namespaces', function () {
    expect(app('view')->getFinder()->getHints())->toHaveKey('gate')
        ->and(app('translator')->getLoader()->namespaces())->toHaveKey('gate');
});

it('publishes config, views and translations under their tags', function (string $tag, string $target) {
    $paths = ServiceProvider::pathsToPublish(GateServiceProvider::class, $tag);

    expect(array_values($paths))->toBe([$target]);
})->with([
    'config' => ['gate-config', fn () => config_path('livewire-gate.php')],
    'views' => ['gate-views', fn () => resource_path('views/vendor/gate')],
    'lang' => ['gate-lang', fn () => lang_path('vendor/gate')],
]);
