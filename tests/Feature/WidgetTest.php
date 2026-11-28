<?php

use Illuminate\Support\Facades\App;
use Webpatser\LivewireGate\Facades\Captcha;

it('returns the script url per driver', function (string $driver, array $overrides, string $url) {
    useDriver($driver, $overrides);

    expect(Captcha::driver()->scriptUrl())->toBe($url);
})->with([
    'turnstile' => ['turnstile', [], 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'],
    'hcaptcha' => ['hcaptcha', [], 'https://js.hcaptcha.com/1/api.js?render=explicit'],
    'recaptcha v2' => ['recaptcha', [], 'https://www.google.com/recaptcha/api.js?render=explicit'],
    'recaptcha v3' => ['recaptcha', ['version' => 'v3'], 'https://www.google.com/recaptcha/api.js?render='.FAKE_SITE_KEY],
]);

it('returns the csp hosts per driver', function (string $driver, array $hosts) {
    useDriver($driver);

    expect(Captcha::cspHosts())->toBe($hosts);
})->with([
    'turnstile' => ['turnstile', [
        'script-src' => ['https://challenges.cloudflare.com'],
        'frame-src' => ['https://challenges.cloudflare.com'],
        'connect-src' => [],
    ]],
    'hcaptcha' => ['hcaptcha', [
        'script-src' => ['https://hcaptcha.com', 'https://*.hcaptcha.com'],
        'frame-src' => ['https://hcaptcha.com', 'https://*.hcaptcha.com'],
        'connect-src' => ['https://hcaptcha.com', 'https://*.hcaptcha.com'],
        'style-src' => ['https://hcaptcha.com', 'https://*.hcaptcha.com'],
    ]],
    'recaptcha' => ['recaptcha', [
        'script-src' => ['https://www.google.com/recaptcha/', 'https://www.gstatic.com/recaptcha/'],
        'frame-src' => ['https://www.google.com/recaptcha/', 'https://recaptcha.google.com/recaptcha/'],
        'connect-src' => ['https://www.google.com/recaptcha/'],
    ]],
]);

it('returns csp hosts for a named driver', function () {
    expect(Captcha::cspHosts('hcaptcha'))->toHaveKeys(['script-src', 'frame-src', 'connect-src']);
});

it('marks only recaptcha v3 as invisible', function (string $driver, array $overrides, bool $invisible) {
    useDriver($driver, $overrides);

    expect(Captcha::driver()->invisible())->toBe($invisible)
        ->and(Captcha::driver()->widget()['invisible'])->toBe($invisible);
})->with([
    'turnstile' => ['turnstile', [], false],
    'hcaptcha' => ['hcaptcha', [], false],
    'recaptcha v2' => ['recaptcha', [], false],
    'recaptcha v3' => ['recaptcha', ['version' => 'v3'], true],
]);

it('hands plain widget data to the page', function () {
    useDriver('turnstile');
    config()->set('livewire-gate.theme', 'dark');
    config()->set('livewire-gate.size', 'compact');
    Captcha::forgetDrivers();
    App::setLocale('nl');

    $widget = Captcha::driver()->widget();

    expect($widget)->toBe([
        'driver' => 'turnstile',
        'siteKey' => FAKE_SITE_KEY,
        'scriptUrl' => 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit',
        'theme' => 'dark',
        'size' => 'compact',
        'language' => 'nl',
        'action' => null,
        'invisible' => false,
    ])->and(json_decode(json_encode($widget), true))->toBe($widget);
});

it('lets a driver override the shared widget settings', function () {
    useDriver('hcaptcha', ['theme' => 'light', 'language' => 'de']);
    config()->set('livewire-gate.theme', 'dark');
    Captcha::forgetDrivers();

    expect(Captcha::driver()->widget())
        ->theme->toBe('light')
        ->language->toBe('de');
});

it('adds version and action to the recaptcha widget', function () {
    useDriver('recaptcha', ['version' => 'v3', 'action' => 'login']);

    expect(Captcha::driver()->widget())
        ->version->toBe(3)
        ->action->toBe('login')
        ->invisible->toBeTrue();
});
