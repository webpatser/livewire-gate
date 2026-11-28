<?php

namespace Webpatser\LivewireGate\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Webpatser\LivewireGate\CaptchaManager;
use Webpatser\LivewireGate\Support\Messages;

/**
 * Verifies a widget token submitted with the form. Passes everything when
 * the driver is disabled.
 */
class Captcha implements ValidationRule
{
    /**
     * Run even when the field is missing or empty, so a form without a
     * token fails closed without an extra "required" rule.
     */
    public bool $implicit = true;

    public function __construct(protected ?string $driver = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $captcha = app(CaptchaManager::class);

        if (! $captcha->enabled($this->driver)) {
            return;
        }

        if (! is_string($value) || $captcha->verify($value, driver: $this->driver)->failed()) {
            $fail(Messages::failed());
        }
    }
}
