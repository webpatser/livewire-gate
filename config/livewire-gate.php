<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default driver
    |--------------------------------------------------------------------------
    |
    | The captcha provider used by the gate, the middleware and the rule when
    | no driver is named explicitly. Built in: "turnstile", "hcaptcha" and
    | "recaptcha". Register your own with Captcha::extend().
    |
    */

    'default' => env('CAPTCHA_DRIVER', 'turnstile'),

    /*
    |--------------------------------------------------------------------------
    | Session pass
    |--------------------------------------------------------------------------
    |
    | A verified check stores a pass in the session, bound to the driver that
    | granted it. The pass expires after "pass_ttl" seconds or once
    | "max_uses" protected submits (middleware or requireCaptcha()) have
    | spent it, whichever comes first. 1 is strict: every submit needs a
    | fresh check. 0 means unlimited within "pass_ttl".
    |
    | "single_use" is deprecated, use "max_uses". It is only read when set
    | to false, which still means unlimited; true defers to "max_uses".
    |
    */

    'pass_ttl' => (int) env('CAPTCHA_PASS_TTL', 600),

    'max_uses' => (int) env('CAPTCHA_MAX_USES', 5),

    'single_use' => (bool) env('CAPTCHA_SINGLE_USE', true),

    /*
    |--------------------------------------------------------------------------
    | Reveal
    |--------------------------------------------------------------------------
    |
    | How the gate swaps to the form after a pass, and how a component using
    | RequiresCaptcha returns to the gate: "navigate" (Livewire navigate) or
    | "reload" (a plain page load, for apps that do not use navigate). The
    | <x-gate::captcha reveal="..."> attribute overrides it per gate.
    |
    */

    'reveal' => env('CAPTCHA_REVEAL', 'navigate'),

    /*
    |--------------------------------------------------------------------------
    | Verification
    |--------------------------------------------------------------------------
    |
    | "timeout" is the number of seconds to wait for the provider. A timeout,
    | a connection error or an unexpected response never grants a pass.
    | "send_ip" forwards the visitor IP to the provider. "rate_limit" is the
    | number of verify attempts allowed per IP per minute.
    |
    */

    'timeout' => (int) env('CAPTCHA_TIMEOUT', 5),

    'send_ip' => (bool) env('CAPTCHA_SEND_IP', true),

    'rate_limit' => (int) env('CAPTCHA_RATE_LIMIT', 10),

    /*
    |--------------------------------------------------------------------------
    | Content Security Policy nonce
    |--------------------------------------------------------------------------
    |
    | Null, or the nonce string to put on the script tag for sites that run a
    | strict Content-Security-Policy.
    |
    */

    'nonce' => null,

    /*
    |--------------------------------------------------------------------------
    | Widget appearance
    |--------------------------------------------------------------------------
    |
    | Shared defaults, overridable per driver. A null language means the
    | current application locale.
    |
    */

    'theme' => env('CAPTCHA_THEME', 'auto'),

    'size' => env('CAPTCHA_SIZE', 'normal'),

    'language' => env('CAPTCHA_LANGUAGE'),

    /*
    |--------------------------------------------------------------------------
    | Drivers
    |--------------------------------------------------------------------------
    |
    | A driver without its secret is disabled: the gate shows its content
    | directly and the middleware and rule let every request through.
    |
    */

    'drivers' => [

        'turnstile' => [
            'site_key' => env('TURNSTILE_SITE_KEY'),
            'secret_key' => env('TURNSTILE_SECRET_KEY'),
            'action' => env('TURNSTILE_ACTION'),
        ],

        'hcaptcha' => [
            'site_key' => env('HCAPTCHA_SITE_KEY'),
            'secret_key' => env('HCAPTCHA_SECRET_KEY'),
        ],

        'recaptcha' => [
            'site_key' => env('RECAPTCHA_SITE_KEY'),
            'secret_key' => env('RECAPTCHA_SECRET_KEY'),
            'version' => env('RECAPTCHA_VERSION', 'v2'),
            'min_score' => (float) env('RECAPTCHA_MIN_SCORE', 0.5),
            'action' => env('RECAPTCHA_ACTION'),
            'domain' => env('RECAPTCHA_DOMAIN', 'www.google.com'),
        ],

        // "api_endpoint" is "global", "eu" (paid plans) or a URL; "start" is
        // when the puzzle starts: "auto", "focus" or "none".
        'friendlycaptcha' => [
            'site_key' => env('FRIENDLY_CAPTCHA_SITE_KEY'),
            'secret_key' => env('FRIENDLY_CAPTCHA_API_KEY'),
            'api_endpoint' => env('FRIENDLY_CAPTCHA_ENDPOINT', 'global'),
            'start' => env('FRIENDLY_CAPTCHA_START', 'auto'),
        ],

        // Self-hosted proof of work: no third-party request. "complexity" is
        // the highest number the browser may have to try, "expiry" the
        // challenge lifetime in seconds. The challenge is served at
        // "challenge_path", throttled to "challenge_throttle" (per IP,
        // "requests,minutes"). Set "script_url" to serve the widget yourself.
        'altcha' => [
            'hmac_key' => env('ALTCHA_HMAC_KEY'),
            'complexity' => (int) env('ALTCHA_COMPLEXITY', 100000),
            'expiry' => (int) env('ALTCHA_EXPIRY', 1200),
            'challenge_path' => env('ALTCHA_CHALLENGE_PATH', 'livewire-gate/altcha/challenge'),
            'challenge_throttle' => env('ALTCHA_CHALLENGE_THROTTLE', '30,1'),
            'script_url' => env('ALTCHA_SCRIPT_URL'),
            'cache_store' => env('ALTCHA_CACHE_STORE'),
        ],

    ],

];
