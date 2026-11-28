<?php

namespace Webpatser\LivewireGate\Livewire;

use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFormObjects\Form;
use ReflectionProperty;
use Throwable;
use Webpatser\LivewireGate\CaptchaManager;
use Webpatser\LivewireGate\Support\PageUrl;
use Webpatser\LivewireGate\Support\Reveal;

/**
 * Captcha enforcement for Livewire component actions, the counterpart of the
 * "captcha" middleware for forms that never POST to a route.
 *
 * Call requireCaptcha() in the protected action, after the cheap validation
 * and before the real work. It checks the pass and spends one of its uses
 * ("max_uses") exactly like the middleware does. When the action then fails
 * while the pass has uses left, the errors simply show on the form. When no
 * use is left, the component returns to the gate: it flashes its
 * errors and its public input (password, token and locked properties
 * excluded) and reloads its page, where the gate carries them across the
 * check (CarriedFlash). A ValidationException thrown after requireCaptcha()
 * does that by itself; after addError() call returnToGate().
 *
 * Errors come back by themselves (Livewire seeds a mounting component's
 * error bag from the flashed errors). Input comes back through old(): fill
 * the fields in mount(), for example $this->email = old('email', '').
 *
 * @mixin Component
 */
trait RequiresCaptcha
{
    /**
     * The page the component sits on, query string included. Locked, so
     * the return to the gate cannot become an open redirect.
     */
    #[Locked]
    public string $captchaUrl = '';

    /**
     * Set by requireCaptcha() for the current request only (protected
     * properties are not part of the snapshot).
     */
    protected bool $captchaRequired = false;

    protected ?string $captchaDriver = null;

    protected ?string $captchaReveal = null;

    public function mountRequiresCaptcha(): void
    {
        $this->captchaUrl = PageUrl::current();
    }

    /**
     * Require a valid pass for the given (or default) driver and spend one
     * of its uses. Without one: a validation error on "captcha" and the
     * component returns to the gate.
     *
     * @throws ValidationException
     */
    protected function requireCaptcha(?string $driver = null): void
    {
        $this->captchaRequired = true;
        $this->captchaDriver = $driver;
        $this->captchaReveal = Reveal::remembered();

        app(CaptchaManager::class)->ensurePassed($driver);
    }

    /**
     * Bring the gate back when no valid pass is left: flash the error bag
     * and the input, then reload the page ("navigate" or "reload", as the
     * gate that granted the pass did, or $reveal). Does nothing while the
     * visitor still holds a valid pass with uses left ("max_uses" above 1 or
     * 0, a disabled driver): the errors then simply show on the form.
     */
    protected function returnToGate(?string $reveal = null): void
    {
        $captcha = app(CaptchaManager::class);

        if ($captcha->hasPassed($this->captchaDriver)) {
            return;
        }

        $captcha->carriedFlash()->flash($this->getErrorBag(), $this->captchaOldInput());

        $url = $this->captchaUrl !== '' ? $this->captchaUrl : PageUrl::current();

        $this->redirect($url, navigate: Reveal::navigates($reveal ?? $this->captchaReveal));
    }

    /**
     * Livewire trait hook: a ValidationException thrown after
     * requireCaptcha() (its own "captcha" error included) returns to the
     * gate. Livewire's validation feature has already put the errors in the
     * error bag; they are set again in case it runs later.
     */
    public function exceptionRequiresCaptcha(mixed $e, mixed $stopPropagation): void
    {
        if (! $this->captchaRequired || ! $e instanceof ValidationException) {
            return;
        }

        $this->setErrorBag($e->validator->errors());

        $this->returnToGate();
    }

    /**
     * The input flashed for old(): the public properties, without locked
     * properties, password and token fields (at any depth) and values that
     * are not plain data. Override to choose the fields yourself.
     *
     * @return array<string, mixed>
     */
    protected function captchaOldInput(): array
    {
        $values = [];

        foreach ($this->all() as $name => $value) {
            if ($this->isLockedCaptchaInput((string) $name)) {
                continue;
            }

            $values[$name] = $value instanceof Form ? $value->all() : $value;
        }

        return $this->withoutCaptchaSecrets($values);
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private function withoutCaptchaSecrets(array $values): array
    {
        $plain = [];

        foreach ($values as $key => $value) {
            if ($this->isCaptchaSecret((string) $key) || ! ($value === null || is_scalar($value) || is_array($value))) {
                continue;
            }

            $plain[$key] = is_array($value) ? $this->withoutCaptchaSecrets($value) : $value;
        }

        return $plain;
    }

    private function isCaptchaSecret(string $name): bool
    {
        $name = strtolower($name);

        return str_contains($name, 'password') || str_contains($name, 'token');
    }

    private function isLockedCaptchaInput(string $name): bool
    {
        try {
            return (new ReflectionProperty($this, $name))->getAttributes(Locked::class) !== [];
        } catch (Throwable) {
            return true;
        }
    }
}
