<?php

namespace Tests\Fixtures;

use Livewire\Component;
use Webpatser\LivewireGate\Livewire\RequiresCaptcha;

/**
 * A multi-step sign-up shaped like the reported wizard: the step-1 form
 * sits inside the gate and has a live country select that re-renders the
 * component while the visitor is typing; step 2 is not protected and can
 * go back to step 1.
 */
class CaptchaSignup extends Component
{
    use RequiresCaptcha;

    public string $name = '';

    public string $country = '';

    public int $step = 1;

    public function mount(int $step = 1): void
    {
        $this->step = $step;
        $this->name = (string) old('name', $this->name);
        $this->country = (string) old('country', $this->country);
    }

    public function submit(): void
    {
        $this->validate(['name' => 'required']);

        $this->requireCaptcha();

        $this->step = 2;
    }

    public function startOver(): void
    {
        $this->step = 1;
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                @if ($step === 1)
                    <x-gate::captcha>
                        <form wire:submit="submit" data-test="signup-form">
                            <input wire:model="name" name="name" value="{{ $name }}">
                            <select wire:model.live="country" name="country" data-country="{{ $country }}">
                                <option value="NL">Netherlands</option>
                                <option value="BE">Belgium</option>
                            </select>
                        </form>
                    </x-gate::captcha>
                @else
                    <p data-test="review">Review</p>
                    <button type="button" wire:click="startOver">Start over</button>
                @endif
            </div>
            BLADE;
    }
}
