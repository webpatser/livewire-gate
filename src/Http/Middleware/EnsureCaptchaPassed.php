<?php

namespace Webpatser\LivewireGate\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Webpatser\LivewireGate\CaptchaManager;

/**
 * Requires a valid session pass and spends one of its uses ("max_uses").
 * Without one the request is
 * rejected with a validation error on "captcha": a redirect back with the
 * input (password fields excluded) for forms, 422 for JSON.
 *
 * Usage: ->middleware('captcha') or ->middleware('captcha:hcaptcha').
 */
class EnsureCaptchaPassed
{
    public function __construct(protected CaptchaManager $captcha) {}

    /**
     * @param  Closure(Request): Response  $next
     *
     * @throws ValidationException
     */
    public function handle(Request $request, Closure $next, ?string $driver = null): Response
    {
        $this->captcha->ensurePassed($driver);

        return $next($request);
    }
}
