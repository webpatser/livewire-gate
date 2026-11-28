# Livewire Gate

[![Tests](https://github.com/webpatser/livewire-gate/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/webpatser/livewire-gate/actions/workflows/tests.yml)
[![Packagist Version](https://img.shields.io/packagist/v/webpatser/livewire-gate)](https://packagist.org/packages/webpatser/livewire-gate)
[![License](https://img.shields.io/packagist/l/webpatser/livewire-gate)](LICENSE.md)

Captcha gate for Livewire and Blade: check first, then show the form. Turnstile, hCaptcha, reCAPTCHA, Friendly Captcha, Altcha.

## What sets it apart

Most captcha packages add a field to your form and validate it on submit. Livewire Gate puts the check in front of the form instead.

- **A gate, not a field.** `<x-gate::captcha>` wraps your form. Until the check is verified server side, the protected markup is not in the HTML at all: bots scraping the page never see the form, its fields or its action.
- **Automatic reveal.** The moment the provider hands over a token, the gate verifies it and swaps the page to the real form. No "Continue" button, no click, no blank flash; focus lands on the first form field.
- **Enforced on submit.** A session pass, bound to the driver that granted it and good for a limited number of protected submits (`max_uses`, five by default), is spent by the `captcha` middleware on the routes you protect. Posting the form directly without passing the gate gets a validation error.
- **Works around any form.** Plain Blade forms posting to Fortify or a controller, and Livewire components alike: the `RequiresCaptcha` trait enforces the pass inside component actions.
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
- Once a Livewire component has shown the slot, later updates of that same component keep showing it, also after the pass has run out (`pass_ttl`, or every use spent in another tab). See [The pass runs out while the form is open](#the-pass-runs-out-while-the-form-is-open).
- `driver` picks another driver than the default: `<x-gate::captcha driver="hcaptcha">`.
- `reveal` picks how the form appears after the check: `<x-gate::captcha reveal="reload">` (see [Reveal mode](#reveal-mode-navigate-or-reload)).
- A `captcha` validation error (from the middleware) is shown above the gate.

The gate markup uses plain class names (`gate`, `gate__prompt`, `gate__widget`, `gate__status`, `gate__error`, `gate__error-message`, `gate__retry`, `gate__notice`, `gate__noscript`) and no Tailwind or Flux, so every site can restyle it in its own CSS or in the published views. Keep the `data-gate-*` attributes and the `wire:ignore` on the widget container when you edit them. A `components/captcha.blade.php` published before 1.1.1 decides with `$gateCaptcha->hasPassed($driver)`; change that `@if` to `$gateCaptcha->showsContent($driver)` so the form stays on screen when the pass runs out (a published `livewire/captcha.blade.php` needs no change).

## Automatic reveal

1. The page script renders the provider widget (invisible providers start the check on load and show only a "Checking" status).
2. The provider callback hands the token to the component (`Livewire.find(id).call('verify', token)`).
3. The component validates the token, applies the rate limit, verifies it with the provider and stores the session pass.
4. It redirects to the current full URL, query string included, with Livewire navigate. Livewire fetches the page and swaps the body in one step, so the gate stays visible with a "Loading the form" status until the form replaces it. A same-URL navigate is not a no-op in Livewire: it fetches and swaps like any other navigation.
5. After the swap the first form field after the gate gets focus.

If the navigation never starts (no Livewire navigate available), the script falls back to a full reload after three seconds.

### Reveal mode: `navigate` or `reload`

Apps that do not use Livewire navigate set `reveal` to `reload`, in `config/livewire-gate.php` (`CAPTCHA_REVEAL=reload`) or per gate:

```blade
<x-gate::captcha reveal="reload">
    ...
</x-gate::captcha>
```

With `reload` the gate reveals the form with a plain page load of the same URL instead of a navigate swap, and nothing in the package navigates: not the reveal, not the fallback (a `location.reload()`), not a component's return to the gate. Focus still lands on the first form field: the reveal flashes a one-shot marker in the session, and the revealed page renders a small script (with the nonce) that focuses the field once. There is no blank flash beyond a normal page load. The attribute wins over the config; an unknown value falls back to the config, then to `navigate`. When a check fails, expires or the provider reports an error, the gate shows a message and a "Try again" button, the only button in the gate. Messages go to an accessible status region (`role="status"`, `aria-live="polite"`), and a `<noscript>` message explains that JavaScript is needed.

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

While the pass has uses left, a failed POST (a wrong password, a validation error) redirects back to the form with its errors, as without the gate. When that POST spent the last use, it redirects back to a page that shows the gate again, not the form, so its flashed errors and old input would age out before the form returns. The gate keeps them: on mount it copies the flashed errors and old input into the session (server side only, never into the component snapshot or the HTML), and right before the reveal it flashes them again, so the revealed form shows the same errors and `old()` values it would have shown without the gate. The copy belongs to the page it was taken on, lives no longer than `pass_ttl` and is dropped by `Captcha::forget()`. Password fields are never carried, and neither is the gate's own `captcha` error: after a successful check, "Please complete the security check first" would be stale.

Without a valid pass the middleware throws a validation error on the key `captcha` (redirect back with input for forms, 422 for JSON requests). Every protected request spends one use of the pass; once `max_uses` requests have spent it (or `pass_ttl` has passed) the gate returns. With `max_uses` set to `1` every protected request needs a fresh check, so a failed login shows the gate again. `captcha:hcaptcha` checks a pass from another driver.

## Livewire components

A Livewire form submits to a component action, not to a route, so the middleware cannot see it. Use the `RequiresCaptcha` trait instead; it runs the same pass check as the middleware (`Captcha::ensurePassed()`: same driver binding, `pass_ttl`, `max_uses`, disabled drivers and `fake()`).

```php
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Webpatser\LivewireGate\Livewire\RequiresCaptcha;

class Login extends Component
{
    use RequiresCaptcha;

    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public function mount(): void
    {
        // After a failed attempt the gate returns; the input comes back through old().
        $this->email = (string) old('email', '');
        $this->remember = (bool) old('remember', false);
    }

    public function submit(): void
    {
        $this->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $this->requireCaptcha();

        if (! Auth::attempt(['email' => $this->email, 'password' => $this->password], $this->remember)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        session()->regenerate();

        $this->redirectIntended(route('dashboard'));
    }

    public function render()
    {
        return view('livewire.login');
    }
}
```

```blade
<div>
    <x-gate::captcha>
        <form wire:submit="submit">
            <input type="email" wire:model="email">
            @error('email') <p>{{ $message }}</p> @enderror
            <input type="password" wire:model="password">
            <button type="submit">Log in</button>
        </form>
    </x-gate::captcha>
</div>
```

The API, all on the component:

| Method | What it does |
|---|---|
| `requireCaptcha(?string $driver = null): void` | Checks the pass for the default (or named) driver and spends one of its uses. Without one: a validation error on `captcha` and the gate returns. |
| `returnToGate(?string $reveal = null): void` | Brings the gate back when no use of the pass is left. Call it after `addError()` in an action that reports failure without throwing. Does nothing while the pass still has uses left. |
| `captchaOldInput(): array` | The input flashed for `old()`. Override it to choose the fields yourself. |

Call `requireCaptcha()` after the cheap validation and before the real work: a failed `validate()` before it keeps the pass, so the visitor fixes a typo without a new check.

### The gate returns after a failed attempt

While the pass has uses left, a failed attempt (a wrong password) simply shows its errors on the form. When the attempt spent the last use, the form is still on screen without a pass behind it, and the component returns to the gate:

1. A `ValidationException` thrown after `requireCaptcha()` (its own `captcha` error included) is caught by the trait. After `addError()`, call `$this->returnToGate()` yourself.
2. The component flashes its error bag and its public properties as old input, and redirects to its own page (the URL it was mounted on, query string included, locked against tampering), with navigate or a plain page load as the `reveal` mode of the gate that granted the pass says.
3. The page renders the gate, which carries the errors and input across the check (server side, never in its snapshot or the HTML), passes by itself and reveals the form.
4. The component mounts again. Livewire fills its error bag from the flashed errors by itself, so the error message is back. The input comes back through `old()` in `mount()`, as in the example: restoring arbitrary component state automatically is not sound (locked properties, step state, values your `mount()` computes), so you choose which fields return.

Password fields, token fields (any property name containing `password` or `token`, at any depth), `#[Locked]` properties and values that are not plain data are never flashed. Livewire Form objects are flashed as arrays, so `old('form.email')` works.

While the visitor still holds a valid pass with uses left (or the driver is disabled) nothing returns: the errors simply show on the form, as without the gate.

### Multi-step components

The trait only acts in the actions that call `requireCaptcha()`, so steps that are not the protected submit never touch the pass. Wrap only the step that holds the protected form:

```blade
@if ($step === 1)
    <x-gate::captcha>
        <form wire:submit="submitLogin">...</form>
    </x-gate::captcha>
@else
    {{-- code entry, two-factor, nickname: no gate --}}
@endif
```

After a successful submit one use of the pass is spent and the next steps render outside the gate. If the component later goes back to the protected step (a "start over" action), no extra call is needed: a component that already showed the form shows it again, and one that never did shows the gate, which boots inside the Livewire update like on a page load. The protected submit checks the pass either way.

### The pass runs out while the form is open

A visitor can sit on the form longer than `pass_ttl`, or spend the last use of the pass in another tab. The gate does not pull the form out from under them when the component re-renders (a live select, a validation round trip): replacing a half-filled form with a check would hide their input, and enforcement happens at submit anyway.

- A component that showed the slot keeps showing it on its later updates. The record lives in the session, keyed by the Livewire component id (part of Livewire's checksummed snapshot) and the driver, and only counts in Livewire update requests. Nothing about it is in the snapshot or the HTML, so the client cannot claim it; another session, a new component and every page load decide afresh. The session keeps the last 25 such components.
- The protected submit (`requireCaptcha()` or the middleware) still demands a valid pass. Without one it returns to the gate as after a failed attempt, with the errors and the input: the visitor passes the check and gets the form back filled in.
- A page load without a pass shows the gate and no form markup, as always.

The gate itself also boots when a Livewire update inserts it (a component that never showed the slot renders the gate for the first time): Livewire never runs inline scripts it morphs in, so the gate sends its page script along as a Livewire asset, which Livewire runs once per page. From then on the script boots every gate that enters the page and tears down every gate that leaves it.

### Choosing `max_uses`

`max_uses` (`CAPTCHA_MAX_USES`) is the number of protected submits one pass allows within `pass_ttl`. A higher number lets a visitor fix a wrong password without sitting through the check again, at the cost of more attempts per solved check; a lower number costs the visitor more checks and a bot more solves. Either way the app's own login throttle (Fortify's, `RateLimiter`) still applies, so keep it in place.

- `5` (default): up to five protected submits per check; the gate returns after the fifth or once `pass_ttl` runs out.
- `1`: strict, every protected submit needs a fresh check (the 1.0.0 behaviour). A wrong password costs one automatic round trip through the gate.
- `0`: unlimited submits until `pass_ttl` runs out.

`single_use` (`CAPTCHA_SINGLE_USE`) is deprecated in favour of `max_uses`. It is still honoured when set to `false`, which means unlimited like `max_uses` `0`; `true` defers to `max_uses`.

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

Shared settings: `CAPTCHA_PASS_TTL` (600 seconds), `CAPTCHA_MAX_USES` (5 protected submits per pass, `1` strict, `0` unlimited within the lifetime), `CAPTCHA_SINGLE_USE` (deprecated, see [Choosing `max_uses`](#choosing-max_uses)), `CAPTCHA_REVEAL` (`navigate` or `reload`), `CAPTCHA_TIMEOUT` (5 seconds), `CAPTCHA_RATE_LIMIT` (10 verify attempts per IP per minute, 0 disables it), `CAPTCHA_SEND_IP`, `CAPTCHA_THEME` (`auto`, `light`, `dark`; `auto` follows `prefers-color-scheme` for providers without an auto theme), `CAPTCHA_SIZE`, `CAPTCHA_LANGUAGE` (defaults to the app locale).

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

A gate that a Livewire update inserts brings the script as a Livewire asset (see [The pass runs out while the form is open](#the-pass-runs-out-while-the-form-is-open)). It carries the nonce of the update request; Livewire 4 swaps it for the nonce of the page when Livewire's own scripts carry one (they do with `Vite::useCspNonce()` or `@livewireScripts(['nonce' => ...])`). Livewire 3 does not swap asset nonces, so there, and with a nonce that changes per request and no page nonce known to Livewire 4, the browser blocks that asset under a nonce-based policy; a stable nonce, a hash or `'strict-dynamic'` avoids that. A gate on a page load is not affected.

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
