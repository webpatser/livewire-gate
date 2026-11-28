<?php

namespace Webpatser\LivewireGate\Contracts;

use Webpatser\LivewireGate\Verification;

interface Driver
{
    /**
     * The driver name, as registered with the manager.
     */
    public function name(): string;

    /**
     * Whether the driver is configured (has its secret). A disabled driver
     * protects nothing: gate, middleware and rule let everything through.
     */
    public function enabled(): bool;

    /**
     * The public key the widget is rendered with.
     */
    public function siteKey(): ?string;

    /**
     * Verify a widget token server side. Never throws for provider or
     * network trouble: those come back as a failed Verification.
     */
    public function verify(string $token, ?string $ip = null): Verification;

    /**
     * The provider script the page loads, or null when the package serves
     * everything itself.
     */
    public function scriptUrl(): ?string;

    /**
     * Hosts the page needs in its Content-Security-Policy, keyed by
     * directive. Always contains "script-src", "frame-src" and
     * "connect-src" (possibly empty lists); other directives only when the
     * provider needs them.
     *
     * @return array<string, list<string>>
     */
    public function cspHosts(): array;

    /**
     * Plain, JSON serialisable data handed to the page script.
     *
     * @return array<string, mixed>
     */
    public function widget(): array;

    /**
     * Whether the check runs without a visible widget (reCAPTCHA v3).
     */
    public function invisible(): bool;
}
