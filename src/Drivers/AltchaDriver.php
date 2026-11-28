<?php

namespace Webpatser\LivewireGate\Drivers;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Webpatser\LivewireGate\Contracts\Driver;
use Webpatser\LivewireGate\Verification;

/**
 * ALTCHA, self-hosted proof of work. No third-party request: the package
 * serves the challenge and verifies the solution with its own HMAC key.
 *
 * Uses the ALTCHA v1 challenge format ({algorithm, challenge, maxnumber,
 * salt, signature}, SHA-256), which the current widget still accepts:
 * challenge = hex(SHA-256(salt . number)), signature = hex(HMAC-SHA-256(
 * challenge, key)), salt = random hex . "?expires=<unix seconds>&". The widget
 * submits base64(JSON {algorithm, challenge, number, salt, signature, took}).
 * Solved challenges are kept in the cache until they expire, so a solution
 * is accepted once.
 *
 * @see https://altcha.org/docs/integration/proof-of-work-captcha/
 * @see https://altcha.org/docs/integration/security-recommendations/
 * @see https://github.com/altcha-org/altcha-lib/blob/main/src/v1/index.ts
 */
class AltchaDriver implements Driver
{
    public const string ALGORITHM = 'SHA-256';

    public const string ROUTE_NAME = 'livewire-gate.altcha.challenge';

    public const string SCRIPT_URL = 'https://cdn.jsdelivr.net/npm/altcha@3.7.0/dist/main/altcha.min.js';

    public const string EXPIRED = 'challenge-expired';

    public const string REPLAYED = 'solution-replayed';

    public const int DEFAULT_COMPLEXITY = 100000;

    public const int DEFAULT_EXPIRY = 1200;

    protected const string CACHE_PREFIX = 'livewire-gate:altcha:';

    protected const int SALT_BYTES = 12;

    /**
     * A v1 payload is a few hundred characters; anything far beyond is junk.
     */
    protected const int MAX_TOKEN_LENGTH = 2048;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        protected string $name,
        protected array $config = [],
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function enabled(): bool
    {
        return $this->hmacKey() !== null;
    }

    /**
     * ALTCHA has no site key.
     */
    public function siteKey(): ?string
    {
        return null;
    }

    public function invisible(): bool
    {
        return false;
    }

    /**
     * A fresh challenge for the widget.
     *
     * @return array{algorithm: string, challenge: string, maxnumber: int, salt: string, signature: string}
     */
    public function createChallenge(): array
    {
        $salt = bin2hex(random_bytes(self::SALT_BYTES)).'?expires='.(now()->getTimestamp() + $this->expiry()).'&';
        $challenge = $this->hash($salt, random_int(0, $this->complexity() - 1));

        return [
            'algorithm' => self::ALGORITHM,
            'challenge' => $challenge,
            'maxnumber' => $this->complexity(),
            'salt' => $salt,
            'signature' => $this->sign($challenge),
        ];
    }

    public function verify(string $token, ?string $ip = null): Verification
    {
        if (! $this->enabled()) {
            return Verification::fail([Verification::MISSING_INPUT_SECRET]);
        }

        if (trim($token) === '') {
            return Verification::fail([Verification::MISSING_INPUT_RESPONSE]);
        }

        $payload = $this->decode($token);

        if ($payload === null) {
            return $this->logged(Verification::fail([Verification::INVALID_INPUT_RESPONSE]), 'malformed payload');
        }

        $expected = $this->hash($payload['salt'], $payload['number']);

        if (! hash_equals(self::ALGORITHM, $payload['algorithm'])
            || ! hash_equals($expected, $payload['challenge'])
            || ! hash_equals($this->sign($expected), $payload['signature'])) {
            return $this->logged(Verification::fail([Verification::INVALID_INPUT_RESPONSE]), 'solution or signature mismatch');
        }

        $remaining = $this->expiresAt($payload['salt']) - now()->getTimestamp();

        if ($remaining <= 0) {
            return $this->logged(Verification::fail([self::EXPIRED]));
        }

        if (! $this->cache()->add(self::CACHE_PREFIX.$expected, true, $remaining)) {
            return $this->logged(Verification::fail([self::REPLAYED]));
        }

        return Verification::pass();
    }

    /**
     * Served from jsDelivr by default. The ALTCHA docs also show the script
     * self-hosted (download it from the altcha npm package or GitHub and set
     * "script_url" to the local path).
     */
    public function scriptUrl(): string
    {
        $url = $this->config['script_url'] ?? null;

        return filled($url) ? (string) $url : self::SCRIPT_URL;
    }

    /**
     * The challenge comes from this application, so only the script host
     * is foreign; a self-hosted script needs nothing beyond 'self'.
     */
    public function cspHosts(): array
    {
        $url = $this->scriptUrl();
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_PORT);

        return [
            'script-src' => is_string($scheme) && is_string($host) ? [$scheme.'://'.$host.($port ? ':'.$port : '')] : [],
            'frame-src' => [],
            'connect-src' => [],
        ];
    }

    /**
     * Adds "challengeUrl" (the widget's "challenge" attribute) and
     * "scriptModule" (the widget is an ES module).
     */
    public function widget(): array
    {
        return [
            'driver' => $this->name(),
            'siteKey' => null,
            'scriptUrl' => $this->scriptUrl(),
            'theme' => $this->config['theme'] ?? null,
            'size' => $this->config['size'] ?? null,
            'language' => $this->language(),
            'action' => null,
            'invisible' => false,
            'challengeUrl' => $this->challengeUrl(),
            'scriptModule' => true,
        ];
    }

    public function challengeUrl(): string
    {
        return Route::has(self::ROUTE_NAME)
            ? route(self::ROUTE_NAME)
            : url($this->challengePath());
    }

    public function challengePath(): string
    {
        $path = $this->config['challenge_path'] ?? null;

        return '/'.trim(filled($path) ? (string) $path : 'livewire-gate/altcha/challenge', '/');
    }

    public function complexity(): int
    {
        $complexity = $this->config['complexity'] ?? null;

        return is_numeric($complexity) && (int) $complexity > 0 ? (int) $complexity : self::DEFAULT_COMPLEXITY;
    }

    public function expiry(): int
    {
        $expiry = $this->config['expiry'] ?? null;

        return is_numeric($expiry) && (int) $expiry > 0 ? (int) $expiry : self::DEFAULT_EXPIRY;
    }

    /**
     * @return array{algorithm: string, challenge: string, number: int, salt: string, signature: string}|null
     */
    protected function decode(string $token): ?array
    {
        if (strlen($token) > self::MAX_TOKEN_LENGTH) {
            return null;
        }

        $json = base64_decode($token, true);
        $payload = is_string($json) ? json_decode($json, true) : null;

        if (! is_array($payload)) {
            return null;
        }

        foreach (['algorithm', 'challenge', 'salt', 'signature'] as $field) {
            if (! is_string($payload[$field] ?? null)) {
                return null;
            }
        }

        if (! is_int($payload['number'] ?? null) || $payload['number'] < 0) {
            return null;
        }

        return [
            'algorithm' => $payload['algorithm'],
            'challenge' => $payload['challenge'],
            'number' => $payload['number'],
            'salt' => $payload['salt'],
            'signature' => $payload['signature'],
        ];
    }

    /**
     * The "expires" parameter in the salt, or 0 when it is missing.
     */
    protected function expiresAt(string $salt): int
    {
        $query = strstr($salt, '?');

        if ($query === false) {
            return 0;
        }

        parse_str(substr($query, 1), $parameters);
        $expires = $parameters['expires'] ?? null;

        return is_string($expires) && ctype_digit($expires) ? (int) $expires : 0;
    }

    protected function hash(string $salt, int $number): string
    {
        return hash('sha256', $salt.$number);
    }

    protected function sign(string $challenge): string
    {
        return hash_hmac('sha256', $challenge, (string) $this->hmacKey());
    }

    protected function hmacKey(): ?string
    {
        $key = $this->config['hmac_key'] ?? null;

        return filled($key) ? (string) $key : null;
    }

    protected function language(): string
    {
        $language = $this->config['language'] ?? null;

        return filled($language) ? (string) $language : App::getLocale();
    }

    protected function cache(): Repository
    {
        $store = $this->config['cache_store'] ?? null;

        return Cache::store(filled($store) ? (string) $store : null);
    }

    protected function logged(Verification $verification, ?string $reason = null): Verification
    {
        Log::debug('Captcha verification failed.', array_filter([
            'driver' => $this->name(),
            'error_codes' => $verification->errorCodes,
            'reason' => $reason,
        ], fn (mixed $value): bool => $value !== null));

        return $verification;
    }
}
