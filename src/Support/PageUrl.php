<?php

namespace Webpatser\LivewireGate\Support;

use Livewire\Livewire;

/**
 * The full URL of the page a gate or a protected component sits on, also
 * when it is resolved inside a Livewire update request.
 */
final class PageUrl
{
    /**
     * The current full URL. Inside a Livewire update request: the same-host
     * referer, otherwise Livewire's original URL (path only).
     */
    public static function current(): string
    {
        if (! Livewire::isLivewireRequest()) {
            return url()->full();
        }

        $referer = (string) request()->headers->get('referer', '');
        $host = parse_url($referer, PHP_URL_HOST);

        if ($referer !== '' && $host === request()->getHost()) {
            return $referer;
        }

        return Livewire::originalUrl();
    }

    /**
     * The path of a URL, normalised to a leading slash and no trailing one.
     */
    public static function path(string $url): string
    {
        return '/'.trim((string) parse_url($url, PHP_URL_PATH), '/');
    }
}
