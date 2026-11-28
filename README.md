# Livewire Gate

[![Tests](https://github.com/webpatser/livewire-gate/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/webpatser/livewire-gate/actions/workflows/tests.yml)
[![Packagist Version](https://img.shields.io/packagist/v/webpatser/livewire-gate)](https://packagist.org/packages/webpatser/livewire-gate)
[![License](https://img.shields.io/packagist/l/webpatser/livewire-gate)](LICENSE.md)

Captcha gate for Livewire and Blade: check first, then show the form. Turnstile, hCaptcha, reCAPTCHA, Friendly Captcha, Altcha.

## What sets it apart

Most captcha packages add a field to your form and validate it on submit. Livewire Gate puts the check in front of the form instead.

- **A gate, not a field.** `<x-gate::captcha>` wraps your form. Until the check is verified server side, the protected markup is not in the HTML at all: bots scraping the page never see the form, its fields or its action.
- **Automatic reveal.** The moment the provider hands over a token, the gate verifies it and swaps the page to the real form. No "Continue" button, no click, no blank flash; focus lands on the first form field.
- **Enforced on submit.** A single-use session pass, bound to the driver that granted it, is spent by the `captcha` middleware on the routes you protect. Posting the form directly without passing the gate gets a validation error.
- **Works around any form.** Plain Blade forms posting to Fortify or a controller, and Livewire components alike.
- **No Alpine, strict CSP friendly.** One vanilla script tag with an optional nonce, delegated `data-gate-*` hooks, compatible with Livewire `csp_safe`.
- **Fail closed.** A timeout, a connection error or an unexpected provider response never grants a pass. Verify attempts are rate limited per IP.
- **One API, five providers.** Cloudflare Turnstile, hCaptcha, Google reCAPTCHA (v2 checkbox and v3 score), Friendly Captcha and self-hosted Altcha, plus your own drivers.
- **Testable.** `Captcha::fake()` makes every check pass (or fail) without HTTP fakes.

## Requirements

- PHP 8.3+
- Laravel 12 or 13
- Livewire 3.6+ or 4

## Installation

```bash
composer require webpatser/livewire-gate
```

The service provider and the `Captcha` facade are discovered automatically. Publish what you want to change:

```bash
php artisan vendor:publish --tag=gate-config   # config/livewire-gate.php
php artisan vendor:publish --tag=gate-views    # resources/views/vendor/gate
php artisan vendor:publish --tag=gate-lang     # lang/vendor/gate
```

The gate ships translations in seven locales: `de`, `en`, `es`, `fr`, `it`, `nl` and `pt`. Other locales fall back to English; publish the language files to add one.

Pick a driver and add its keys to `.env`:

```dotenv
CAPTCHA_DRIVER=turnstile
TURNSTILE_SITE_KEY=...
TURNSTILE_SECRET_KEY=...
```

A driver without its secret is disabled: the gate shows its content directly and the middleware and rule let everything through. In production a warning is logged, so a missing key does not go unnoticed.

## The gate component

Wrap the form:

```blade
<x-gate::captcha>
    <form method="POST" action="{{ route('login.store') }}">
        @csrf
        <input type="email" name="email">
        <input type="password" name="password">
        <button type="submit">Log in</button>
    </form>
</x-gate::captcha>
```

- Without a valid pass the wrapper renders the `gate-captcha` Livewire component and never the slot.
- With a valid pass (or a disabled driver) it renders the slot only.
- `driver` picks another driver than the default: `<x-gate::captcha driver="hcaptcha">`.
- A `captcha` validation error (from the middleware) is shown above the gate.

The gate markup uses plain class names (`gate`, `gate__prompt`, `gate__widget`, `gate__status`, `gate__error`, `gate__error-message`, `gate__retry`, `gate__notice`, `gate__noscript`) and no Tailwind or Flux, so every site can restyle it in its own CSS or in the published views. Keep the `data-gate-*` attributes and the `wire:ignore` on the widget container when you edit them.

## Automatic reveal

1. The page script renders the provider widget (invisible providers start the check on load and show only a "Checking" status).
2. The provider callback hands the token to the component (`Livewire.find(id).call('verify', token)`).
3. The component validates the token, applies the rate limit, verifies it with the provider and stores the session pass.
4. It redirects to the current full URL, query string included, with Livewire navigate. Livewire fetches the page and swaps the body in one step, so the gate stays visible with a "Loading the form" status until the form replaces it. A same-URL navigate is not a no-op in Livewire: it fetches and swaps like any other navigation.
5. After the swap the first form field after the gate gets focus.

If the navigation never starts (no Livewire navigate available), the script falls back to a full reload after three seconds. When a check fails, expires or the provider reports an error, the gate shows a message and a "Try again" button, the only button in the gate. Messages go to an accessible status region (`role="status"`, `aria-live="polite"`), and a `<noscript>` message explains that JavaScript is needed.

## Middleware

The gate decides what is shown; the middleware enforces it. Attach `captcha` to the routes that handle the protected form:

```php
Route::post('/contact', ContactController::class)->middleware('captcha');
```

Fortify registers its own routes, so add the middleware to its POST routes once everything has booted, for example in `AppServiceProvider::boot()`. Fortify names its routes after adding them to the collection, so refresh the name lookups first, otherwise `getByName()` finds nothing:

```php
use Illuminate\Support\Facades\Route;

$this->app->booted(function (): void {
    $routes = Route::getRoutes();
    $routes->refreshNameLookups();

    foreach (['login.store', 'register.store'] as $name) {
        $routes->getByName($name)?->middleware('captcha');
    }
});
```

Only the POST routes need it; the GET pages render the gate.

### Errors and old input survive the gate

With `single_use` a failed POST (a wrong password, a validation error) redirects back to a page that shows the gate again, not the form, so its flashed errors and old input would age out before the form returns. The gate keeps them: on mount it copies the flashed errors and old input into the session (server side only, never into the component snapshot or the HTML), and right before the reveal it flashes them again, so the revealed form shows the same errors and `old()` values it would have shown without the gate. The copy belongs to the page it was taken on, lives no longer than `pass_ttl` and is dropped by `Captcha::forget()`. Password fields are never carried, and neither is the gate's own `captcha` error: after a successful check, "Please complete the security check first" would be stale.

Without a valid pass the middleware throws a validation error on the key `captcha` (redirect back with input for forms, 422 for JSON requests). With `single_use` (default) the pass is spent on the first protected request, so a failed login shows the gate again. `captcha:hcaptcha` checks a pass from another driver.

## Validation rule

For the classic "token in the form" flow without the gate:

```php
use Webpatser\LivewireGate\Rules\Captcha;

$request->validate([
    'cf-turnstile-response' => [new Captcha],
    // or another driver: new Captcha('hcaptcha')
]);
```

## Drivers

| Driver | `CAPTCHA_DRIVER` | Keys | Notes |
|---|---|---|---|
| Cloudflare Turnstile | `turnstile` (default) | `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY` | optional `TURNSTILE_ACTION` |
| hCaptcha | `hcaptcha` | `HCAPTCHA_SITE_KEY`, `HCAPTCHA_SECRET_KEY` | |
| Google reCAPTCHA | `recaptcha` | `RECAPTCHA_SITE_KEY`, `RECAPTCHA_SECRET_KEY` | `RECAPTCHA_VERSION` (`v2` checkbox or `v3` score), `RECAPTCHA_MIN_SCORE` (0.5), `RECAPTCHA_ACTION`, `RECAPTCHA_DOMAIN` (`www.recaptcha.net` where google.com is blocked) |
| Friendly Captcha | `friendlycaptcha` | `FRIENDLY_CAPTCHA_SITE_KEY`, `FRIENDLY_CAPTCHA_API_KEY` | `FRIENDLY_CAPTCHA_ENDPOINT` (`global` or `eu`), `FRIENDLY_CAPTCHA_START` (`auto`, `focus`, `none`) |
| Altcha | `altcha` | `ALTCHA_HMAC_KEY` | self-hosted proof of work: the package serves the challenge and verifies locally, no third-party request. `ALTCHA_COMPLEXITY` (100000), `ALTCHA_EXPIRY` (1200 seconds), `ALTCHA_CHALLENGE_PATH`, `ALTCHA_CHALLENGE_THROTTLE` (`30,1`: challenge requests per IP, "requests,minutes"), `ALTCHA_SCRIPT_URL`, `ALTCHA_CACHE_STORE` (cache store for replay protection of used solutions, the default store when empty; use a shared store when you run several servers) |

Shared settings: `CAPTCHA_PASS_TTL` (600 seconds), `CAPTCHA_SINGLE_USE` (true), `CAPTCHA_TIMEOUT` (5 seconds), `CAPTCHA_RATE_LIMIT` (10 verify attempts per IP per minute, 0 disables it), `CAPTCHA_SEND_IP`, `CAPTCHA_THEME` (`auto`, `light`, `dark`; `auto` follows `prefers-color-scheme` for providers without an auto theme), `CAPTCHA_SIZE`, `CAPTCHA_LANGUAGE` (defaults to the app locale).

Turnstile is the provider exercised live so far; hCaptcha, reCAPTCHA, Friendly Captcha and Altcha are covered by the test suite and written against their current documentation.

## Content-Security-Policy

`Captcha::cspHosts()` returns the hosts the active driver needs, keyed by directive, so you can feed your CSP config from it:

```php
$hosts = \Webpatser\LivewireGate\Facades\Captcha::cspHosts(); // ['script-src' => [...], 'frame-src' => [...], 'connect-src' => [...]]
```

| Driver | `script-src` | `frame-src` | `connect-src` | other |
|---|---|---|---|---|
| `turnstile` | `https://challenges.cloudflare.com` | `https://challenges.cloudflare.com` | | |
| `hcaptcha` | `https://hcaptcha.com https://*.hcaptcha.com` | `https://hcaptcha.com https://*.hcaptcha.com` | `https://hcaptcha.com https://*.hcaptcha.com` | `style-src https://hcaptcha.com https://*.hcaptcha.com` |
| `recaptcha` | `https://www.google.com/recaptcha/ https://www.gstatic.com/recaptcha/` | `https://www.google.com/recaptcha/ https://recaptcha.google.com/recaptcha/` | `https://www.google.com/recaptcha/` | |
| `friendlycaptcha` | `https://cdn.jsdelivr.net` | `https://*.frcapi.com` | | |
| `altcha` | `https://cdn.jsdelivr.net` (nothing with a self-hosted `ALTCHA_SCRIPT_URL`) | | | the challenge comes from your own app (`'self'`); see the Altcha docs for its worker and style needs under a strict policy |

### Nonce and `csp_safe`

The gate ships one inline `<script>`. On sites with a nonce-based policy set `nonce` in `config/livewire-gate.php` (a string, or a callable returning one); without it the package uses the Vite nonce when your app sets one (`Vite::useCspNonce()`). Provider scripts are loaded with the same nonce.

The script uses no Alpine expressions and no `wire:` expressions with arguments, so it works with Livewire `'csp_safe' => true` and a `script-src` without `'unsafe-eval'`.

## Custom drivers

Server side, register a driver that implements `Webpatser\LivewireGate\Contracts\Driver`:

```php
use Webpatser\LivewireGate\Facades\Captcha;

Captcha::extend('mycaptcha', fn ($app, array $config, string $name) => new MyCaptchaDriver($name, $config));
```

The closure gets the container, the driver config (`livewire-gate.drivers.mycaptcha` merged over the shared settings) and the name. Extending `Webpatser\LivewireGate\Drivers\SiteverifyDriver` gives you the siteverify POST, timeout and error handling for free.

Client side, register an adapter under the same name. It receives a `ctx` and returns (a promise for) a handle with `reset()` and `remove()`:

```js
document.addEventListener('livewire-gate:init', (event) => {
    event.detail.register('mycaptcha', (ctx) => {
        // ctx.element: the container, ctx.widget: the driver's widget() data
        // ctx.loadScript(url, { onload: 'onload', module: false }): loads a provider script once, with the nonce
        // ctx.theme(supportsAuto), ctx.language()
        // ctx.token(token), ctx.expired(), ctx.error(code)
        return ctx.loadScript(ctx.widget.scriptUrl).then(() => {
            const id = window.myCaptcha.render(ctx.element, { sitekey: ctx.widget.siteKey, callback: ctx.token });

            return {
                reset: () => window.myCaptcha.reset(id),
                remove: () => window.myCaptcha.remove(id),
            };
        });
    });
});
```

`window.LivewireGate.register(name, adapter)` also works after the gate script has loaded; gates waiting for that driver start as soon as it is registered.

## Testing

```php
use Webpatser\LivewireGate\Facades\Captcha;

Captcha::fake();        // every driver enabled, every check passes
Captcha::fake(false);   // every check fails

Captcha::markPassed();  // act as a visitor who passed the gate
```

`fake()` gives every driver the site key `fake-site-key` and never sends a request. `Captcha::driver()->verifiedTokens()` lists the tokens verified through the fake.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md).

## Security

See [SECURITY.md](SECURITY.md) for supported versions and how to report a vulnerability.

## License

MIT, see [LICENSE.md](LICENSE.md).
