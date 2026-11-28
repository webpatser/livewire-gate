@props(['driver' => null, 'reveal' => null])

@php
    $gateCaptcha = app(\Webpatser\LivewireGate\CaptchaManager::class);
@endphp

@if ($gateCaptcha->showsContent($driver))
    @if ($gateCaptcha->enabled($driver))
        <template data-gate-content></template>
        @if (\Webpatser\LivewireGate\Support\Reveal::pullFocus(\Webpatser\LivewireGate\Support\PageUrl::current()))
            @php
                $gateNonce = \Webpatser\LivewireGate\Livewire\GateCaptcha::nonce();
            @endphp
            <script data-gate-focus @if ($gateNonce) nonce="{{ $gateNonce }}" @endif>{!! \Webpatser\LivewireGate\Livewire\GateCaptcha::focusScript() !!}</script>
        @endif
    @endif
    {{ $slot }}
@else
    @if (isset($errors) && $errors->has('captcha'))
        <p class="gate__notice" role="alert" data-gate-notice>{{ $errors->first('captcha') }}</p>
    @endif
    <livewire:gate-captcha :driver="$driver" :reveal="$reveal" />
@endif
