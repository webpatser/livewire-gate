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
    | granted it. The pass expires after "pass_ttl" seconds. With
    | "single_use" the middleware consumes the pass on the first protected
    | request, so every submit needs a fresh check.
    |
    */

    'pass_ttl' => (int) env('CAPTCHA_PASS_TTL', 600),

    'single_use' => (bool) env('CAPTCHA_SINGLE_USE', true),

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

    ],

];
