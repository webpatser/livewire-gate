<div
    @class(['gate', 'gate--invisible' => $invisible])
    role="group"
    aria-label="{{ __('gate::gate.label') }}"
    data-gate
    data-gate-driver="{{ $widget['driver'] ?? '' }}"
    data-gate-reveal="{{ $revealMode }}"
    data-gate-widget="{{ json_encode($widget, JSON_UNESCAPED_SLASHES) }}"
    data-gate-messages="{{ json_encode($messages, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}"
>
    @unless ($invisible)
        <p class="gate__prompt">{{ __('gate::gate.prompt') }}</p>
    @endunless

    <div class="gate__widget" wire:ignore data-gate-container></div>

    <p class="gate__status" role="status" aria-live="polite" data-gate-status>{{ $invisible && ! $error ? __('gate::gate.checking') : '' }}</p>

    <div class="gate__error" role="alert" data-gate-error @if (! $error) hidden @endif>
        <p class="gate__error-message" data-gate-error-message>{{ $error }}</p>
        <button type="button" class="gate__retry" data-gate-retry>{{ __('gate::gate.retry') }}</button>
    </div>

    <noscript>
        <p class="gate__noscript">{{ __('gate::gate.noscript') }}</p>
    </noscript>

    <script data-gate-script @if ($nonce) nonce="{{ $nonce }}" @endif>{!! $script !!}</script>
</div>
