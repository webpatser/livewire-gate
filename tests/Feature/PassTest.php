<?php

use Illuminate\Support\Facades\Log;
use Webpatser\LivewireGate\CaptchaManager;
use Webpatser\LivewireGate\Facades\Captcha;

beforeEach(function () {
    useDriver('turnstile');
});

it('has no pass by default', function () {
    expect(Captcha::hasPassed())->toBeFalse()
        ->and(Captcha::consume())->toBeFalse();
});

it('stores a pass bound to the driver with a timestamp', function () {
    $this->freezeTime();

    Captcha::markPassed();

    expect(session(CaptchaManager::SESSION_KEY))->toBe([
        'driver' => 'turnstile',
        'passed_at' => now()->getTimestamp(),
    ])->and(Captcha::hasPassed())->toBeTrue();
});

it('expires the pass after the configured lifetime', function () {
    config()->set('livewire-gate.pass_ttl', 120);

    Captcha::markPassed();

    $this->travel(120)->seconds();
    expect(Captcha::hasPassed())->toBeTrue();

    $this->travel(1)->seconds();
    expect(Captcha::hasPassed())->toBeFalse()
        ->and(session()->has(CaptchaManager::SESSION_KEY))->toBeFalse();
});

it('uses a ten minute lifetime by default', function () {
    Captcha::markPassed();

    $this->travel(600)->seconds();
    expect(Captcha::hasPassed())->toBeTrue();

    $this->travel(1)->seconds();
    expect(Captcha::hasPassed())->toBeFalse();
});

it('rejects a pass from the future', function () {
    grantPass('turnstile', now()->addMinute()->getTimestamp());

    expect(Captcha::hasPassed())->toBeFalse();
});

it('spends a single use pass', function () {
    Captcha::markPassed();

    expect(Captcha::consume())->toBeTrue()
        ->and(Captcha::consume())->toBeFalse()
        ->and(Captcha::hasPassed())->toBeFalse();
});

it('keeps the pass when single use is off', function () {
    config()->set('livewire-gate.single_use', false);

    Captcha::markPassed();

    expect(Captcha::consume())->toBeTrue()
        ->and(Captcha::consume())->toBeTrue()
        ->and(Captcha::hasPassed())->toBeTrue();
});

it('forgets the pass', function () {
    Captcha::markPassed();
    Captcha::forget();

    expect(Captcha::hasPassed())->toBeFalse();
});

it('binds the pass to the driver that granted it', function () {
    useDriver('hcaptcha');
    useDriver('turnstile');

    Captcha::markPassed('hcaptcha');

    expect(Captcha::hasPassed())->toBeFalse()
        ->and(Captcha::hasPassed('hcaptcha'))->toBeTrue()
        ->and(Captcha::consume('turnstile'))->toBeFalse()
        ->and(Captcha::consume('hcaptcha'))->toBeTrue();
});

it('lets everything through when the driver is disabled', function () {
    config()->set('livewire-gate.drivers.turnstile.secret_key', null);
    Captcha::forgetDrivers();

    expect(Captcha::hasPassed())->toBeTrue()
        ->and(Captcha::consume())->toBeTrue()
        ->and(Captcha::consume())->toBeTrue();
});

it('warns once in production when the driver is disabled', function () {
    config()->set('livewire-gate.drivers.turnstile.secret_key', null);
    Captcha::forgetDrivers();
    $this->app['env'] = 'production';
    Log::spy();

    Captcha::hasPassed();
    Captcha::hasPassed();

    Log::shouldHaveReceived('warning')->once();
});

it('does not warn outside production', function () {
    config()->set('livewire-gate.drivers.turnstile.secret_key', null);
    Captcha::forgetDrivers();
    Log::spy();

    Captcha::hasPassed();

    Log::shouldNotHaveReceived('warning');
});

it('uses the session pass with a faked driver', function () {
    config()->set('livewire-gate.drivers.turnstile.secret_key', null);
    Captcha::forgetDrivers();
    Captcha::fake();

    expect(Captcha::hasPassed())->toBeFalse();

    Captcha::markPassed();

    expect(Captcha::consume())->toBeTrue()
        ->and(Captcha::consume())->toBeFalse();
});
