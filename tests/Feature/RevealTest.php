<?php

use Illuminate\Support\Facades\Blade;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Webpatser\LivewireGate\Facades\Captcha;
use Webpatser\LivewireGate\Livewire\GateCaptcha;
use Webpatser\LivewireGate\Support\PageUrl;
use Webpatser\LivewireGate\Support\Reveal;

beforeEach(function (): void {
    config()->set('cache.default', 'array');

    useDriver('turnstile');
    Captcha::fake();
});

function renderRevealGate(string $attributes = ''): string
{
    return Blade::render(
        '<x-gate::captcha '.$attributes.'><form data-test="protected-form"><input name="email"></form></x-gate::captcha>'
    );
}

it('reveals with navigate by default', function () {
    $component = Livewire::test(GateCaptcha::class);

    $component->call('verify', 'a-token')->assertRedirect($component->get('url'));

    expect($component->effects['redirectUsingNavigate'] ?? false)->toBeTrue()
        ->and(session()->has(Reveal::FOCUS_KEY))->toBeFalse()
        ->and(Reveal::remembered())->toBe(Reveal::NAVIGATE);
});

it('reveals with a plain page load and a focus marker when reveal is reload', function () {
    config()->set('livewire-gate.reveal', 'reload');

    $component = Livewire::test(GateCaptcha::class);

    $component->call('verify', 'a-token')->assertRedirect($component->get('url'));

    expect($component->effects)->not->toHaveKey('redirectUsingNavigate')
        ->and(session(Reveal::FOCUS_KEY))->toBe(PageUrl::path($component->get('url')))
        ->and(Reveal::remembered())->toBe(Reveal::RELOAD);
});

it('never emits a navigate redirect in reload mode, also with a pass already held', function () {
    config()->set('livewire-gate.reveal', 'reload');
    grantPass('turnstile');

    $component = Livewire::test(GateCaptcha::class)->call('verify', 'a-token')->assertRedirect();

    expect($component->effects)->not->toHaveKey('redirectUsingNavigate');
});

it('lets the component attribute override the config', function (string $config, string $attribute, bool $navigates) {
    config()->set('livewire-gate.reveal', $config);

    $component = Livewire::test(GateCaptcha::class, ['reveal' => $attribute])->call('verify', 'a-token')->assertRedirect();

    expect(($component->effects['redirectUsingNavigate'] ?? false) === true)->toBe($navigates);
})->with([
    'reload over navigate' => ['navigate', 'reload', false],
    'navigate over reload' => ['reload', 'navigate', true],
    'unknown value falls back to the config' => ['reload', 'sideways', false],
]);

it('falls back to navigate for an unknown config value', function () {
    config()->set('livewire-gate.reveal', 'sideways');

    expect(Reveal::mode())->toBe(Reveal::NAVIGATE)
        ->and(Reveal::mode('reload'))->toBe(Reveal::RELOAD);
});

it('hands the reveal mode to the page script', function (string $attributes, ?string $config, string $mode) {
    if ($config !== null) {
        config()->set('livewire-gate.reveal', $config);
    }

    expect(renderRevealGate($attributes))->toMatch('/<div[^>]*\bdata-gate\b[^>]*data-gate-reveal="'.$mode.'"/');
})->with([
    'default' => ['', null, 'navigate'],
    'config' => ['', 'reload', 'reload'],
    'attribute' => ['reveal="reload"', null, 'reload'],
    'attribute over config' => ['reveal="navigate"', 'reload', 'navigate'],
]);

it('locks the reveal mode', function () {
    Livewire::test(GateCaptcha::class, ['reveal' => 'reload'])->set('reveal', 'navigate');
})->throws(CannotUpdateLockedPropertyException::class);

it('renders the focus script once on the page a reload revealed', function () {
    config()->set('livewire-gate.nonce', 'n0nce-value');
    grantPass('turnstile');
    Reveal::flashFocus(url()->full());

    $html = renderRevealGate();

    expect(substr_count($html, '<script'))->toBe(1)
        ->and($html)->toMatch('/<template data-gate-content><\/template>\s*<script data-gate-focus\s+nonce="n0nce-value"\s*>/')
        ->toContain('data-test="protected-form"')
        ->and(renderRevealGate())->not->toContain('<script');
});

it('renders no focus script for another page or without the marker', function () {
    grantPass('turnstile');

    expect(renderRevealGate())->not->toContain('data-gate-focus');

    Reveal::flashFocus('http://localhost/elsewhere');

    expect(renderRevealGate())->not->toContain('data-gate-focus');
});

it('ships a focus script without alpine and a page script that reads the reveal mode', function () {
    expect(GateCaptcha::focusScript())
        ->toContain('template[data-gate-content]')
        ->not->toContain('x-data')
        ->and(GateCaptcha::script())
        ->toContain("getAttribute('data-gate-reveal')")
        ->not->toContain('Livewire.navigate');
});
