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
        'uses' => 0,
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

it('spends a single use pass with max_uses 1', function () {
    config()->set('livewire-gate.max_uses', 1);

    Captcha::markPassed();

    expect(Captcha::consume())->toBeTrue()
        ->and(Captcha::consume())->toBeFalse()
        ->and(Captcha::hasPassed())->toBeFalse()
        ->and(session()->has(CaptchaManager::SESSION_KEY))->toBeFalse();
});

it('allows five uses by default and rejects the sixth', function () {
    expect(Captcha::maxUses())->toBe(5);

    Captcha::markPassed();

    foreach (range(1, 5) as $use) {
        expect(Captcha::hasPassed())->toBeTrue()
            ->and(Captcha::consume())->toBeTrue();
    }

    expect(Captcha::hasPassed())->toBeFalse()
        ->and(Captcha::consume())->toBeFalse()
        ->and(session()->has(CaptchaManager::SESSION_KEY))->toBeFalse();
});

it('counts the spent uses in the session pass', function () {
    Captcha::markPassed();

    Captcha::consume();
    Captcha::consume();

    expect(session(CaptchaManager::SESSION_KEY.'.uses'))->toBe(2);
});

it('allows unlimited uses within the lifetime with max_uses 0', function () {
    config()->set('livewire-gate.max_uses', 0);

    Captcha::markPassed();

    foreach (range(1, 20) as $use) {
        expect(Captcha::consume())->toBeTrue();
    }

    expect(Captcha::hasPassed())->toBeTrue();

    $this->travel(Captcha::passTtl() + 1)->seconds();

    expect(Captcha::consume())->toBeFalse();
});

it('keeps the pass when single use is off', function () {
    config()->set('livewire-gate.single_use', false);

    Captcha::markPassed();

    expect(Captcha::consume())->toBeTrue()
        ->and(Captcha::consume())->toBeTrue()
        ->and(Captcha::hasPassed())->toBeTrue();
});

it('lets an explicit single_use false win over max_uses', function () {
    config()->set('livewire-gate.single_use', false);
    config()->set('livewire-gate.max_uses', 1);

    Captcha::markPassed();

    foreach (range(1, 10) as $use) {
        expect(Captcha::consume())->toBeTrue();
    }

    expect(Captcha::maxUses())->toBe(0)
        ->and(Captcha::hasPassed())->toBeTrue();
});

it('defers single_use true to max_uses', function () {
    config()->set('livewire-gate.single_use', true);
    config()->set('livewire-gate.max_uses', 2);

    Captcha::markPassed();

    expect(Captcha::consume())->toBeTrue()
        ->and(Captcha::consume())->toBeTrue()
        ->and(Captcha::consume())->toBeFalse();
});

it('treats a negative max_uses as strict', function () {
    config()->set('livewire-gate.max_uses', -3);

    Captcha::markPassed();

    expect(Captcha::maxUses())->toBe(1)
        ->and(Captcha::consume())->toBeTrue()
        ->and(Captcha::consume())->toBeFalse();
});

it('counts a legacy pass without a use counter from zero', function () {
    grantPass('turnstile');

    expect(session(CaptchaManager::SESSION_KEY))->not->toHaveKey('uses')
        ->and(Captcha::hasPassed())->toBeTrue();

    foreach (range(1, 5) as $use) {
        expect(Captcha::consume())->toBeTrue();
    }

    expect(Captcha::consume())->toBeFalse();
});

it('rejects a pass whose uses are already spent', function () {
    config()->set('livewire-gate.max_uses', 3);

    session()->put(CaptchaManager::SESSION_KEY, [
        'driver' => 'turnstile',
        'passed_at' => now()->getTimestamp(),
        'uses' => 3,
    ]);

    expect(Captcha::hasPassed())->toBeFalse()
        ->and(session()->has(CaptchaManager::SESSION_KEY))->toBeFalse();
});

it('lets the lifetime win over uses left', function () {
    config()->set('livewire-gate.pass_ttl', 120);

    Captcha::markPassed();
    Captcha::consume();

    $this->travel(121)->seconds();

    expect(Captcha::hasPassed())->toBeFalse()
        ->and(Captcha::consume())->toBeFalse();
});

it('spends no use of a pass bound to another driver', function () {
    useDriver('hcaptcha');
    useDriver('turnstile');

    Captcha::markPassed('hcaptcha');

    foreach (range(1, 6) as $attempt) {
        expect(Captcha::consume('turnstile'))->toBeFalse();
    }

    expect(session(CaptchaManager::SESSION_KEY.'.uses'))->toBe(0)
        ->and(Captcha::consume('hcaptcha'))->toBeTrue();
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
    config()->set('livewire-gate.max_uses', 1);

    expect(Captcha::hasPassed())->toBeFalse();

    Captcha::markPassed();

    expect(Captcha::consume())->toBeTrue()
        ->and(Captcha::consume())->toBeFalse();
});
