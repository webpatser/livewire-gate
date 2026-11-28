<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidatorInstance;
use Webpatser\LivewireGate\Drivers\TurnstileDriver;
use Webpatser\LivewireGate\Facades\Captcha as CaptchaFacade;
use Webpatser\LivewireGate\Rules\Captcha;

function validateCaptcha(mixed $value, ?string $driver = null): ValidatorInstance
{
    return Validator::make(['captcha' => $value], ['captcha' => [new Captcha($driver)]]);
}

it('passes when the provider confirms the token', function () {
    useDriver('turnstile');
    Http::fake([TurnstileDriver::ENDPOINT => Http::response(['success' => true])]);

    expect(validateCaptcha('widget-token')->passes())->toBeTrue();

    Http::assertSent(fn (Request $request) => $request['response'] === 'widget-token'
        && $request['remoteip'] === '127.0.0.1');
});

it('fails when the provider rejects the token', function () {
    useDriver('turnstile');
    Http::fake([TurnstileDriver::ENDPOINT => Http::response(['success' => false, 'error-codes' => ['timeout-or-duplicate']])]);

    $validator = validateCaptcha('widget-token');

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('captcha'))->toBe('The security check failed. Please try again.');
});

it('fails for a missing or non string token without a request', function (mixed $value) {
    useDriver('turnstile');

    expect(validateCaptcha($value)->fails())->toBeTrue();

    Http::assertNothingSent();
})->with([
    'empty' => '',
    'null' => null,
    'array' => [['a']],
    'number' => 123,
]);

it('passes everything when the driver is disabled', function () {
    expect(validateCaptcha('anything')->passes())->toBeTrue();

    Http::assertNothingSent();
});

it('verifies with the named driver', function () {
    useDriver('turnstile');
    useDriver('hcaptcha');
    config()->set('livewire-gate.default', 'turnstile');
    Http::fake(['https://api.hcaptcha.com/siteverify' => Http::response(['success' => true])]);

    expect(validateCaptcha('widget-token', 'hcaptcha')->passes())->toBeTrue();
});

it('follows the fake', function (bool $passes) {
    CaptchaFacade::fake($passes);

    expect(validateCaptcha('widget-token')->passes())->toBe($passes);

    Http::assertNothingSent();
})->with([
    'passing' => true,
    'failing' => false,
]);
