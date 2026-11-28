<?php

namespace Webpatser\LivewireGate\Support;

use Illuminate\Contracts\Session\Session;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

/**
 * Carries flashed validation errors and old input across the gate.
 *
 * A failed form POST redirects back with flash data, but the next page
 * renders the gate instead of the form, so that flash data ages out before
 * the form is revealed. The gate captures it at mount (server side, in the
 * session only, never in the component snapshot) and flashes it again right
 * before the reveal redirect, so the revealed form shows the same errors and
 * old input it would have shown without the gate.
 *
 * The carried copy is bound to the page it was captured on, lives no longer
 * than a pass (pass_ttl) and is dropped by Captcha::forget(). The package's
 * own "captcha" error is never carried: after a successful check it would
 * be a stale "complete the check first" message. Password fields are never
 * carried.
 */
final class CarriedFlash
{
    public const string SESSION_KEY = 'livewire-gate.carried';

    public const string GATE_ERROR = 'captcha';

    public function __construct(
        protected Session $session,
        protected int $ttl,
    ) {}

    /**
     * Keep the current flash data for the gate on $url. Does nothing when
     * the request carries no flash data; fresh flash data replaces an
     * earlier carried copy.
     */
    public function capture(string $url): void
    {
        $bag = $this->session->get('errors');
        $input = $this->session->get('_old_input');

        if (! $bag instanceof ViewErrorBag && ! is_array($input)) {
            return;
        }

        $errors = $bag instanceof ViewErrorBag ? $this->errorsWithoutGate($bag) : [];
        $input = is_array($input) ? $this->withoutSecrets($input) : [];

        if ($errors === [] && $input === []) {
            $this->forget();

            return;
        }

        $this->session->put(self::SESSION_KEY, [
            'path' => $this->path($url),
            'captured_at' => now()->getTimestamp(),
            'errors' => $errors,
            'input' => $input,
        ]);
    }

    /**
     * Flash the carried copy again for the reveal of the gate on $url and
     * delete it. A copy from another page or past its lifetime is dropped
     * without flashing.
     */
    public function restore(string $url): void
    {
        $carried = $this->session->get(self::SESSION_KEY);

        $this->forget();

        if (! is_array($carried) || ($carried['path'] ?? null) !== $this->path($url)) {
            return;
        }

        $age = now()->getTimestamp() - (int) ($carried['captured_at'] ?? 0);

        if ($age < 0 || $age > $this->ttl) {
            return;
        }

        $errors = is_array($carried['errors'] ?? null) ? $carried['errors'] : [];
        $input = is_array($carried['input'] ?? null) ? $carried['input'] : [];

        if ($errors !== []) {
            $bag = new ViewErrorBag;

            foreach ($errors as $name => $messages) {
                $bag->put((string) $name, new MessageBag((array) $messages));
            }

            $this->session->flash('errors', $bag);
        }

        if ($input !== []) {
            $this->session->flash('_old_input', $input);
        }
    }

    /**
     * Flash errors and old input the way a failed form POST does, so the
     * gate on the next page carries them (used by RequiresCaptcha when a
     * component returns to the gate). Password fields and the CSRF token are
     * dropped.
     *
     * @param  array<array-key, mixed>  $input
     */
    public function flash(MessageBag $errors, array $input): void
    {
        if ($errors->isNotEmpty()) {
            $this->session->flash('errors', (new ViewErrorBag)->put('default', $errors));
        }

        $input = $this->withoutSecrets($input);

        if ($input !== []) {
            $this->session->flash('_old_input', $input);
        }
    }

    public function forget(): void
    {
        $this->session->forget(self::SESSION_KEY);
    }

    /**
     * @return array<string, array<string, list<string>>>
     */
    protected function errorsWithoutGate(ViewErrorBag $bag): array
    {
        $errors = [];

        foreach ($bag->getBags() as $name => $messages) {
            $messages = $messages->getMessages();

            unset($messages[self::GATE_ERROR]);

            if ($messages !== []) {
                $errors[(string) $name] = $messages;
            }
        }

        return $errors;
    }

    /**
     * Drop password fields (at any depth) and the CSRF token.
     *
     * @param  array<array-key, mixed>  $input
     * @return array<array-key, mixed>
     */
    protected function withoutSecrets(array $input): array
    {
        $kept = [];

        foreach ($input as $key => $value) {
            if ($key === '_token' || str_contains(strtolower((string) $key), 'password')) {
                continue;
            }

            $kept[$key] = is_array($value) ? $this->withoutSecrets($value) : $value;
        }

        return $kept;
    }

    protected function path(string $url): string
    {
        return PageUrl::path($url);
    }
}
