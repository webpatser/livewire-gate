# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.1.0] - 2026-11-28

### Added
- `Webpatser\LivewireGate\Livewire\RequiresCaptcha` trait for Livewire components whose forms submit to an action instead of a route: `requireCaptcha(?string $driver = null)` checks the pass and spends one of its uses, with the same driver binding, `pass_ttl`, disabled-driver and `fake()` behaviour as the middleware.
- `max_uses` config option (`CAPTCHA_MAX_USES`, default `5`): the number of protected submits (middleware or `requireCaptcha()`) one pass allows within `pass_ttl`. `1` is strict (one check per submit), `0` is unlimited within `pass_ttl`. The session pass carries a `uses` counter; passes written by 1.0.0 without one count from zero. `Captcha::maxUses()` returns the resolved limit.
- The gate returns after a failed attempt: when an action fails after spending the last use of the pass (a `ValidationException`, caught by the trait, or `returnToGate()` after `addError()`), the component flashes its errors and its public input (password, token and locked properties excluded) and reloads its page; the gate carries them across the check and the remounted component gets its errors back by itself and its input through `old()`. Nothing happens while the pass has uses left: the errors show on the form directly.
- `Captcha::ensurePassed(?string $driver = null)`: the one pass check behind the middleware and the trait.
- `reveal` config option (`CAPTCHA_REVEAL`): `navigate` (default) or `reload`, a plain page load for apps that do not use Livewire navigate, with focus on the first form field through a one-shot session marker. Also as an attribute: `<x-gate::captcha reveal="reload">`. In `reload` mode nothing navigates: not the reveal, not the fallback, not the return to the gate.
- The gate root carries `data-gate-reveal` for the page script.

### Changed
- A pass now allows five protected submits instead of one: the default changed from one use to five, so a wrong password shows the form with its error directly instead of sending the visitor through the check again. Set `CAPTCHA_MAX_USES=1` (or `max_uses` to `1`) for the old one-check-per-submit behaviour.
- `single_use` is deprecated in favour of `max_uses`. An explicit `single_use` false still means unlimited within `pass_ttl`; `single_use` true now defers to `max_uses`.
- `Captcha::consume()` spends one use and returns true when a use was available; `Captcha::hasPassed()` is true while at least one use is left.
- The `captcha` middleware calls `Captcha::ensurePassed()`, which spends one use of the pass.
- The page script's reload fallback no longer fires once the page is already unloading.

## [1.0.0] - 2026-11-28

### Added
- `<x-gate::captcha>` Blade component that wraps a form. Until the check is verified server side it renders the `gate-captcha` Livewire component and never the slot, so the protected markup is not in the HTML.
- Automatic reveal: when the provider hands over a token the gate verifies it and swaps the page to the real form with Livewire navigate, with a full reload as fallback and focus on the first form field. The only button in the gate is "Try again" in the error state.
- Session pass bound to the driver that granted it, with `pass_ttl` expiry and `single_use` (default on), spent by the `captcha` middleware.
- `captcha` route middleware (optional driver parameter, for example `captcha:hcaptcha`) that throws a validation error on the `captcha` key without a valid pass (422 for JSON requests).
- `Webpatser\LivewireGate\Rules\Captcha` validation rule for the token-in-the-form flow.
- Five drivers: Cloudflare Turnstile (default), hCaptcha, Google reCAPTCHA (v2 checkbox and v3 score with `min_score`), Friendly Captcha and self-hosted Altcha (package-served challenge route, local verification with an HMAC key, replay protection).
- Custom drivers through `Captcha::extend()` and the `Contracts\Driver` contract, a `SiteverifyDriver` base class, and client side adapters registered with the `livewire-gate:init` event or `window.LivewireGate.register()`.
- `Captcha::cspHosts()` returning the `script-src`, `frame-src` and `connect-src` hosts of the active driver, optional script nonce (configured string, callable or Vite nonce), and compatibility with Livewire `csp_safe` (no Alpine expressions).
- Fail closed verification: a timeout, a connection error or an unexpected provider response never grants a pass. Verify attempts are rate limited per IP (`rate_limit`).
- A driver without its secret is disabled; in production a warning is logged.
- `Captcha::fake()`, `Captcha::fake(false)` and `Captcha::markPassed()` for tests.
- Errors and old input survive the gate: when a protected POST fails and redirects back, the flashed errors and old input are kept server side in the session (never in the component snapshot or the HTML), bound to the page, limited to `pass_ttl` and dropped by `Captcha::forget()`, then flashed again right before the reveal, so the revealed form shows them. Password fields and the package's own `captcha` error are never carried.
- Translations in seven locales: `de`, `en`, `es`, `fr`, `it`, `nl` and `pt`, publishable config, views and language files (`gate-config`, `gate-views`, `gate-lang`).

[Unreleased]: https://github.com/webpatser/livewire-gate/compare/v1.1.0...HEAD
[1.1.0]: https://github.com/webpatser/livewire-gate/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/webpatser/livewire-gate/releases/tag/v1.0.0
