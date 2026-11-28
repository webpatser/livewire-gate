<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Webpatser\LivewireGate\Drivers\AltchaDriver;
use Webpatser\LivewireGate\Facades\Captcha;
use Webpatser\LivewireGate\GateServiceProvider;
use Webpatser\LivewireGate\Rules\Captcha as CaptchaRule;
use Webpatser\LivewireGate\Verification;

const ALTCHA_TEST_HMAC_KEY = 'test-hmac-key-not-real';

const ALTCHA_TEST_PATH = '/livewire-gate/altcha/challenge';

beforeEach(function () {
    config()->set('cache.default', 'array');
});

/**
 * Configure ALTCHA as the default driver and register its route the way the
 * service provider does at boot.
 *
 * @param  array<string, mixed>  $overrides
 */
function enableAltcha(array $overrides = []): void
{
    useDriver('altcha', ['hmac_key' => ALTCHA_TEST_HMAC_KEY, 'complexity' => 50, ...$overrides]);

    $provider = app()->getProvider(GateServiceProvider::class);

    (fn () => $this->registerAltchaRoute())->call($provider);
}

/**
 * @return array{algorithm: string, challenge: string, maxnumber: int, salt: string, signature: string}
 */
function altchaChallenge(): array
{
    return (new AltchaDriver('altcha', app('livewire-gate')->configFor('altcha')))->createChallenge();
}

/**
 * Brute force the challenge like the widget does and build its payload.
 *
 * @param  array<string, mixed>  $challenge
 * @param  array<string, mixed>  $overrides
 */
function solveAltcha(array $challenge, array $overrides = []): string
{
    $number = null;

    for ($n = 0; $n <= $challenge['maxnumber']; $n++) {
        if (hash('sha256', $challenge['salt'].$n) === $challenge['challenge']) {
            $number = $n;

            break;
        }
    }

    return base64_encode(json_encode([
        'algorithm' => $challenge['algorithm'],
        'challenge' => $challenge['challenge'],
        'number' => $number,
        'salt' => $challenge['salt'],
        'signature' => $challenge['signature'],
        'took' => 12,
        ...$overrides,
    ]));
}

it('is disabled without an hmac key and registers no route', function () {
    config()->set('livewire-gate.default', 'altcha');

    expect(Captcha::enabled())->toBeFalse()
        ->and(Captcha::verify('token')->errorCodes)->toBe([Verification::MISSING_INPUT_SECRET])
        ->and(Route::has(AltchaDriver::ROUTE_NAME))->toBeFalse();

    $this->getJson(ALTCHA_TEST_PATH)->assertNotFound();
});

it('is enabled with an hmac key and has no site key', function () {
    enableAltcha();

    expect(Captcha::enabled())->toBeTrue()
        ->and(Captcha::siteKey())->toBeNull()
        ->and(Captcha::driver()->name())->toBe('altcha');
});

it('serves a signed challenge with an expiry in the salt', function () {
    $this->freezeTime();
    enableAltcha();

    $response = $this->getJson(ALTCHA_TEST_PATH)
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonStructure(['algorithm', 'challenge', 'maxnumber', 'salt', 'signature']);

    $challenge = $response->json();

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($challenge['algorithm'])->toBe('SHA-256')
        ->and($challenge['maxnumber'])->toBe(50)
        ->and($challenge['challenge'])->toMatch('/^[0-9a-f]{64}$/')
        ->and($challenge['salt'])->toMatch('/^[0-9a-f]{24}\?expires=\d+&$/')
        ->and($challenge['signature'])->toBe(hash_hmac('sha256', $challenge['challenge'], ALTCHA_TEST_HMAC_KEY))
        ->and((int) str($challenge['salt'])->between('expires=', '&')->toString())->toBe(now()->getTimestamp() + 1200);

    expect(Captcha::verify(solveAltcha($challenge))->passed)->toBeTrue();
});

it('serves fresh challenges', function () {
    enableAltcha();

    expect($this->getJson(ALTCHA_TEST_PATH)->json('salt'))->not->toBe($this->getJson(ALTCHA_TEST_PATH)->json('salt'));
});

it('registers a named route on a configurable path', function () {
    enableAltcha(['challenge_path' => 'captcha/altcha/']);

    expect(Route::has(AltchaDriver::ROUTE_NAME))->toBeTrue()
        ->and(route(AltchaDriver::ROUTE_NAME))->toBe(url('/captcha/altcha'))
        ->and(Route::getRoutes()->getByName(AltchaDriver::ROUTE_NAME)->methods())->toContain('GET');

    $this->getJson('/captcha/altcha')->assertOk();
    $this->getJson(ALTCHA_TEST_PATH)->assertNotFound();
});

it('throttles the challenge route', function () {
    enableAltcha(['challenge_throttle' => '2,1']);

    $this->getJson(ALTCHA_TEST_PATH)->assertOk();
    $this->getJson(ALTCHA_TEST_PATH)->assertOk();
    $this->getJson(ALTCHA_TEST_PATH)->assertTooManyRequests();
});

it('answers 404 once the key is gone', function () {
    enableAltcha();
    config()->set('livewire-gate.drivers.altcha.hmac_key', null);

    $this->getJson(ALTCHA_TEST_PATH)->assertNotFound();
});

it('verifies a valid solution through the facade', function () {
    enableAltcha();

    $verification = Captcha::verify(solveAltcha(altchaChallenge()));

    expect($verification->passed)->toBeTrue()
        ->and($verification->errorCodes)->toBe([]);

    Http::assertNothingSent();
});

it('rejects a wrong number', function () {
    enableAltcha();
    $challenge = altchaChallenge();
    $number = json_decode(base64_decode(solveAltcha($challenge)), true)['number'];

    expect(Captcha::verify(solveAltcha($challenge, ['number' => $number + 1]))->errorCodes)
        ->toBe([Verification::INVALID_INPUT_RESPONSE]);
});

it('rejects a tampered solution', function (string $tamper) {
    enableAltcha();
    $c = altchaChallenge();

    $overrides = match ($tamper) {
        'signature' => ['signature' => strrev($c['signature'])],
        'signature from another key' => ['signature' => hash_hmac('sha256', $c['challenge'], 'other-key')],
        'later expiry in the salt' => ['salt' => preg_replace('/expires=\d+/', 'expires=9999999999', $c['salt'])],
        'other algorithm' => ['algorithm' => 'SHA-1'],
        'uppercase challenge' => ['challenge' => strtoupper($c['challenge'])],
    };

    expect(Captcha::verify(solveAltcha($c, $overrides))->errorCodes)
        ->toBe([Verification::INVALID_INPUT_RESPONSE]);
})->with([
    'signature',
    'signature from another key',
    'later expiry in the salt',
    'other algorithm',
    'uppercase challenge',
]);

it('rejects a self-made challenge signed with another key', function () {
    enableAltcha();
    $salt = bin2hex(random_bytes(12)).'?expires='.(now()->getTimestamp() + 600).'&';
    $challenge = hash('sha256', $salt.'7');

    $token = solveAltcha([
        'algorithm' => 'SHA-256',
        'challenge' => $challenge,
        'maxnumber' => 50,
        'salt' => $salt,
        'signature' => hash_hmac('sha256', $challenge, 'attacker-key'),
    ]);

    expect(Captcha::verify($token)->errorCodes)->toBe([Verification::INVALID_INPUT_RESPONSE]);
});

it('rejects a malformed payload', function (string $token) {
    enableAltcha();

    expect(Captcha::verify($token)->errorCodes)->toBe([Verification::INVALID_INPUT_RESPONSE]);
})->with([
    'not base64' => '%%%not-base64%%%',
    'not json' => base64_encode('not json'),
    'json scalar' => base64_encode('"string"'),
    'missing fields' => base64_encode(json_encode(['algorithm' => 'SHA-256'])),
    'number as string' => fn () => base64_encode(json_encode(['algorithm' => 'SHA-256', 'challenge' => 'a', 'number' => '1', 'salt' => 's', 'signature' => 'x'])),
    'negative number' => fn () => base64_encode(json_encode(['algorithm' => 'SHA-256', 'challenge' => 'a', 'number' => -1, 'salt' => 's', 'signature' => 'x'])),
    'oversized' => str_repeat('a', 4096),
]);

it('rejects an empty token', function () {
    enableAltcha();

    expect(Captcha::verify('  ')->errorCodes)->toBe([Verification::MISSING_INPUT_RESPONSE]);
});

it('rejects an expired challenge', function () {
    enableAltcha(['expiry' => 300]);
    $token = solveAltcha(altchaChallenge());

    $this->travel(301)->seconds();

    expect(Captcha::verify($token)->errorCodes)->toBe([AltchaDriver::EXPIRED]);
});

it('accepts a challenge just before it expires', function () {
    enableAltcha(['expiry' => 300]);
    $token = solveAltcha(altchaChallenge());

    $this->travel(299)->seconds();

    expect(Captcha::verify($token)->passed)->toBeTrue();
});

it('rejects a replayed solution until the challenge expires', function () {
    enableAltcha(['expiry' => 300]);
    $token = solveAltcha(altchaChallenge());

    expect(Captcha::verify($token)->passed)->toBeTrue()
        ->and(Captcha::verify($token)->errorCodes)->toBe([AltchaDriver::REPLAYED]);

    $this->travel(200)->seconds();

    expect(Captcha::verify($token)->errorCodes)->toBe([AltchaDriver::REPLAYED]);

    $this->travel(101)->seconds();

    expect(Captcha::verify($token)->errorCodes)->toBe([AltchaDriver::EXPIRED]);
});

it('does not spend a solution on a failed verification', function () {
    enableAltcha();
    $challenge = altchaChallenge();

    Captcha::verify(solveAltcha($challenge, ['signature' => 'forged']));

    expect(Captcha::verify(solveAltcha($challenge))->passed)->toBeTrue();
});

it('returns the script url and csp hosts', function (array $overrides, string $url, array $hosts) {
    enableAltcha($overrides);

    expect(Captcha::driver()->scriptUrl())->toBe($url)
        ->and(Captcha::cspHosts())->toBe($hosts);
})->with([
    'jsdelivr' => [[], AltchaDriver::SCRIPT_URL, [
        'script-src' => ['https://cdn.jsdelivr.net'],
        'frame-src' => [],
        'connect-src' => [],
    ]],
    'self-hosted' => [['script_url' => '/vendor/altcha/altcha.min.js'], '/vendor/altcha/altcha.min.js', [
        'script-src' => [],
        'frame-src' => [],
        'connect-src' => [],
    ]],
]);

it('hands plain widget data with the challenge url to the page', function () {
    enableAltcha();
    config()->set('livewire-gate.theme', 'dark');
    Captcha::forgetDrivers();
    app()->setLocale('de');

    $widget = Captcha::driver()->widget();

    expect($widget)->toBe([
        'driver' => 'altcha',
        'siteKey' => null,
        'scriptUrl' => AltchaDriver::SCRIPT_URL,
        'theme' => 'dark',
        'size' => 'normal',
        'language' => 'de',
        'action' => null,
        'invisible' => false,
        'challengeUrl' => url(ALTCHA_TEST_PATH),
        'scriptModule' => true,
    ])->and(json_decode(json_encode($widget), true))->toBe($widget);
});

it('protects a route through the middleware', function () {
    enableAltcha();
    Route::post('/protected-altcha', fn () => 'altcha content')->middleware(['web', 'captcha:altcha']);

    $this->from('/form')->post('/protected-altcha')->assertRedirect('/form')->assertSessionHasErrors('captcha');

    expect(Captcha::verify(solveAltcha(altchaChallenge()))->passed)->toBeTrue();
    Captcha::markPassed('altcha');

    $this->post('/protected-altcha')->assertOk()->assertSee('altcha content');
});

it('lets the middleware through when disabled', function () {
    Route::post('/protected-altcha', fn () => 'altcha content')->middleware(['web', 'captcha:altcha']);

    $this->post('/protected-altcha')->assertOk();
});

it('validates through the rule and rejects the replay', function () {
    enableAltcha();
    $token = solveAltcha(altchaChallenge());

    $validate = fn () => Validator::make(['altcha' => $token], ['altcha' => [new CaptchaRule('altcha')]]);

    expect($validate()->passes())->toBeTrue()
        ->and($validate()->passes())->toBeFalse();
});

it('follows the fake and still serves real challenges', function () {
    enableAltcha();
    Captcha::fake(false);

    expect(Captcha::verify(solveAltcha(altchaChallenge()))->errorCodes)->toBe([Verification::FAKE_FAILURE]);

    $this->getJson(ALTCHA_TEST_PATH)->assertOk()->assertJsonPath('algorithm', 'SHA-256');
});
