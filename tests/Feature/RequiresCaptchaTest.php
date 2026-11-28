<?php

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\CaptchaLogin;
use Webpatser\LivewireGate\CaptchaManager;
use Webpatser\LivewireGate\Facades\Captcha;
use Webpatser\LivewireGate\Livewire\GateCaptcha;
use Webpatser\LivewireGate\Support\CarriedFlash;
use Webpatser\LivewireGate\Support\Messages;
use Webpatser\LivewireGate\Support\Reveal;

const LOGIN_EMAIL = 'visitor@example.test';

beforeEach(function (): void {
    config()->set('cache.default', 'array');

    Livewire::component('captcha-login', CaptchaLogin::class);

    Route::get('/login', fn () => Blade::render('<livewire:captcha-login />'))->middleware('web');
});

/**
 * Turnstile configured and faked, as an app with keys in its tests.
 */
function protectLogin(): void
{
    useDriver('turnstile');
    Captcha::fake();
}

/**
 * The fixture with a filled form, ready for an action.
 */
function loginAttempt(string $password = 'wrong-password'): Testable
{
    return Livewire::test(CaptchaLogin::class)
        ->set('email', LOGIN_EMAIL)
        ->set('password', $password)
        ->set('remember', true)
        ->set('remember_token', 'remember-secret');
}

it('stops the action without a pass and returns to the gate with a captcha error', function () {
    protectLogin();

    $component = loginAttempt(CaptchaLogin::PASSWORD);

    $component->call('submit')
        ->assertHasErrors('captcha')
        ->assertRedirect($component->get('captchaUrl'));

    expect($component->effects['redirectUsingNavigate'] ?? false)->toBeTrue()
        ->and(session('errors')->first('captcha'))->toBe(Messages::required())
        ->and(session()->getOldInput())->toEqual(['email' => LOGIN_EMAIL, 'remember' => true, 'step' => 1]);
});

it('spends a valid pass and lets the action finish', function () {
    protectLogin();
    config()->set('livewire-gate.max_uses', 1);
    grantPass('turnstile');

    loginAttempt(CaptchaLogin::PASSWORD)
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirect('/home');

    expect(Captcha::hasPassed())->toBeFalse();
});

it('returns to the gate when the action throws after spending the pass', function () {
    protectLogin();
    config()->set('livewire-gate.max_uses', 1);
    grantPass('turnstile');

    $component = loginAttempt();

    $component->call('submit')
        ->assertHasErrors('email')
        ->assertRedirect($component->get('captchaUrl'));

    expect($component->effects['redirect'])->not->toBe('/home')
        ->and($component->effects['redirectUsingNavigate'] ?? false)->toBeTrue()
        ->and(Captcha::hasPassed())->toBeFalse()
        ->and(session('errors')->first('email'))->toBe(CaptchaLogin::FAILED)
        ->and(session()->getOldInput())->toEqual(['email' => LOGIN_EMAIL, 'remember' => true, 'step' => 1]);
});

it('returns to the gate after addError with returnToGate', function () {
    protectLogin();
    config()->set('livewire-gate.max_uses', 1);
    grantPass('turnstile');

    $component = loginAttempt();

    $component->call('submitWithAddError')
        ->assertHasErrors('email')
        ->assertRedirect($component->get('captchaUrl'));

    expect(Captcha::hasPassed())->toBeFalse()
        ->and(session('errors')->first('email'))->toBe(CaptchaLogin::FAILED)
        ->and(session()->getOldInput('email'))->toBe(LOGIN_EMAIL);
});

it('never flashes password, token or locked properties', function () {
    protectLogin();
    config()->set('livewire-gate.max_uses', 1);
    grantPass('turnstile');

    loginAttempt('wrong-secret-password')->call('submit')->assertRedirect();

    expect(json_encode(session()->all()))
        ->toContain(LOGIN_EMAIL)
        ->not->toContain('wrong-secret-password')
        ->not->toContain('remember-secret')
        ->not->toContain('locked-value');
});

it('rejects an expired pass', function () {
    protectLogin();
    grantPass('turnstile', now()->subSeconds(Captcha::passTtl() + 1)->getTimestamp());

    loginAttempt(CaptchaLogin::PASSWORD)
        ->call('submit')
        ->assertHasErrors('captcha')
        ->assertRedirect();

    expect(session('errors')->first('captcha'))->toBe(Messages::required());
});

it('rejects a pass from another driver', function () {
    protectLogin();
    grantPass('hcaptcha');

    loginAttempt(CaptchaLogin::PASSWORD)
        ->call('submit')
        ->assertHasErrors('captcha');

    expect(Captcha::hasPassed('hcaptcha'))->toBeTrue();
});

it('checks the driver named in requireCaptcha', function () {
    protectLogin();
    grantPass('turnstile');

    loginAttempt()->call('submitWithHcaptcha')->assertHasErrors('captcha')->assertSet('step', 1);

    grantPass('hcaptcha');

    loginAttempt()->call('submitWithHcaptcha')->assertHasNoErrors()->assertSet('step', 2)->assertNoRedirect();
});

it('lets everything through and keeps errors on the form when the driver is disabled', function () {
    loginAttempt()
        ->call('submit')
        ->assertHasErrors('email')
        ->assertNoRedirect();

    loginAttempt(CaptchaLogin::PASSWORD)
        ->call('submit')
        ->assertRedirect('/home');
});

it('honours fake() without keys', function () {
    Captcha::fake();

    loginAttempt(CaptchaLogin::PASSWORD)
        ->call('submit')
        ->assertHasErrors('captcha');

    Captcha::markPassed();

    loginAttempt(CaptchaLogin::PASSWORD)
        ->call('submit')
        ->assertRedirect('/home');
});

it('keeps the pass and the errors on the form with single_use off', function () {
    protectLogin();
    config()->set('livewire-gate.single_use', false);
    grantPass('turnstile');

    loginAttempt()
        ->call('submit')
        ->assertHasErrors('email')
        ->assertNoRedirect();

    loginAttempt()
        ->call('submitWithAddError')
        ->assertHasErrors('email')
        ->assertNoRedirect();

    expect(Captcha::hasPassed())->toBeTrue();
});

it('keeps the errors on the form without returning to the gate while the pass has uses left', function () {
    protectLogin();
    grantPass('turnstile');

    foreach (['submit', 'submitWithAddError', 'submit', 'submitWithAddError'] as $action) {
        loginAttempt()
            ->call($action)
            ->assertHasErrors('email')
            ->assertNoRedirect();

        expect(Captcha::hasPassed())->toBeTrue();
    }

    loginAttempt()->call('submit')->assertHasErrors('email')->assertRedirect();

    expect(Captcha::hasPassed())->toBeFalse();
});

it('returns to the gate with errors and input on the last use', function () {
    protectLogin();
    config()->set('livewire-gate.max_uses', 2);
    grantPass('turnstile');

    loginAttempt()->call('submit')->assertHasErrors('email')->assertNoRedirect();

    expect(Captcha::hasPassed())->toBeTrue()
        ->and(session()->has('errors'))->toBeFalse();

    $component = loginAttempt();

    $component->call('submit')
        ->assertHasErrors('email')
        ->assertRedirect($component->get('captchaUrl'));

    expect(Captcha::hasPassed())->toBeFalse()
        ->and(session('errors')->first('email'))->toBe(CaptchaLogin::FAILED)
        ->and(session()->getOldInput())->toEqual(['email' => LOGIN_EMAIL, 'remember' => true, 'step' => 1]);

    loginAttempt(CaptchaLogin::PASSWORD)->call('submit')->assertHasErrors('captcha')->assertRedirect();
});

it('re-renders the form with its error through the real update endpoint while the pass has uses left', function () {
    protectLogin();
    Captcha::markPassed();

    $form = $this->get('/login')->assertOk();

    $attempt = livewireCall($form, 'captcha-login', 'submit', [], ['email' => LOGIN_EMAIL, 'password' => 'wrong-password'])
        ->assertOk();

    expect($attempt->json('components.0.effects.redirect'))->toBeNull()
        ->and($attempt->json('components.0.effects.html'))
        ->toContain('data-test="login-form"')
        ->toContain('<p data-test="email-error">'.CaptchaLogin::FAILED.'</p>')
        ->not->toContain('data-gate-widget')
        ->and(Captcha::hasPassed())->toBeTrue();
});

it('keeps the pass when validation fails before requireCaptcha', function () {
    protectLogin();
    grantPass('turnstile');

    Livewire::test(CaptchaLogin::class)
        ->call('submit')
        ->assertHasErrors(['email' => 'required'])
        ->assertNoRedirect();

    expect(Captcha::hasPassed())->toBeTrue();
});

it('never bounces through the gate on the steps after the protected submit', function () {
    protectLogin();
    config()->set('livewire-gate.max_uses', 1);
    grantPass('turnstile');

    $component = loginAttempt()
        ->call('submitToSecondStep')
        ->assertSet('step', 2)
        ->assertNoRedirect()
        ->assertSeeHtml('data-test="second-step"')
        ->assertDontSeeHtml('data-gate-widget');

    expect(Captcha::hasPassed())->toBeFalse();

    $component->call('nextStep')
        ->assertSet('step', 3)
        ->assertHasNoErrors()
        ->assertNoRedirect();
});

it('shares one pass check with the middleware', function () {
    protectLogin();
    config()->set('livewire-gate.max_uses', 1);

    expect(fn () => Captcha::ensurePassed())->toThrow(ValidationException::class);

    grantPass('turnstile');
    Captcha::ensurePassed();

    expect(session()->has(CaptchaManager::SESSION_KEY))->toBeFalse();
});

it('locks the page url of the component', function () {
    protectLogin();

    Livewire::test(CaptchaLogin::class)->set('captchaUrl', 'https://evil.example/phish');
})->throws(CannotUpdateLockedPropertyException::class);

it('returns the way the gate that granted the pass revealed', function () {
    protectLogin();
    config()->set('livewire-gate.max_uses', 1);

    Livewire::test(GateCaptcha::class, ['reveal' => 'reload'])->call('verify', 'a-token')->assertRedirect();

    expect(Reveal::remembered())->toBe(Reveal::RELOAD);

    $component = loginAttempt()->call('submit')->assertRedirect();

    expect($component->effects)->not->toHaveKey('redirectUsingNavigate');
});

it('returns with a plain page load when reveal is reload', function () {
    protectLogin();
    config()->set('livewire-gate.reveal', 'reload');

    $component = loginAttempt()->call('submit')->assertHasErrors('captcha')->assertRedirect();

    expect($component->effects)->not->toHaveKey('redirectUsingNavigate');
});

it('brings the gate back after a failed attempt through the real update endpoint, error and email included', function (string $reveal) {
    protectLogin();
    config()->set('livewire-gate.reveal', $reveal);
    config()->set('livewire-gate.max_uses', 1);
    Captcha::markPassed();

    $form = $this->get('/login')->assertOk();

    expect($form->getContent())->toContain('data-test="login-form"');

    $attempt = livewireCall($form, 'captcha-login', 'submit', [], ['email' => LOGIN_EMAIL, 'password' => 'wrong-password'])
        ->assertOk()
        ->assertJsonPath('components.0.effects.redirect', 'http://localhost/login');

    $navigates = $attempt->json('components.0.effects.redirectUsingNavigate') === true;

    expect($navigates)->toBe($reveal === 'navigate')
        ->and(Captcha::hasPassed())->toBeFalse();

    // The login component keeps its own errors in its own snapshot; the gate
    // holds neither errors nor input, and no form markup is on the page.
    $gate = $this->get('/login')->assertOk();

    expect($gate->getContent())
        ->toContain('data-gate-widget')
        ->toContain('data-gate-reveal="'.$reveal.'"')
        ->not->toContain('data-test="login-form"')
        ->not->toContain('data-test="email-error"')
        ->and(livewireSnapshotFrom($gate, 'gate-captcha'))
        ->not->toContain(CaptchaLogin::FAILED)
        ->not->toContain(LOGIN_EMAIL);

    $verify = livewireCall($gate, 'gate-captcha', 'verify', ['a-token'])
        ->assertOk()
        ->assertJsonPath('components.0.effects.redirect', 'http://localhost/login');

    expect($verify->json('components.0.effects.redirectUsingNavigate') === true)->toBe($reveal === 'navigate')
        ->and(session()->has(CarriedFlash::SESSION_KEY))->toBeFalse();

    $revealed = $this->get('/login')->assertOk()->getContent();

    expect($revealed)
        ->toContain('data-test="login-form"')
        ->toContain('<p data-test="email-error">'.CaptchaLogin::FAILED.'</p>')
        ->toContain('<input wire:model="email" name="email" value="'.LOGIN_EMAIL.'">')
        ->not->toContain('wrong-password')
        ->and(str_contains($revealed, '<script data-gate-focus'))->toBe($reveal === 'reload');

    expect($this->get('/login')->getContent())->not->toContain('data-gate-focus');
})->with(['navigate', 'reload']);
