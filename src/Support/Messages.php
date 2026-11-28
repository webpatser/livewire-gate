<?php

namespace Webpatser\LivewireGate\Support;

use Illuminate\Support\Facades\Lang;

/**
 * Validation messages from the "gate" translation namespace, with English
 * fallbacks for when the translations are not loaded.
 */
final class Messages
{
    public static function required(): string
    {
        return self::get('gate::gate.required', 'Please complete the security check first.');
    }

    public static function failed(): string
    {
        return self::get('gate::gate.failed', 'The security check failed. Please try again.');
    }

    private static function get(string $key, string $fallback): string
    {
        return Lang::has($key) ? (string) Lang::get($key) : $fallback;
    }
}
