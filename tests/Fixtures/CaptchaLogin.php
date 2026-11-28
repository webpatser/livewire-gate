<?php

namespace Tests\Fixtures;

use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Webpatser\LivewireGate\Livewire\RequiresCaptcha;

/**
 * A login component protected by the gate, shaped like real consumers: a
 * wire:submit action that never POSTs to a route, a second step that is not
 * protected, and errors added either by throwing or with addError().
 */
class CaptchaLogin extends Component
{
    use RequiresCaptcha;

    public const string FAILED = 'These credentials do not match our records.';

    public const string PASSWORD = 'correct-password';

    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public string $remember_token = '';

    public int $step = 1;

    #[Locked]
    public string $secretStep = 'locked-value';

    public function mount(): void
    {
        $this->email = (string) old('email', $this->email);
        $this->remember = (bool) old('remember', $this->remember);
    }

    public function submit(): void
    {
        $this->validate(['email' => 'required|email', 'password' => 'required']);

        $this->requireCaptcha();

        if ($this->password !== self::PASSWORD) {
            throw ValidationException::withMessages(['email' => self::FAILED]);
        }

        $this->redirect('/home');
    }

    public function submitWithAddError(): void
    {
        $this->requireCaptcha();

        $this->password = '';
        $this->addError('email', self::FAILED);

        $this->returnToGate();
    }

    public function submitWithHcaptcha(): void
    {
        $this->requireCaptcha('hcaptcha');

        $this->step = 2;
    }

    public function submitToSecondStep(): void
    {
        $this->requireCaptcha();

        $this->step = 2;
    }

    public function nextStep(): void
    {
        $this->step++;
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                @if ($step === 1)
                    <x-gate::captcha>
                        <form wire:submit="submit" data-test="login-form">
                            <input wire:model="email" name="email" value="{{ $email }}">
                            <input wire:model="password" type="password" name="password" value="">
                            @error('email')<p data-test="email-error">{{ $message }}</p>@enderror
                        </form>
                    </x-gate::captcha>
                @else
                    <p data-test="second-step">Step {{ $step }}</p>
                @endif
            </div>
            BLADE;
    }
}
