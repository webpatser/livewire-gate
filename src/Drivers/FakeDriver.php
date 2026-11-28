<?php

namespace Webpatser\LivewireGate\Drivers;

use Webpatser\LivewireGate\Contracts\Driver;
use Webpatser\LivewireGate\Verification;

/**
 * Wraps a real driver for tests: always enabled, never calls the provider,
 * and answers every verify with the configured outcome.
 */
class FakeDriver implements Driver
{
    public const string FAKE_SITE_KEY = 'fake-site-key';

    /**
     * @var list<string>
     */
    protected array $verified = [];

    public function __construct(
        protected Driver $driver,
        protected bool $passes = true,
    ) {}

    public function name(): string
    {
        return $this->driver->name();
    }

    public function enabled(): bool
    {
        return true;
    }

    public function siteKey(): string
    {
        return $this->driver->siteKey() ?? self::FAKE_SITE_KEY;
    }

    public function verify(string $token, ?string $ip = null): Verification
    {
        $this->verified[] = $token;

        return $this->passes
            ? Verification::pass($this->driver->invisible() ? 1.0 : null)
            : Verification::fail([Verification::FAKE_FAILURE]);
    }

    public function scriptUrl(): ?string
    {
        return $this->driver->scriptUrl();
    }

    public function cspHosts(): array
    {
        return $this->driver->cspHosts();
    }

    public function widget(): array
    {
        return [...$this->driver->widget(), 'siteKey' => $this->siteKey()];
    }

    public function invisible(): bool
    {
        return $this->driver->invisible();
    }

    /**
     * The tokens verified through this fake, in order.
     *
     * @return list<string>
     */
    public function verifiedTokens(): array
    {
        return $this->verified;
    }
}
