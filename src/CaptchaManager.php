<?php

namespace Webpatser\LivewireGate;

use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Manager;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\Livewire;
use Livewire\Mechanisms\ExtendBlade\ExtendBlade;
use Webpatser\LivewireGate\Contracts\Driver;
use Webpatser\LivewireGate\Drivers\AltchaDriver;
use Webpatser\LivewireGate\Drivers\FakeDriver;
use Webpatser\LivewireGate\Drivers\FriendlyCaptchaDriver;
use Webpatser\LivewireGate\Drivers\HCaptchaDriver;
use Webpatser\LivewireGate\Drivers\ReCaptchaDriver;
use Webpatser\LivewireGate\Drivers\TurnstileDriver;
use Webpatser\LivewireGate\Support\CarriedFlash;
use Webpatser\LivewireGate\Support\Messages;

/**
 * Resolves captcha drivers and keeps the session pass.
 *
 * Built-in drivers are created by create{Studly}Driver() methods, so a new
 * built-in driver only needs its own method here. Custom drivers come in
 * through extend(); their closure receives the container, the merged driver
 * config and the driver name.
 */
class CaptchaManager extends Manager
{
    public const string SESSION_KEY = 'livewire-gate.pass';

    /**
     * The Livewire components (id and driver) that rendered the protected
     * content of a gate in this session.
     */
    public const string CONTENT_SESSION_KEY = 'livewire-gate.content';

    /**
     * How many of those components the session remembers; the oldest go
     * first.
     */
    public const int CONTENT_COMPONENTS = 25;

    /**
     * Null when not faked, otherwise whether faked verifications pass.
     */
    protected ?bool $fake = null;

    /**
     * @var array<string, FakeDriver>
     */
    protected array $fakes = [];

    protected bool $warnedUnprotected = false;

    public function getDefaultDriver(): string
    {
        return (string) ($this->config->get('livewire-gate.default') ?: 'turnstile');
    }

    /**
     * @param  string|null  $driver
     *
     * @throws InvalidArgumentException
     */
    public function driver($driver = null): Driver
    {
        $name = $this->name($driver);
        $instance = parent::driver($name);

        if (! $instance instanceof Driver) {
            throw new InvalidArgumentException(sprintf('Captcha driver [%s] must implement [%s].', $name, Driver::class));
        }

        if ($this->fake === null) {
            return $instance;
        }

        return $this->fakes[$name] ??= new FakeDriver($instance, $this->fake);
    }

    /**
     * Fake every driver: always enabled, no provider requests, and verify
     * passes (or fails with $passes = false).
     */
    public function fake(bool $passes = true): static
    {
        $this->fake = $passes;
        $this->fakes = [];

        return $this;
    }

    public function enabled(?string $driver = null): bool
    {
        return $this->driver($driver)->enabled();
    }

    public function siteKey(?string $driver = null): ?string
    {
        return $this->driver($driver)->siteKey();
    }

    /**
     * Verify a widget token. The IP defaults to the current request IP.
     */
    public function verify(string $token, ?string $ip = null, ?string $driver = null): Verification
    {
        return $this->driver($driver)->verify($token, $ip ?? $this->requestIp());
    }

    /**
     * @return array<string, list<string>>
     */
    public function cspHosts(?string $driver = null): array
    {
        return $this->driver($driver)->cspHosts();
    }

    /**
     * Store a pass in the session, bound to the given (or default) driver,
     * with no uses spent yet.
     */
    public function markPassed(?string $driver = null): void
    {
        $this->session()->put(self::SESSION_KEY, [
            'driver' => $this->name($driver),
            'passed_at' => now()->getTimestamp(),
            'uses' => 0,
        ]);
    }

    /**
     * Whether the visitor holds a valid pass for the given (or default)
     * driver with at least one use left. Always true when that driver is
     * disabled.
     */
    public function hasPassed(?string $driver = null): bool
    {
        $name = $this->name($driver);

        if (! $this->enabled($name)) {
            $this->warnUnprotected($name);

            return true;
        }

        $pass = $this->session()->get(self::SESSION_KEY);

        if (! is_array($pass) || ($pass['driver'] ?? null) !== $name) {
            return false;
        }

        $age = now()->getTimestamp() - (int) ($pass['passed_at'] ?? 0);
        $maxUses = $this->maxUses();

        if ($age < 0 || $age > $this->passTtl() || ($maxUses > 0 && $this->usesSpent($pass) >= $maxUses)) {
            $this->forget();

            return false;
        }

        return true;
    }

    /**
     * Whether a gate shows its protected content instead of the check: with
     * a valid pass (or a disabled driver), and on a later Livewire update of
     * the same component instance that already showed it. The pass running
     * out while the visitor fills in the form must not swap the form for a
     * check; the protected submit (middleware or requireCaptcha()) still
     * demands a valid pass and returns to the gate without one.
     *
     * The record is kept in the session, keyed by the Livewire component id
     * (part of the checksummed snapshot), and only consulted in a Livewire
     * update request: a page load, a new component and another session
     * always get the check first.
     */
    public function showsContent(?string $driver = null): bool
    {
        $name = $this->name($driver);
        $component = $this->renderingComponentId();

        if ($this->hasPassed($name)) {
            if ($component !== null && $this->enabled($name)) {
                $this->rememberContent($component, $name);
            }

            return true;
        }

        return $component !== null
            && $this->isLivewireUpdate()
            && in_array($this->contentKey($component, $name), $this->contentShown(), true);
    }

    /**
     * Spend one use of the pass: true when a use was available. The pass is
     * removed once its last use is spent.
     */
    public function consume(?string $driver = null): bool
    {
        $name = $this->name($driver);

        if (! $this->hasPassed($name)) {
            return false;
        }

        if (! $this->enabled($name)) {
            return true;
        }

        $maxUses = $this->maxUses();

        if ($maxUses === 0) {
            return true;
        }

        $pass = (array) $this->session()->get(self::SESSION_KEY);
        $uses = $this->usesSpent($pass) + 1;

        if ($uses >= $maxUses) {
            $this->forget();
        } else {
            $this->session()->put(self::SESSION_KEY, array_merge($pass, ['uses' => $uses]));
        }

        return true;
    }

    /**
     * The number of protected submits one pass allows within "pass_ttl", 0
     * for unlimited. The one place that resolves "max_uses" and the
     * deprecated "single_use": an explicit "single_use" false means
     * unlimited, otherwise "max_uses" (default 5) applies. A negative value
     * counts as 1, so a broken config fails closed.
     */
    public function maxUses(): int
    {
        if (! $this->config->get('livewire-gate.single_use', true)) {
            return 0;
        }

        $maxUses = (int) $this->config->get('livewire-gate.max_uses', 5);

        return $maxUses < 0 ? 1 : $maxUses;
    }

    /**
     * Require a valid pass and spend one use of it, or throw a validation
     * error on "captcha". The one check behind the middleware and the
     * RequiresCaptcha component trait.
     *
     * @throws ValidationException
     */
    public function ensurePassed(?string $driver = null): void
    {
        if (! $this->consume($driver)) {
            throw ValidationException::withMessages([
                CarriedFlash::GATE_ERROR => Messages::required(),
            ]);
        }
    }

    /**
     * Drop the pass and the flash data carried across the gate.
     */
    public function forget(): void
    {
        $this->session()->forget(self::SESSION_KEY);
        $this->carriedFlash()->forget();
    }

    /**
     * The flashed errors and old input carried across the gate, with the
     * same lifetime limit as a pass.
     */
    public function carriedFlash(): CarriedFlash
    {
        return new CarriedFlash($this->session(), $this->passTtl());
    }

    public function passTtl(): int
    {
        return max(1, (int) $this->config->get('livewire-gate.pass_ttl', 600));
    }

    /**
     * The driver config merged over the shared defaults.
     *
     * @return array<string, mixed>
     */
    public function configFor(string $driver): array
    {
        $shared = [
            'timeout' => $this->config->get('livewire-gate.timeout', 5),
            'send_ip' => $this->config->get('livewire-gate.send_ip', true),
            'theme' => $this->config->get('livewire-gate.theme'),
            'size' => $this->config->get('livewire-gate.size'),
            'language' => $this->config->get('livewire-gate.language'),
        ];

        $own = (array) $this->config->get("livewire-gate.drivers.{$driver}", []);

        return array_merge($shared, array_filter($own, fn (mixed $value): bool => $value !== null));
    }

    protected function createTurnstileDriver(): TurnstileDriver
    {
        return new TurnstileDriver('turnstile', $this->configFor('turnstile'));
    }

    protected function createHcaptchaDriver(): HCaptchaDriver
    {
        return new HCaptchaDriver('hcaptcha', $this->configFor('hcaptcha'));
    }

    protected function createRecaptchaDriver(): ReCaptchaDriver
    {
        return new ReCaptchaDriver('recaptcha', $this->configFor('recaptcha'));
    }

    protected function createFriendlycaptchaDriver(): FriendlyCaptchaDriver
    {
        return new FriendlyCaptchaDriver('friendlycaptcha', $this->configFor('friendlycaptcha'));
    }

    protected function createAltchaDriver(): AltchaDriver
    {
        return new AltchaDriver('altcha', $this->configFor('altcha'));
    }

    /**
     * @param  string  $driver
     */
    protected function callCustomCreator($driver): mixed
    {
        return $this->customCreators[$driver]($this->container, $this->configFor($driver), $driver);
    }

    /**
     * The uses spent on a pass. A pass without a counter (written by 1.0.0)
     * counts from zero.
     *
     * @param  array<array-key, mixed>  $pass
     */
    protected function usesSpent(array $pass): int
    {
        return max(0, (int) ($pass['uses'] ?? 0));
    }

    protected function rememberContent(string $component, string $driver): void
    {
        $key = $this->contentKey($component, $driver);
        $shown = $this->contentShown();

        if (in_array($key, $shown, true)) {
            return;
        }

        $shown[] = $key;

        $this->session()->put(self::CONTENT_SESSION_KEY, array_slice($shown, -self::CONTENT_COMPONENTS));
    }

    /**
     * @return list<string>
     */
    protected function contentShown(): array
    {
        $shown = $this->session()->get(self::CONTENT_SESSION_KEY);

        return is_array($shown) ? array_values(array_filter($shown, 'is_string')) : [];
    }

    protected function contentKey(string $component, string $driver): string
    {
        return $component.'|'.$driver;
    }

    /**
     * The id of the Livewire component whose view is rendering right now,
     * null outside a component (a plain Blade page).
     */
    protected function renderingComponentId(): ?string
    {
        // The component whose view is rendering (Livewire 3 and 4), not the
        // component stack, which Livewire 3 does not unwind on an exception.
        if (! method_exists(ExtendBlade::class, 'currentRendering')) {
            return null;
        }

        $component = ExtendBlade::currentRendering();

        return $component instanceof Component ? $component->getId() : null;
    }

    protected function isLivewireUpdate(): bool
    {
        return $this->container->bound('livewire') && Livewire::isLivewireRequest();
    }

    protected function name(?string $driver): string
    {
        return $driver !== null && $driver !== '' ? $driver : $this->getDefaultDriver();
    }

    protected function session(): Session
    {
        return $this->container->make('session.store');
    }

    protected function requestIp(): ?string
    {
        return $this->container->bound('request') ? $this->container->make('request')->ip() : null;
    }

    protected function warnUnprotected(string $driver): void
    {
        if ($this->warnedUnprotected || ! $this->container->environment('production')) {
            return;
        }

        $this->warnedUnprotected = true;

        Log::warning("Captcha driver [{$driver}] has no secret key: the captcha gate is disabled and protects nothing.");
    }
}
