<?php

namespace Webpatser\LivewireGate\Support;

/**
 * How the gate swaps to the form after a pass, and how a protected
 * component returns to the gate: "navigate" (Livewire navigate, the
 * default) or "reload" (a plain page load, for apps that ban navigate).
 */
final class Reveal
{
    public const string NAVIGATE = 'navigate';

    public const string RELOAD = 'reload';

    /**
     * The mode of the gate that granted the last pass, so a protected
     * component returns to the gate the same way.
     */
    public const string SESSION_KEY = 'livewire-gate.reveal';

    /**
     * Flashed by a reload reveal: the next render of the revealed page
     * focuses the first form field.
     */
    public const string FOCUS_KEY = 'livewire-gate.focus';

    /**
     * The effective mode: $mode when valid, otherwise the configured one,
     * otherwise "navigate".
     */
    public static function mode(?string $mode = null): string
    {
        foreach ([$mode, config('livewire-gate.reveal')] as $candidate) {
            if ($candidate === self::NAVIGATE || $candidate === self::RELOAD) {
                return $candidate;
            }
        }

        return self::NAVIGATE;
    }

    public static function navigates(?string $mode = null): bool
    {
        return self::mode($mode) === self::NAVIGATE;
    }

    public static function remember(string $mode): void
    {
        session()->put(self::SESSION_KEY, self::mode($mode));
    }

    /**
     * The mode remembered from the gate that granted the last pass.
     */
    public static function remembered(): ?string
    {
        $mode = session(self::SESSION_KEY);

        return $mode === self::NAVIGATE || $mode === self::RELOAD ? $mode : null;
    }

    public static function flashFocus(string $url): void
    {
        session()->flash(self::FOCUS_KEY, PageUrl::path($url));
    }

    /**
     * Whether a reload reveal asked to focus the form on $url. One shot.
     */
    public static function pullFocus(string $url): bool
    {
        $path = session()->pull(self::FOCUS_KEY);

        return is_string($path) && $path === PageUrl::path($url);
    }
}
