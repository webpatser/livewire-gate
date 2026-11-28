<?php

namespace Webpatser\LivewireGate\Drivers;

/**
 * hCaptcha.
 *
 * @see https://docs.hcaptcha.com/
 */
class HCaptchaDriver extends SiteverifyDriver
{
    public const string ENDPOINT = 'https://api.hcaptcha.com/siteverify';

    public const string SCRIPT_URL = 'https://js.hcaptcha.com/1/api.js?render=explicit';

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
        $hosts = ['https://hcaptcha.com', 'https://*.hcaptcha.com'];

        return [
            'script-src' => $hosts,
            'frame-src' => $hosts,
            'connect-src' => $hosts,
            'style-src' => $hosts,
        ];
    }

    /**
     * hCaptcha recommends sending the site key to prevent tokens issued for
     * another site key from being redeemed here.
     */
    protected function payload(string $token, ?string $ip): array
    {
        $payload = parent::payload($token, $ip);

        if ($this->siteKey() !== null) {
            $payload['sitekey'] = $this->siteKey();
        }

        return $payload;
    }
}
