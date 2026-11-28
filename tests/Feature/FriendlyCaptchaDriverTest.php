<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Webpatser\LivewireGate\Drivers\FriendlyCaptchaDriver;
use Webpatser\LivewireGate\Facades\Captcha;
use Webpatser\LivewireGate\Rules\Captcha as CaptchaRule;
use Webpatser\LivewireGate\Verification;

it('is disabled without an api key', function () {
    config()->set('livewire-gate.default', 'friendlycaptcha');

    expect(Captcha::enabled())->toBeFalse()
        ->and(Captcha::verify('token')->errorCodes)->toBe([Verification::MISSING_INPUT_SECRET]);

    Http::assertNothingSent();
});

it('is enabled with an api key', function () {
    useDriver('friendlycaptcha');

    expect(Captcha::enabled())->toBeTrue()
        ->and(Captcha::siteKey())->toBe(FAKE_SITE_KEY)
        ->and(Captcha::driver()->name())->toBe('friendlycaptcha');
});

it('reads its keys from the documented environment variables', function () {
    expect(file_get_contents(__DIR__.'/../../config/livewire-gate.php'))
        ->toContain("env('FRIENDLY_CAPTCHA_SITE_KEY')")
        ->toContain("env('FRIENDLY_CAPTCHA_API_KEY')");
});

it('passes on success and sends the key as a header, not in the body', function () {
    useDriver('friendlycaptcha');
    Http::fake([FriendlyCaptchaDriver::ENDPOINT => Http::response([
        'success' => true,
        'data' => [
            'event_id' => 'ev_test',
            'challenge' => ['timestamp' => '2026-11-28T12:00:00Z', 'origin' => 'https://example.test'],
            'risk_intelligence' => null,
        ],
    ])]);

    $verification = Captcha::verify('widget-response', '203.0.113.7');

    expect($verification->passed)->toBeTrue()
        ->and($verification->errorCodes)->toBe([])
        ->and($verification->hostname)->toBe('example.test');

    Http::assertSent(fn (Request $request) => $request->url() === FriendlyCaptchaDriver::ENDPOINT
        && $request->method() === 'POST'
        && $request->isForm()
        && $request->hasHeader('X-API-Key', FAKE_SECRET_KEY)
        && $request['response'] === 'widget-response'
        && $request['sitekey'] === FAKE_SITE_KEY
        && ! isset($request['secret'])
        && ! isset($request['remoteip']));
});

it('passes without an origin in the response', function () {
    useDriver('friendlycaptcha');
    Http::fake([FriendlyCaptchaDriver::ENDPOINT => Http::response([
        'success' => true,
        'data' => ['challenge' => ['timestamp' => '2026-11-28T12:00:00Z', 'origin' => '']],
    ])]);

    expect(Captcha::verify('widget-response'))
        ->passed->toBeTrue()
        ->hostname->toBeNull();
});

it('fails with the error code of a rejected response and logs it', function (string $code) {
    useDriver('friendlycaptcha');
    Log::spy();
    Http::fake([FriendlyCaptchaDriver::ENDPOINT => Http::response([
        'success' => false,
        'error' => ['error_code' => $code, 'detail' => 'rejected'],
    ])]);

    expect(Captcha::verify('widget-response'))
        ->passed->toBeFalse()
        ->errorCodes->toBe([$code]);

    Log::shouldHaveReceived('debug')->once()->withArgs(
        fn (string $message, array $context) => $context['driver'] === 'friendlycaptcha'
            && $context['error_codes'] === [$code],
    );
})->with(['response_invalid', 'response_timeout', 'response_duplicate']);

it('fails closed on a non-200 answer', function (int $status, string $code) {
    useDriver('friendlycaptcha');
    Http::fake([FriendlyCaptchaDriver::ENDPOINT => Http::response([
        'success' => false,
        'error' => ['error_code' => $code, 'detail' => 'misconfigured'],
    ], $status)]);

    expect(Captcha::verify('widget-response')->errorCodes)->toBe([Verification::INVALID_RESPONSE]);
})->with([
    'auth invalid' => [401, 'auth_invalid'],
    'sitekey invalid' => [400, 'sitekey_invalid'],
    'server error' => [500, 'internal'],
]);

it('fails closed on a timeout and uses the configured timeout', function () {
    useDriver('friendlycaptcha');
    config()->set('livewire-gate.timeout', 3);
    Captcha::forgetDrivers();

    $options = null;

    Http::fake(function (Request $request, array $requestOptions) use (&$options) {
        $options = $requestOptions;

        throw new ConnectionException('cURL error 28: Operation timed out');
    });

    expect(Captcha::verify('widget-response')->errorCodes)->toBe([Verification::CONNECTION_FAILED])
        ->and($options['timeout'])->toBe(3);
});

it('fails closed on a dropped connection', function () {
    useDriver('friendlycaptcha');
    Http::fake([FriendlyCaptchaDriver::ENDPOINT => Http::failedConnection()]);

    expect(Captcha::verify('widget-response')->errorCodes)->toBe([Verification::CONNECTION_FAILED]);
});

it('rejects an empty or oversized response without a request', function (string $token, string $code) {
    useDriver('friendlycaptcha');

    expect(Captcha::verify($token)->errorCodes)->toBe([$code]);

    Http::assertNothingSent();
})->with([
    'empty' => ['  ', Verification::MISSING_INPUT_RESPONSE],
    'over 16 KB' => [str_repeat('a', 16385), Verification::INVALID_INPUT_RESPONSE],
]);

it('verifies against the eu endpoint when configured', function () {
    useDriver('friendlycaptcha', ['api_endpoint' => 'eu']);
    Http::fake([FriendlyCaptchaDriver::EU_ENDPOINT => Http::response(['success' => true, 'data' => []])]);

    expect(Captcha::verify('widget-response')->passed)->toBeTrue();

    Http::assertSent(fn (Request $request) => $request->url() === FriendlyCaptchaDriver::EU_ENDPOINT);
});

it('returns the script url and csp hosts', function (array $overrides, array $hosts) {
    useDriver('friendlycaptcha', $overrides);

    expect(Captcha::driver()->scriptUrl())->toBe($overrides['script_url'] ?? FriendlyCaptchaDriver::SCRIPT_URL)
        ->and(Captcha::cspHosts())->toBe($hosts);
})->with([
    'global' => [[], [
        'script-src' => ['https://cdn.jsdelivr.net'],
        'frame-src' => ['https://*.frcapi.com'],
        'connect-src' => [],
    ]],
    'eu' => [['api_endpoint' => 'eu'], [
        'script-src' => ['https://cdn.jsdelivr.net'],
        'frame-src' => ['https://*.frcapi.com'],
        'connect-src' => [],
    ]],
    'custom endpoint and self-hosted script' => [
        ['api_endpoint' => 'https://captcha.example.test:8443/api/v2/captcha', 'script_url' => '/vendor/frc/site.min.js'],
        [
            'script-src' => [],
            'frame-src' => ['https://captcha.example.test:8443'],
            'connect-src' => [],
        ],
    ],
]);

it('hands plain widget data to the page', function () {
    useDriver('friendlycaptcha', ['api_endpoint' => 'eu']);
    config()->set('livewire-gate.theme', 'dark');
    Captcha::forgetDrivers();
    App::setLocale('nl');

    $widget = Captcha::driver()->widget();

    expect($widget)->toBe([
        'driver' => 'friendlycaptcha',
        'siteKey' => FAKE_SITE_KEY,
        'scriptUrl' => FriendlyCaptchaDriver::SCRIPT_URL,
        'theme' => 'dark',
        'size' => 'normal',
        'language' => 'nl',
        'action' => null,
        'invisible' => false,
        'apiEndpoint' => 'eu',
        'startMode' => 'auto',
        'scriptModule' => true,
    ])->and(json_decode(json_encode($widget), true))->toBe($widget);
});

it('falls back to auto for an unknown start mode', function () {
    useDriver('friendlycaptcha', ['start' => 'whenever']);

    expect(Captcha::driver()->widget()['startMode'])->toBe('auto');
});

it('protects a route through the middleware', function () {
    useDriver('friendlycaptcha');
    Route::post('/protected-frc', fn () => 'frc content')->middleware(['web', 'captcha:friendlycaptcha']);

    $this->from('/form')->post('/protected-frc')->assertRedirect('/form')->assertSessionHasErrors('captcha');

    Captcha::markPassed('friendlycaptcha');

    $this->post('/protected-frc')->assertOk()->assertSee('frc content');
});

it('validates through the rule', function (bool $success) {
    useDriver('friendlycaptcha');
    Http::fake([FriendlyCaptchaDriver::ENDPOINT => Http::response($success
        ? ['success' => true, 'data' => []]
        : ['success' => false, 'error' => ['error_code' => 'response_invalid']])]);

    $validator = Validator::make(['captcha' => 'widget-response'], ['captcha' => [new CaptchaRule('friendlycaptcha')]]);

    expect($validator->passes())->toBe($success);
})->with(['valid' => true, 'invalid' => false]);

it('follows the fake', function () {
    config()->set('livewire-gate.default', 'friendlycaptcha');
    Captcha::fake();

    expect(Captcha::enabled())->toBeTrue()
        ->and(Captcha::verify('anything')->passed)->toBeTrue();

    Http::assertNothingSent();
});
