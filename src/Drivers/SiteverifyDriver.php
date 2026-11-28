<?php

namespace Webpatser\LivewireGate\Drivers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Webpatser\LivewireGate\Contracts\Driver;
use Webpatser\LivewireGate\Verification;

/**
 * Shared behaviour for providers that verify a widget token with a
 * "siteverify" form POST answering {"success": bool, "error-codes": [...]}.
 */
abstract class SiteverifyDriver implements Driver
{
    /**
     * Tokens longer than this are rejected without a request.
     */
    protected int $maxTokenLength = 4096;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        protected string $name,
        protected array $config = [],
    ) {}

    /**
     * The siteverify endpoint.
     */
    abstract protected function endpoint(): string;

    public function name(): string
    {
        return $this->name;
    }

    public function enabled(): bool
    {
        return filled($this->secretKey());
    }

    public function siteKey(): ?string
    {
        $key = $this->config['site_key'] ?? null;

        return filled($key) ? (string) $key : null;
    }

    public function invisible(): bool
    {
        return false;
    }

    public function verify(string $token, ?string $ip = null): Verification
    {
        if (! $this->enabled()) {
            return Verification::fail([Verification::MISSING_INPUT_SECRET]);
        }

        if (trim($token) === '') {
            return Verification::fail([Verification::MISSING_INPUT_RESPONSE]);
        }

        if (strlen($token) > $this->maxTokenLength) {
            return Verification::fail([Verification::INVALID_INPUT_RESPONSE]);
        }

        try {
            $response = $this->request()->post($this->endpoint(), $this->payload($token, $ip));
        } catch (ConnectionException $exception) {
            return $this->logged(Verification::fail([Verification::CONNECTION_FAILED]), $exception->getMessage());
        }

        $body = $response->successful() ? $response->json() : null;

        if (! is_array($body) || ! is_bool($body['success'] ?? null)) {
            return $this->logged(Verification::fail([Verification::INVALID_RESPONSE]), 'HTTP '.$response->status());
        }

        return $this->logged($this->evaluate($body));
    }

    public function widget(): array
    {
        return [
            'driver' => $this->name(),
            'siteKey' => $this->siteKey(),
            'scriptUrl' => $this->scriptUrl(),
            'theme' => $this->config['theme'] ?? null,
            'size' => $this->config['size'] ?? null,
            'language' => $this->language(),
            'action' => $this->action(),
            'invisible' => $this->invisible(),
        ];
    }

    /**
     * The HTTP request the payload is posted with. Drivers that
     * authenticate with a header add it here.
     */
    protected function request(): PendingRequest
    {
        return Http::asForm()
            ->acceptJson()
            ->timeout($this->timeout())
            ->connectTimeout($this->timeout());
    }

    /**
     * The form fields posted to the endpoint.
     *
     * @return array<string, string>
     */
    protected function payload(string $token, ?string $ip): array
    {
        $payload = [
            'secret' => (string) $this->secretKey(),
            'response' => $token,
        ];

        if (($this->config['send_ip'] ?? true) && filled($ip)) {
            $payload['remoteip'] = $ip;
        }

        return $payload;
    }

    /**
     * Turn a decoded provider response into a Verification.
     *
     * @param  array<string, mixed>  $body
     */
    protected function evaluate(array $body): Verification
    {
        $score = isset($body['score']) && is_numeric($body['score']) ? (float) $body['score'] : null;
        $action = isset($body['action']) && is_string($body['action']) ? $body['action'] : null;
        $hostname = isset($body['hostname']) && is_string($body['hostname']) ? $body['hostname'] : null;

        if ($body['success'] !== true) {
            return Verification::fail($this->errorCodes($body), $score, $action, $hostname);
        }

        $expected = $this->action();

        if ($expected !== null && $action !== $expected) {
            return Verification::fail([Verification::ACTION_MISMATCH], $score, $action, $hostname);
        }

        return Verification::pass($score, $action, $hostname);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return list<string>
     */
    protected function errorCodes(array $body): array
    {
        $codes = $body['error-codes'] ?? [];

        return array_values(array_map('strval', array_filter((array) $codes, 'is_scalar')));
    }

    protected function secretKey(): ?string
    {
        $key = $this->config['secret_key'] ?? null;

        return filled($key) ? (string) $key : null;
    }

    protected function action(): ?string
    {
        $action = $this->config['action'] ?? null;

        return filled($action) ? (string) $action : null;
    }

    protected function language(): string
    {
        $language = $this->config['language'] ?? null;

        return filled($language) ? (string) $language : App::getLocale();
    }

    protected function timeout(): int
    {
        return max(1, (int) ($this->config['timeout'] ?? 5));
    }

    protected function logged(Verification $verification, ?string $reason = null): Verification
    {
        if ($verification->failed()) {
            Log::debug('Captcha verification failed.', array_filter([
                'driver' => $this->name(),
                'error_codes' => $verification->errorCodes,
                'score' => $verification->score,
                'reason' => $reason,
            ], fn (mixed $value): bool => $value !== null));
        }

        return $verification;
    }
}
