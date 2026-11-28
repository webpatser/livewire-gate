<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Webpatser\LivewireGate\Facades\Captcha;
use Webpatser\LivewireGate\Verification;

it('is disabled without a secret key', function (string $driver) {
    config()->set('livewire-gate.default', $driver);

    expect(Captcha::enabled())->toBeFalse()
        ->and(Captcha::driver()->verify('token')->errorCodes)->toBe([Verification::MISSING_INPUT_SECRET]);

    Http::assertNothingSent();
})->with(siteverifyDrivers());

it('is enabled with a secret key', function (string $driver) {
    useDriver($driver);

    expect(Captcha::enabled())->toBeTrue()
        ->and(Captcha::siteKey())->toBe(FAKE_SITE_KEY)
        ->and(Captcha::driver()->name())->toBe($driver);
})->with(siteverifyDrivers());

it('passes on a successful siteverify response', function (string $driver, string $endpoint) {
    useDriver($driver);
    Http::fake([$endpoint => Http::response(['success' => true, 'hostname' => 'example.test'])]);

    $verification = Captcha::verify('widget-token', '203.0.113.7');

    expect($verification)->toBeInstanceOf(Verification::class)
        ->and($verification->passed)->toBeTrue()
        ->and($verification->errorCodes)->toBe([])
        ->and($verification->hostname)->toBe('example.test');

    Http::assertSent(fn (Request $request) => $request->url() === $endpoint
        && $request->method() === 'POST'
        && $request->isForm()
        && $request['secret'] === FAKE_SECRET_KEY
        && $request['response'] === 'widget-token'
        && $request['remoteip'] === '203.0.113.7');
})->with(siteverifyDrivers());

it('fails on success false and logs the error codes at debug', function (string $driver, string $endpoint) {
    useDriver($driver);
    Log::spy();
    Http::fake([$endpoint => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']])]);

    $verification = Captcha::verify('widget-token');

    expect($verification->passed)->toBeFalse()
        ->and($verification->failed())->toBeTrue()
        ->and($verification->errorCodes)->toBe(['invalid-input-response']);

    Log::shouldHaveReceived('debug')->once()->withArgs(
        fn (string $message, array $context) => $context['driver'] === $driver
            && $context['error_codes'] === ['invalid-input-response'],
    );
})->with(siteverifyDrivers());

it('fails closed on a timeout and uses the configured timeout', function (string $driver) {
    useDriver($driver);
    config()->set('livewire-gate.timeout', 3);
    Captcha::forgetDrivers();

    $options = null;

    Http::fake(function (Request $request, array $requestOptions) use (&$options) {
        $options = $requestOptions;

        throw new ConnectionException('cURL error 28: Operation timed out');
    });

    $verification = Captcha::verify('widget-token');

    expect($verification->passed)->toBeFalse()
        ->and($verification->errorCodes)->toBe([Verification::CONNECTION_FAILED])
        ->and($options['timeout'])->toBe(3);
})->with(siteverifyDrivers());

it('fails closed on a dropped connection', function (string $driver, string $endpoint) {
    useDriver($driver);
    Http::fake([$endpoint => Http::failedConnection()]);

    expect(Captcha::verify('widget-token')->errorCodes)->toBe([Verification::CONNECTION_FAILED]);
})->with(siteverifyDrivers());

it('fails closed on an unexpected response', function (string $driver, string $endpoint, mixed $response) {
    useDriver($driver);
    Http::fake([$endpoint => $response]);

    expect(Captcha::verify('widget-token')->errorCodes)->toBe([Verification::INVALID_RESPONSE]);
})->with(siteverifyDrivers())->with([
    'server error' => fn () => Http::response(['success' => true], 500),
    'not json' => fn () => Http::response('<html>maintenance</html>'),
    'no success field' => fn () => Http::response(['ok' => true]),
    'success not a boolean' => fn () => Http::response(['success' => 'true']),
]);

it('rejects an empty token without a request', function (string $driver) {
    useDriver($driver);

    expect(Captcha::verify('  ')->errorCodes)->toBe([Verification::MISSING_INPUT_RESPONSE]);

    Http::assertNothingSent();
})->with(siteverifyDrivers());

it('rejects an oversized token without a request', function (string $driver) {
    useDriver($driver);

    expect(Captcha::verify(str_repeat('a', 5000))->errorCodes)->toBe([Verification::INVALID_INPUT_RESPONSE]);

    Http::assertNothingSent();
})->with(siteverifyDrivers());

it('does not send the ip when send_ip is off', function (string $driver, string $endpoint) {
    useDriver($driver);
    config()->set('livewire-gate.send_ip', false);
    Captcha::forgetDrivers();
    Http::fake([$endpoint => Http::response(['success' => true])]);

    Captcha::verify('widget-token', '203.0.113.7');

    Http::assertSent(fn (Request $request) => ! isset($request['remoteip']));
})->with(siteverifyDrivers());

it('fails when the configured action does not match', function (string $driver, string $endpoint) {
    useDriver($driver, ['action' => 'login']);
    Http::fake([$endpoint => Http::response(['success' => true, 'action' => 'register'])]);

    expect(Captcha::verify('widget-token')->errorCodes)->toBe([Verification::ACTION_MISMATCH]);
})->with(siteverifyDrivers());

it('rejects turnstile tokens over 2048 characters', function () {
    useDriver('turnstile');

    expect(Captcha::verify(str_repeat('a', 2049))->errorCodes)->toBe([Verification::INVALID_INPUT_RESPONSE]);
});

it('sends the site key to hcaptcha', function () {
    useDriver('hcaptcha');
    Http::fake(['https://api.hcaptcha.com/siteverify' => Http::response(['success' => true])]);

    Captcha::verify('widget-token');

    Http::assertSent(fn (Request $request) => $request['sitekey'] === FAKE_SITE_KEY);
});

it('applies the recaptcha v3 minimum score', function (float $score, bool $passes) {
    useDriver('recaptcha', ['version' => 'v3', 'min_score' => 0.5]);
    Http::fake(['https://www.google.com/recaptcha/api/siteverify' => Http::response([
        'success' => true,
        'score' => $score,
        'action' => 'login',
    ])]);

    $verification = Captcha::verify('widget-token');

    expect($verification->passed)->toBe($passes)
        ->and($verification->score)->toBe($score)
        ->and($verification->errorCodes)->toBe($passes ? [] : [Verification::SCORE_TOO_LOW]);
})->with([
    'below' => [0.3, false],
    'at' => [0.5, true],
    'above' => [0.9, true],
]);

it('fails a recaptcha v3 response without a score', function () {
    useDriver('recaptcha', ['version' => 'v3']);
    Http::fake(['https://www.google.com/recaptcha/api/siteverify' => Http::response(['success' => true])]);

    expect(Captcha::verify('widget-token')->errorCodes)->toBe([Verification::SCORE_TOO_LOW]);
});

it('ignores the score for recaptcha v2', function () {
    useDriver('recaptcha', ['version' => 'v2']);
    Http::fake(['https://www.google.com/recaptcha/api/siteverify' => Http::response(['success' => true, 'score' => 0.1])]);

    expect(Captcha::verify('widget-token')->passed)->toBeTrue();
});

it('checks the recaptcha v3 action', function () {
    useDriver('recaptcha', ['version' => 'v3', 'action' => 'login']);
    Http::fake(['https://www.google.com/recaptcha/api/siteverify' => Http::response([
        'success' => true,
        'score' => 0.9,
        'action' => 'checkout',
    ])]);

    expect(Captcha::verify('widget-token')->errorCodes)->toBe([Verification::ACTION_MISMATCH]);
});

it('uses the recaptcha.net domain when configured', function () {
    useDriver('recaptcha', ['domain' => 'www.recaptcha.net']);
    Http::fake(['https://www.recaptcha.net/recaptcha/api/siteverify' => Http::response(['success' => true])]);

    expect(Captcha::verify('widget-token')->passed)->toBeTrue()
        ->and(Captcha::driver()->scriptUrl())->toStartWith('https://www.recaptcha.net/recaptcha/api.js');
});
