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

    public static function throttled(int $seconds): string
    {
        return self::get(
            'gate::gate.throttled',
            'Too many attempts. Please try again in :seconds seconds.',
            ['seconds' => max(1, $seconds)],
        );
    }

    /**
     * @param  array<string, scalar>  $replace
     */
    private static function get(string $key, string $fallback, array $replace = []): string
    {
        if (Lang::has($key)) {
            return (string) Lang::get($key, $replace);
        }

        foreach ($replace as $name => $value) {
            $fallback = str_replace(':'.$name, (string) $value, $fallback);
        }

        return $fallback;
    }
}
