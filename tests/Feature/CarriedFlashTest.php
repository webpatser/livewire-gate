<?php

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Webpatser\LivewireGate\CaptchaManager;
use Webpatser\LivewireGate\Facades\Captcha;
use Webpatser\LivewireGate\Livewire\GateCaptcha;
use Webpatser\LivewireGate\Support\CarriedFlash;
use Webpatser\LivewireGate\Support\Messages;

const CARRIED_EMAIL = 'visitor@example.test';

const CARRIED_ERROR = 'These credentials do not match our records.';

beforeEach(function (): void {
    config()->set('cache.default', 'array');

    Route::get('/login', fn () => Blade::render(<<<'BLADE'
        <x-gate::captcha>
            <form data-test="login-form">
                <input name="email" value="{{ old('email') }}">
                <input name="password" value="{{ old('password') }}">
                @error('email')<p data-test="email-error">{{ $message }}</p>@enderror
                @error('captcha')<p data-test="captcha-error">{{ $message }}</p>@enderror
            </form>
        </x-gate::captcha>
        BLADE))->middleware('web');

    Route::post('/login', function (): never {
        throw ValidationException::withMessages(['email' => CARRIED_ERROR]);
    })->middleware(['web', 'captcha']);

    useDriver('turnstile');
    Captcha::fake();
});

/**
 * The gate component's snapshot from a rendered page.
 */
function gateSnapshotFrom(TestResponse $page): string
{
    preg_match_all('/wire:snapshot="([^"]+)"/', (string) $page->getContent(), $matches);

    foreach ($matches[1] as $encoded) {
        $snapshot = html_entity_decode($encoded, ENT_QUOTES);

        if ((json_decode($snapshot, true)['memo']['name'] ?? null) === 'gate-captcha') {
            return $snapshot;
        }
    }

    throw new RuntimeException('No gate-captcha snapshot on the page.');
}

/**
 * Call verify on the gate through the real Livewire update endpoint, the
 * way the page script does after the widget hands over a token.
 */
function verifyGateFrom(TestResponse $page): TestResponse
{
    $response = test()->withHeader('X-Livewire', 'true')->postJson(app('livewire')->getUpdateUri(), [
        'components' => [[
            'snapshot' => gateSnapshotFrom($page),
            'updates' => [],
            'calls' => [['method' => 'verify', 'params' => ['a-token'], 'metadata' => []]],
        ]],
    ]);

    test()->flushHeaders();

    return $response;
}

/**
 * Flash errors and old input the way a failed form POST does.
 *
 * @param  array<string, mixed>  $input
 */
function flashFailedPost(array $errors, array $input): void
{
    session()->flash('errors', (new ViewErrorBag)->put('default', new MessageBag($errors)));
    session()->flashInput($input);
}

/**
 * Let the flash data age out, as the request after the gate render does.
 */
function ageOutFlash(): void
{
    session()->forget(['errors', '_old_input']);
}

it('keeps errors and old input through the gate and flashes them for the revealed form', function () {
    config()->set('livewire-gate.max_uses', 1);
    Captcha::markPassed();

    $this->from('/login')
        ->post('/login', ['email' => CARRIED_EMAIL, 'password' => 'secret-password'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('email');

    $gate = $this->get('/login')->assertOk();

    expect($gate->getContent())
        ->toContain('data-gate-widget')
        ->not->toContain('login-form')
        ->not->toContain(CARRIED_ERROR)
        ->not->toContain(CARRIED_EMAIL)
        ->and(gateSnapshotFrom($gate))
        ->not->toContain(CARRIED_ERROR)
        ->not->toContain(CARRIED_EMAIL);

    $update = verifyGateFrom($gate)
        ->assertOk()
        ->assertJsonPath('components.0.effects.redirect', 'http://localhost/login');

    expect($update->getContent())->not->toContain(CARRIED_ERROR)->not->toContain(CARRIED_EMAIL)
        ->and(session()->has(CarriedFlash::SESSION_KEY))->toBeFalse();

    $form = $this->get('/login')->assertOk()->getContent();

    expect($form)
        ->toContain('data-test="login-form"')
        ->toContain('<p data-test="email-error">'.CARRIED_ERROR.'</p>')
        ->toContain('<input name="email" value="'.CARRIED_EMAIL.'">')
        ->toContain('<input name="password" value="">');
});

it('shows the form with its errors directly after a failed post while the pass has uses left', function () {
    Captcha::markPassed();

    $this->from('/login')
        ->post('/login', ['email' => CARRIED_EMAIL, 'password' => 'secret-password'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('email');

    $form = $this->get('/login')->assertOk()->getContent();

    expect($form)
        ->toContain('data-test="login-form"')
        ->not->toContain('data-gate-widget')
        ->toContain('<p data-test="email-error">'.CARRIED_ERROR.'</p>')
        ->toContain('<input name="email" value="'.CARRIED_EMAIL.'">')
        ->and(Captcha::hasPassed())->toBeTrue();
});

it('never carries the gate error into the revealed form', function () {
    $this->from('/login')
        ->post('/login', ['email' => CARRIED_EMAIL, 'password' => 'secret-password'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('captcha');

    $gate = $this->get('/login')->assertOk();
    $notice = '<p class="gate__notice" role="alert" data-gate-notice>'.Messages::required().'</p>';

    expect($gate->getContent())->toContain($notice)
        ->and(strpos($gate->getContent(), $notice))->toBeLessThan(strpos($gate->getContent(), 'data-gate-widget'));

    verifyGateFrom($gate)->assertOk();

    $form = $this->get('/login')->assertOk()->getContent();

    expect($form)
        ->toContain('<input name="email" value="'.CARRIED_EMAIL.'">')
        ->not->toContain('data-test="captcha-error"')
        ->not->toContain(Messages::required());
});

it('carries nothing when only the gate error was flashed', function () {
    flashFailedPost(['captcha' => [Messages::required()]], []);

    Livewire::test(GateCaptcha::class);

    expect(session()->has(CarriedFlash::SESSION_KEY))->toBeFalse();
});

it('never carries password fields', function () {
    flashFailedPost(['email' => [CARRIED_ERROR]], [
        'email' => CARRIED_EMAIL,
        'password' => 'secret-password',
        'password_confirmation' => 'secret-password',
        'current_password' => 'old-secret',
        'profile' => ['name' => 'Visitor', 'new_password' => 'nested-secret'],
        '_token' => 'csrf-token',
    ]);

    $component = Livewire::test(GateCaptcha::class);

    expect(json_encode(session(CarriedFlash::SESSION_KEY)))
        ->toContain(CARRIED_EMAIL)
        ->not->toContain('secret')
        ->not->toContain('csrf-token');

    ageOutFlash();
    $component->call('verify', 'a-token')->assertRedirect();

    expect(session()->getOldInput())->toBe(['email' => CARRIED_EMAIL, 'profile' => ['name' => 'Visitor']])
        ->and(session('errors')->first('email'))->toBe(CARRIED_ERROR);
});

it('keeps the carried copy out of the snapshot and the html', function () {
    $appError = 'An app error on a gate property name.';
    flashFailedPost(['email' => [CARRIED_ERROR], 'error' => [$appError]], ['email' => CARRIED_EMAIL]);
    view()->share('errors', session('errors'));

    $component = Livewire::test(GateCaptcha::class);

    expect(session(CarriedFlash::SESSION_KEY)['errors']['default'])->toHaveKeys(['email', 'error'])
        ->and(json_encode($component->snapshot))->not->toContain(CARRIED_ERROR)->not->toContain(CARRIED_EMAIL)->not->toContain($appError)
        ->and($component->html())->not->toContain(CARRIED_ERROR)->not->toContain(CARRIED_EMAIL)->not->toContain($appError);
});

it('flashes nothing when nothing was carried', function () {
    $component = Livewire::test(GateCaptcha::class);

    expect(session()->has(CarriedFlash::SESSION_KEY))->toBeFalse();

    $component->call('verify', 'a-token')->assertRedirect();

    expect(session()->has('errors'))->toBeFalse()
        ->and(session()->has('_old_input'))->toBeFalse();
});

it('drops the carried copy once it is older than a pass may be', function () {
    flashFailedPost(['email' => [CARRIED_ERROR]], ['email' => CARRIED_EMAIL]);

    $component = Livewire::test(GateCaptcha::class);
    ageOutFlash();

    $this->travel(Captcha::passTtl() + 1)->seconds();

    $component->call('verify', 'a-token')->assertRedirect();

    expect(session()->has('errors'))->toBeFalse()
        ->and(session()->has('_old_input'))->toBeFalse()
        ->and(session()->has(CarriedFlash::SESSION_KEY))->toBeFalse();
});

it('does not flash a copy captured on another page', function () {
    flashFailedPost(['email' => [CARRIED_ERROR]], ['email' => CARRIED_EMAIL]);

    Livewire::test(GateCaptcha::class);
    ageOutFlash();

    Livewire::test(GateCaptcha::class)->call('verify', 'a-token')->assertRedirect();

    expect(session()->has('errors'))->toBeFalse()
        ->and(session()->has('_old_input'))->toBeFalse()
        ->and(session()->has(CarriedFlash::SESSION_KEY))->toBeFalse();
});

it('drops the carried copy on forget', function () {
    flashFailedPost(['email' => [CARRIED_ERROR]], ['email' => CARRIED_EMAIL]);

    Livewire::test(GateCaptcha::class);

    expect(session()->has(CarriedFlash::SESSION_KEY))->toBeTrue();

    Captcha::forget();

    expect(session()->has(CarriedFlash::SESSION_KEY))->toBeFalse()
        ->and(session()->has(CaptchaManager::SESSION_KEY))->toBeFalse();
});
