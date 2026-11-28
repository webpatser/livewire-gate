<?php

use Illuminate\Support\Facades\Route;
use Webpatser\LivewireGate\CaptchaManager;
use Webpatser\LivewireGate\Facades\Captcha;

beforeEach(function () {
    Route::post('/protected', fn () => 'protected content')->middleware(['web', 'captcha']);
    Route::post('/protected-hcaptcha', fn () => 'hcaptcha content')->middleware(['web', 'captcha:hcaptcha']);

    useDriver('turnstile');
});

it('redirects back with an error and the input when there is no pass', function () {
    $this->from('/login')
        ->post('/protected', ['email' => 'visitor@example.test', 'password' => 'secret-password'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('captcha')
        ->assertSessionHasInput('email', 'visitor@example.test')
        ->assertSessionMissing('_old_input.password');
});

it('answers json requests without a pass with 422', function () {
    $this->postJson('/protected')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('captcha');
});

it('lets a request with a valid pass through and spends the pass with max_uses 1', function () {
    config()->set('livewire-gate.max_uses', 1);
    Captcha::markPassed();

    $this->post('/protected')->assertOk()->assertSee('protected content');

    expect(session()->has(CaptchaManager::SESSION_KEY))->toBeFalse();

    $this->from('/login')->post('/protected')->assertRedirect('/login')->assertSessionHasErrors('captcha');
});

it('lets five protected requests through by default and rejects the sixth', function () {
    Captcha::markPassed();

    foreach (range(1, 5) as $request) {
        $this->post('/protected')->assertOk()->assertSee('protected content');
    }

    $this->from('/login')->post('/protected')->assertRedirect('/login')->assertSessionHasErrors('captcha');

    expect(session()->has(CaptchaManager::SESSION_KEY))->toBeFalse();
});

it('lets every request through within the lifetime with max_uses 0', function () {
    config()->set('livewire-gate.max_uses', 0);
    Captcha::markPassed();

    foreach (range(1, 8) as $request) {
        $this->post('/protected')->assertOk();
    }

    $this->travel(601)->seconds();

    $this->from('/login')->post('/protected')->assertRedirect('/login')->assertSessionHasErrors('captcha');
});

it('keeps the pass when single use is off', function () {
    config()->set('livewire-gate.single_use', false);
    Captcha::markPassed();

    $this->post('/protected')->assertOk();
    $this->post('/protected')->assertOk();
});

it('rejects an expired pass', function () {
    Captcha::markPassed();

    $this->travel(601)->seconds();

    $this->from('/login')->post('/protected')->assertRedirect('/login')->assertSessionHasErrors('captcha');
});

it('lets everything through when the driver is disabled', function () {
    config()->set('livewire-gate.drivers.turnstile.secret_key', null);
    Captcha::forgetDrivers();

    $this->post('/protected')->assertOk();
    $this->postJson('/protected')->assertOk();
});

it('accepts a pass from the named driver only', function () {
    useDriver('hcaptcha');
    useDriver('turnstile');

    Captcha::markPassed('turnstile');
    $this->from('/login')->post('/protected-hcaptcha')->assertSessionHasErrors('captcha');

    Captcha::markPassed('hcaptcha');
    $this->post('/protected-hcaptcha')->assertOk()->assertSee('hcaptcha content');
});

it('rejects a pass granted by another driver than the default', function () {
    useDriver('hcaptcha');
    useDriver('turnstile');

    Captcha::markPassed('hcaptcha');

    $this->from('/login')->post('/protected')->assertSessionHasErrors('captcha');
});
