<?php

namespace Webpatser\LivewireGate\Drivers;

use Illuminate\Http\Client\PendingRequest;
use Webpatser\LivewireGate\Verification;

/**
 * Friendly Captcha v2.
 *
 * The API key travels in the X-API-Key header, the body carries only the
 * widget response and the site key. The docs suggest accepting a visitor
 * when siteverify answers with a non-200 status; this package fails closed
 * instead, like every other driver.
 *
 * @see https://developer.friendlycaptcha.com/docs/v2/api/siteverify
 * @see https://developer.friendlycaptcha.com/docs/v2/getting-started/install
 * @see https://developer.friendlycaptcha.com/docs/v2/guides/csp
 */
class FriendlyCaptchaDriver extends SiteverifyDriver
{
    public const string ENDPOINT = 'https://global.frcapi.com/api/v2/captcha/siteverify';

    public const string EU_ENDPOINT = 'https://eu.frcapi.com/api/v2/captcha/siteverify';

    public const string SCRIPT_URL = 'https://cdn.jsdelivr.net/npm/@friendlycaptcha/sdk@1.1.5/site.min.js';

    /**
     * The documented maximum size of a widget response (16 KB).
     */
    protected int $maxTokenLength = 16384;

    protected function endpoint(): string
    {
        if (filled($this->config['endpoint'] ?? null)) {
            return (string) $this->config['endpoint'];
        }

        return $this->apiEndpoint() === 'eu' ? self::EU_ENDPOINT : self::ENDPOINT;
    }

    public function scriptUrl(): string
    {
        $url = $this->config['script_url'] ?? null;

        return filled($url) ? (string) $url : self::SCRIPT_URL;
    }

    /**
     * The docs list only frame-src (https://*.frcapi.com, which covers the
     * global and the EU API); script-src is the host the SDK is loaded from.
     */
    public function cspHosts(): array
    {
        $api = $this->apiEndpoint();

        return [
            'script-src' => array_values(array_filter([self::origin($this->scriptUrl())])),
            'frame-src' => in_array($api, ['global', 'eu'], true)
                ? ['https://*.frcapi.com']
                : array_values(array_filter([self::origin($api)])),
            'connect-src' => [],
        ];
    }

    /**
     * Adds "apiEndpoint" (data-api-endpoint: "global", "eu" or a URL),
     * "startMode" (data-start: "auto", "focus" or "none") and "scriptModule"
     * (the SDK is an ES module).
     */
    public function widget(): array
    {
        return [
            ...parent::widget(),
            'apiEndpoint' => $this->apiEndpoint(),
            'startMode' => $this->startMode(),
            'scriptModule' => true,
        ];
    }

    protected function request(): PendingRequest
    {
        return parent::request()->withHeaders(['X-API-Key' => (string) $this->secretKey()]);
    }

    /**
     * The key goes in the header, so the body holds no secret and no IP
     * (the v2 API takes neither).
     */
    protected function payload(string $token, ?string $ip): array
    {
        $payload = ['response' => $token];

        if ($this->siteKey() !== null) {
            $payload['sitekey'] = $this->siteKey();
        }

        return $payload;
    }

    /**
     * The origin the puzzle was solved on becomes the hostname.
     */
    protected function evaluate(array $body): Verification
    {
        $origin = $body['data']['challenge']['origin'] ?? null;

        if (is_string($origin) && $origin !== '') {
            $body['hostname'] = parse_url($origin, PHP_URL_HOST) ?: null;
        }

        return parent::evaluate($body);
    }

    /**
     * Friendly Captcha answers {"success": false, "error": {"error_code": ...}}.
     */
    protected function errorCodes(array $body): array
    {
        $code = $body['error']['error_code'] ?? null;

        return is_scalar($code) && $code !== '' ? [(string) $code] : [];
    }

    protected function apiEndpoint(): string
    {
        $endpoint = $this->config['api_endpoint'] ?? null;

        return filled($endpoint) ? (string) $endpoint : 'global';
    }

    protected function startMode(): string
    {
        $mode = $this->config['start'] ?? null;

        return in_array($mode, ['auto', 'focus', 'none'], true) ? $mode : 'auto';
    }

    protected static function origin(string $url): ?string
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($scheme) || ! is_string($host)) {
            return null;
        }

        $port = parse_url($url, PHP_URL_PORT);

        return $scheme.'://'.$host.($port ? ':'.$port : '');
    }
}
