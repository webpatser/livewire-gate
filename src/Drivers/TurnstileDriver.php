<?php

namespace Webpatser\LivewireGate\Drivers;

/**
 * Cloudflare Turnstile.
 *
 * @see https://developers.cloudflare.com/turnstile/get-started/server-side-validation/
 */
class TurnstileDriver extends SiteverifyDriver
{
    public const string ENDPOINT = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public const string SCRIPT_URL = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';

    protected int $maxTokenLength = 2048;

    protected function endpoint(): string
    {
        return (string) ($this->config['endpoint'] ?? self::ENDPOINT);
    }

    public function scriptUrl(): string
    {
        return (string) ($this->config['script_url'] ?? self::SCRIPT_URL);
    }

    public function cspHosts(): array
    {
        return [
            'script-src' => ['https://challenges.cloudflare.com'],
            'frame-src' => ['https://challenges.cloudflare.com'],
            'connect-src' => [],
        ];
    }
}
