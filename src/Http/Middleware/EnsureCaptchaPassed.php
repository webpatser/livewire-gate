<?php

namespace Webpatser\LivewireGate\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Webpatser\LivewireGate\CaptchaManager;
use Webpatser\LivewireGate\Support\Messages;

/**
 * Requires a valid session pass and spends it. Without one the request is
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
        if (! $this->captcha->consume($driver)) {
            throw ValidationException::withMessages([
                'captcha' => Messages::required(),
            ]);
        }

        return $next($request);
    }
}
