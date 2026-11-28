@props(['driver' => null])

@php
    $gateCaptcha = app(\Webpatser\LivewireGate\CaptchaManager::class);
@endphp

@if ($gateCaptcha->hasPassed($driver))
    @if ($gateCaptcha->enabled($driver))
        <template data-gate-content></template>
    @endif
    {{ $slot }}
@else
    @if (isset($errors) && $errors->has('captcha'))
        <p class="gate__notice" role="alert" data-gate-notice>{{ $errors->first('captcha') }}</p>
    @endif
    <livewire:gate-captcha :driver="$driver" />
@endif
