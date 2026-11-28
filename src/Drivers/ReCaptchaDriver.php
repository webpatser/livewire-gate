<?php

namespace Webpatser\LivewireGate\Drivers;

use Webpatser\LivewireGate\Verification;

/**
 * Google reCAPTCHA v2 (checkbox) and v3 (score).
 *
 * @see https://developers.google.com/recaptcha/docs/verify
 * @see https://developers.google.com/recaptcha/docs/v3
 */
class ReCaptchaDriver extends SiteverifyDriver
{
    public const float DEFAULT_MIN_SCORE = 0.5;

    protected function endpoint(): string
    {
        return (string) ($this->config['endpoint'] ?? 'https://'.$this->domain().'/recaptcha/api/siteverify');
    }

    public function version(): int
    {
        return (int) ltrim(strtolower((string) ($this->config['version'] ?? 'v2')), 'v') === 3 ? 3 : 2;
    }

    public function minScore(): float
    {
        $score = $this->config['min_score'] ?? null;

        return is_numeric($score) ? (float) $score : self::DEFAULT_MIN_SCORE;
    }

    public function invisible(): bool
    {
        return $this->version() === 3;
    }

    public function scriptUrl(): string
    {
        $base = 'https://'.$this->domain().'/recaptcha/api.js';

        return $this->version() === 3
            ? $base.'?render='.rawurlencode((string) $this->siteKey())
            : $base.'?render=explicit';
    }

    public function cspHosts(): array
    {
        $domain = 'https://'.$this->domain().'/recaptcha/';

        return [
            'script-src' => [$domain, 'https://www.gstatic.com/recaptcha/'],
            'frame-src' => [$domain, 'https://recaptcha.google.com/recaptcha/'],
            'connect-src' => [$domain],
        ];
    }

    public function widget(): array
    {
        return [...parent::widget(), 'version' => $this->version()];
    }

    /**
     * v3 adds a score threshold on top of the shared checks. A v3 response
     * without a score never passes.
     */
    protected function evaluate(array $body): Verification
    {
        $verification = parent::evaluate($body);

        if ($verification->failed() || $this->version() === 2) {
            return $verification;
        }

        if ($verification->score === null || $verification->score < $this->minScore()) {
            return Verification::fail(
                [Verification::SCORE_TOO_LOW],
                $verification->score,
                $verification->action,
                $verification->hostname,
            );
        }

        return $verification;
    }

    /**
     * "www.google.com", or "www.recaptcha.net" where google.com is blocked.
     */
    protected function domain(): string
    {
        $domain = $this->config['domain'] ?? null;

        return filled($domain) ? (string) $domain : 'www.google.com';
    }
}
