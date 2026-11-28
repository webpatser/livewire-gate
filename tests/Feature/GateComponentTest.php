<?php

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Webpatser\LivewireGate\CaptchaManager;
use Webpatser\LivewireGate\Facades\Captcha;
use Webpatser\LivewireGate\Livewire\GateCaptcha;
use Webpatser\LivewireGate\Support\Messages;

beforeEach(function (): void {
    config()->set('cache.default', 'array');
});

it('marks the session and swaps to the current full url with navigate on a pass', function () {
    useDriver('turnstile');
    Captcha::fake();

    $component = Livewire::withQueryParams(['invitation' => 'abc123', 'tab' => 'two'])->test(GateCaptcha::class);
    $url = $component->get('url');

    expect($url)->toStartWith('http://localhost/')
        ->toContain('invitation=abc123')
        ->toContain('tab=two');

    $component->call('verify', 'a-token')
        ->assertHasNoErrors()
        ->assertSet('error', null)
        ->assertRedirect($url);

    expect($component->effects['redirectUsingNavigate'] ?? false)->toBeTrue()
        ->and(Captcha::hasPassed())->toBeTrue()
        ->and(session(CaptchaManager::SESSION_KEY)['driver'])->toBe('turnstile')
        ->and(Captcha::driver()->verifiedTokens())->toBe(['a-token']);
});

it('verifies against the real provider and fails closed', function () {
    useDriver('turnstile');
    Http::fake(['*' => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']])]);

    Livewire::test(GateCaptcha::class)
        ->call('verify', 'a-token')
        ->assertSet('error', Messages::failed())
        ->assertNoRedirect();

    expect(Captcha::hasPassed())->toBeFalse();
});

it('keeps the gate and shows the error with a retry on a failed check', function () {
    useDriver('turnstile');
    Captcha::fake(false);

    $component = Livewire::test(GateCaptcha::class)
        ->call('verify', 'a-token')
        ->assertSet('error', Messages::failed())
        ->assertNoRedirect()
        ->assertSeeHtml('<p class="gate__error-message" data-gate-error-message>The security check failed. Please try again.</p>')
        ->assertSeeHtml('data-gate-retry>Try again</button>');

    expect($component->html())->toMatch('/<div class="gate__error" role="alert" data-gate-error\s*>/')
        ->and(Captcha::hasPassed())->toBeFalse();
});

it('clears the error on retry', function () {
    useDriver('turnstile');
    Captcha::fake(false);

    $component = Livewire::test(GateCaptcha::class)
        ->call('verify', 'a-token')
        ->assertSet('error', Messages::failed())
        ->call('retry')
        ->assertSet('error', null);

    expect($component->html())->toMatch('/<div class="gate__error" role="alert" data-gate-error\s+hidden\s*>/');
});

it('rejects invalid tokens without asking the provider', function (mixed $token) {
    useDriver('turnstile');
    Captcha::fake();

    Livewire::test(GateCaptcha::class)
        ->call('verify', $token)
        ->assertSet('error', Messages::failed())
        ->assertNoRedirect();

    expect(Captcha::driver()->verifiedTokens())->toBe([])
        ->and(Captcha::hasPassed())->toBeFalse();
})->with([
    'empty' => [''],
    'null' => [null],
    'array' => [['a-token']],
    'number' => [12345],
    'too long' => [str_repeat('a', GateCaptcha::MAX_TOKEN_LENGTH + 1)],
]);

it('accepts long altcha style payloads', function () {
    useDriver('turnstile');
    Captcha::fake();

    $payload = base64_encode(json_encode(['challenge' => str_repeat('a', 64), 'salt' => str_repeat('b', 2000)]));

    Livewire::test(GateCaptcha::class)
        ->call('verify', $payload)
        ->assertSet('error', null);

    expect(Captcha::hasPassed())->toBeTrue();
});

it('rate limits verify attempts per ip', function () {
    useDriver('turnstile');
    config()->set('livewire-gate.rate_limit', 2);
    Captcha::fake(false);

    $component = Livewire::test(GateCaptcha::class)
        ->call('verify', 'one')
        ->call('verify', 'two')
        ->call('verify', 'three');

    expect($component->get('error'))->toStartWith('Too many attempts.')
        ->and(Captcha::driver()->verifiedTokens())->toBe(['one', 'two']);
});

it('reveals without verifying when the visitor already holds a pass', function () {
    useDriver('turnstile');
    Captcha::fake();
    grantPass('turnstile');

    Livewire::test(GateCaptcha::class)
        ->call('verify', 'a-token')
        ->assertRedirect();

    expect(Captcha::driver()->verifiedTokens())->toBe([]);
});

it('reveals directly when the driver is disabled', function () {
    Livewire::test(GateCaptcha::class)
        ->call('verify', 'a-token')
        ->assertRedirect();
});

it('verifies against the driver named on the component', function () {
    useDriver('turnstile');
    Captcha::fake();

    Livewire::test(GateCaptcha::class, ['driver' => 'hcaptcha'])
        ->assertSet('driver', 'hcaptcha')
        ->assertSeeHtml('data-gate-driver="hcaptcha"')
        ->call('verify', 'a-token')
        ->assertRedirect();

    expect(Captcha::hasPassed('hcaptcha'))->toBeTrue()
        ->and(Captcha::hasPassed('turnstile'))->toBeFalse()
        ->and(Captcha::driver('hcaptcha')->verifiedTokens())->toBe(['a-token']);
});

it('locks the driver and the reveal url', function (string $property, string $value) {
    useDriver('turnstile');
    Captcha::fake();

    Livewire::test(GateCaptcha::class)->set($property, $value);
})->with([
    'driver' => ['driver', 'hcaptcha'],
    'url' => ['url', 'https://evil.example/phish'],
])->throws(CannotUpdateLockedPropertyException::class);

it('shows the failure in dutch', function () {
    useDriver('turnstile');
    Captcha::fake(false);
    App::setLocale('nl');

    Livewire::test(GateCaptcha::class)
        ->call('verify', 'a-token')
        ->assertSet('error', 'De beveiligingscontrole is mislukt. Probeer het opnieuw.')
        ->assertSeeHtml('data-gate-retry>Opnieuw proberen</button>');
});
