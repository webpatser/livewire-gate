<?php

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Http;
use Webpatser\LivewireGate\CaptchaManager;
use Webpatser\LivewireGate\Contracts\Driver;
use Webpatser\LivewireGate\Drivers\FakeDriver;
use Webpatser\LivewireGate\Drivers\HCaptchaDriver;
use Webpatser\LivewireGate\Drivers\ReCaptchaDriver;
use Webpatser\LivewireGate\Drivers\TurnstileDriver;
use Webpatser\LivewireGate\Facades\Captcha;
use Webpatser\LivewireGate\Verification;

it('defaults to turnstile', function () {
    expect(Captcha::getDefaultDriver())->toBe('turnstile')
        ->and(Captcha::driver())->toBeInstanceOf(TurnstileDriver::class);
});

it('resolves the built-in drivers', function (string $name, string $class) {
    expect(Captcha::driver($name))->toBeInstanceOf($class)
        ->and(Captcha::driver($name)->name())->toBe($name);
})->with([
    ['turnstile', TurnstileDriver::class],
    ['hcaptcha', HCaptchaDriver::class],
    ['recaptcha', ReCaptchaDriver::class],
]);

it('follows the configured default driver', function () {
    config()->set('livewire-gate.default', 'hcaptcha');

    expect(Captcha::driver())->toBeInstanceOf(HCaptchaDriver::class);
});

it('throws for an unknown driver', function () {
    Captcha::driver('nope');
})->throws(InvalidArgumentException::class);

it('registers custom drivers through extend', function () {
    config()->set('livewire-gate.drivers.custom', ['secret_key' => 'custom-secret']);

    $received = [];

    Captcha::extend('custom', function (Container $app, array $config, string $name) use (&$received): Driver {
        $received = [$config, $name];

        return new class($name, $config) extends TurnstileDriver {};
    });

    config()->set('livewire-gate.default', 'custom');

    expect(Captcha::driver()->name())->toBe('custom')
        ->and(Captcha::enabled())->toBeTrue()
        ->and($received[1])->toBe('custom')
        ->and($received[0]['secret_key'])->toBe('custom-secret')
        ->and($received[0]['timeout'])->toBe(5);
});

it('rejects a custom creator that returns no driver', function () {
    Captcha::extend('broken', fn () => new stdClass);

    Captcha::driver('broken');
})->throws(InvalidArgumentException::class, 'must implement');

it('is a singleton behind the facade', function () {
    expect(app(CaptchaManager::class))->toBe(app('livewire-gate'))
        ->and(Captcha::getFacadeRoot())->toBe(app(CaptchaManager::class));
});

it('fakes a passing verification without requests', function () {
    Captcha::fake();

    $verification = Captcha::verify('any-token');

    expect($verification->passed)->toBeTrue()
        ->and(Captcha::enabled())->toBeTrue()
        ->and(Captcha::siteKey())->toBe(FakeDriver::FAKE_SITE_KEY)
        ->and(Captcha::driver())->toBeInstanceOf(FakeDriver::class)
        ->and(Captcha::driver()->verifiedTokens())->toBe(['any-token']);

    Http::assertNothingSent();
});

it('fakes a failing verification without requests', function () {
    Captcha::fake(false);

    expect(Captcha::verify('any-token')->errorCodes)->toBe([Verification::FAKE_FAILURE]);

    Http::assertNothingSent();
});

it('keeps the real site key and widget shape when faked', function () {
    useDriver('recaptcha', ['version' => 'v3']);
    Captcha::fake();

    expect(Captcha::siteKey())->toBe(FAKE_SITE_KEY)
        ->and(Captcha::driver()->invisible())->toBeTrue()
        ->and(Captcha::driver()->widget()['driver'])->toBe('recaptcha')
        ->and(Captcha::verify('any-token')->score)->toBe(1.0);
});
