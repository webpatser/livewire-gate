<?php

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Webpatser\LivewireGate\CaptchaManager;
use Webpatser\LivewireGate\Facades\Captcha;
use Webpatser\LivewireGate\Support\Messages;

function renderGate(string $attributes = ''): string
{
    return Blade::render(
        '<x-gate::captcha '.$attributes.'><form data-test="protected-form"><input name="email"></form></x-gate::captcha>'
    );
}

it('renders the slot only when the driver is disabled', function () {
    $html = renderGate();

    expect($html)
        ->toContain('data-test="protected-form"')
        ->not->toContain('data-gate')
        ->not->toContain('wire:id');
});

it('renders the gate and never the slot without a pass', function () {
    useDriver('turnstile');

    $html = renderGate();

    expect($html)
        ->toMatch('/<div[^>]*\bwire:id="[^"]+"[^>]*\bdata-gate\b/')
        ->not->toContain('protected-form')
        ->not->toContain('<form');
});

it('renders the slot only with a valid pass', function () {
    useDriver('turnstile');
    grantPass('turnstile');

    $html = renderGate();

    expect($html)
        ->toContain('<template data-gate-content></template>')
        ->toContain('data-test="protected-form"')
        ->not->toContain('data-gate-widget')
        ->not->toContain('wire:id');
});

it('renders the gate again when the pass has expired', function () {
    useDriver('turnstile');
    grantPass('turnstile', now()->subSeconds(Captcha::passTtl() + 1)->getTimestamp());

    expect(renderGate())->not->toContain('protected-form')->toContain('data-gate-widget');
});

it('decides afresh on every render of a plain Blade page and remembers nothing there', function () {
    useDriver('turnstile');
    grantPass('turnstile');

    expect(renderGate())->toContain('protected-form')
        ->and(session()->has(CaptchaManager::CONTENT_SESSION_KEY))->toBeFalse();

    Captcha::forget();

    expect(renderGate())->not->toContain('protected-form')->toContain('data-gate-widget');
});

it('has no continue control: the retry button is the only button', function () {
    useDriver('turnstile');

    $html = renderGate();

    expect(substr_count($html, '<button'))->toBe(1)
        ->and($html)->toMatch('/<button type="button" class="gate__retry" data-gate-retry>Try again<\/button>/')
        ->and($html)->not->toMatch('/>\s*continue\b/i');
});

it('hands the widget data of the active driver to the page script', function (string $driver, array $overrides) {
    useDriver($driver, $overrides);

    $widget = Captcha::driver()->widget();
    $attribute = 'data-gate-widget="'.e(json_encode($widget, JSON_UNESCAPED_SLASHES)).'"';

    expect(renderGate())->toMatch('/<div[^>]*\bdata-gate\b[^>]*'.preg_quote($attribute, '/').'/');
})->with([
    'turnstile' => ['turnstile', []],
    'hcaptcha' => ['hcaptcha', []],
    'recaptcha v3' => ['recaptcha', ['version' => 'v3', 'action' => 'login']],
]);

it('lets the driver attribute override the default driver', function () {
    useDriver('hcaptcha');
    useDriver('turnstile');

    expect(renderGate('driver="hcaptcha"'))
        ->toMatch('/<div[^>]*\bdata-gate\b[^>]*data-gate-driver="hcaptcha"/')
        ->not->toContain('protected-form');

    grantPass('hcaptcha');

    expect(renderGate('driver="hcaptcha"'))->toContain('protected-form')
        ->and(renderGate())->not->toContain('protected-form');
});

it('renders the slot for a disabled driver named in the attribute', function () {
    useDriver('turnstile');

    expect(renderGate('driver="hcaptcha"'))->toContain('protected-form');
});

it('renders the checking state for an invisible driver', function () {
    useDriver('recaptcha', ['version' => 'v3']);

    $html = renderGate();

    expect($html)
        ->toMatch('/<div[^>]*class="gate gate--invisible"[^>]*\bdata-gate\b/')
        ->toMatch('/<p class="gate__status" role="status" aria-live="polite" data-gate-status>Running the security check...<\/p>/')
        ->not->toContain('gate__prompt');
});

it('renders an empty status region and the prompt for a visible widget', function () {
    useDriver('turnstile');

    expect(renderGate())
        ->toContain('<p class="gate__status" role="status" aria-live="polite" data-gate-status></p>')
        ->toContain('<p class="gate__prompt">Complete the security check to show the form.</p>')
        ->toMatch('/<div class="gate__widget" wire:ignore data-gate-container><\/div>/')
        ->toMatch('/<div class="gate__error" role="alert" data-gate-error\s+hidden\s*>/');
});

it('renders a noscript message', function () {
    useDriver('turnstile');

    expect(renderGate())->toMatch('/<noscript>\s*<p class="gate__noscript">Please enable JavaScript to complete the security check.<\/p>\s*<\/noscript>/');
});

it('renders one page script without alpine', function () {
    useDriver('turnstile');

    $html = renderGate();

    expect(substr_count($html, '<script'))->toBe(1)
        ->and($html)->toMatch('/<script data-gate-script\s*>/')
        ->toContain('window.LivewireGate')
        ->not->toContain('x-data')
        ->not->toContain('@click');
});

it('renders the configured nonce on the script tag', function () {
    useDriver('turnstile');
    config()->set('livewire-gate.nonce', 'n0nce-value');

    expect(renderGate())->toMatch('/<script data-gate-script\s+nonce="n0nce-value"\s*>/');
});

it('shows the middleware error above the gate', function () {
    useDriver('turnstile');
    view()->share('errors', (new ViewErrorBag)->put('default', new MessageBag(['captcha' => [Messages::required()]])));

    $html = renderGate();
    $notice = '<p class="gate__notice" role="alert" data-gate-notice>Please complete the security check first.</p>';

    expect($html)->toContain($notice)
        ->and(strpos($html, $notice))->toBeLessThan(strpos($html, 'data-gate-widget'));
});

it('translates the gate and the validation messages to dutch', function () {
    useDriver('turnstile');
    App::setLocale('nl');

    expect(Messages::required())->toBe('Voltooi eerst de beveiligingscontrole.')
        ->and(Messages::failed())->toBe('De beveiligingscontrole is mislukt. Probeer het opnieuw.')
        ->and(Messages::throttled(30))->toBe('Te veel pogingen. Probeer het over 30 seconden opnieuw.')
        ->and(renderGate())
        ->toContain('data-gate-retry>Opnieuw proberen</button>')
        ->toContain('aria-label="Beveiligingscontrole"');
});

it('ships exactly the english keys in every locale', function (string $locale) {
    $en = require __DIR__.'/../../lang/en/gate.php';
    $translated = require __DIR__."/../../lang/{$locale}/gate.php";

    expect(array_keys($translated))->toBe(array_keys($en))
        ->and(array_filter($translated, fn (mixed $line): bool => ! is_string($line) || trim($line) === ''))->toBe([])
        ->and(str_contains($translated['throttled'], ':seconds'))->toBeTrue();
})->with(['de', 'es', 'fr', 'it', 'nl', 'pt']);

it('ships the seven documented locales', function () {
    $locales = array_map('basename', glob(__DIR__.'/../../lang/*', GLOB_ONLYDIR));

    expect($locales)->toEqualCanonicalizing(['de', 'en', 'es', 'fr', 'it', 'nl', 'pt']);
});
