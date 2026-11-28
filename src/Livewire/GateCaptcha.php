<?php

namespace Webpatser\LivewireGate\Livewire;

use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportScriptsAndAssets\SupportScriptsAndAssets;
use Livewire\Livewire;
use Webpatser\LivewireGate\CaptchaManager;
use Webpatser\LivewireGate\Support\Messages;
use Webpatser\LivewireGate\Support\PageUrl;
use Webpatser\LivewireGate\Support\Reveal;

use function Livewire\store;

/**
 * The captcha gate: renders the provider widget, verifies the token the
 * page script hands over, stores the session pass and swaps the page to
 * the same URL (Livewire navigate, or a plain page load with the "reload"
 * reveal mode) so the protected slot renders. Flashed
 * errors and old input are carried across in the session (Support\CarriedFlash).
 */
class GateCaptcha extends Component
{
    /**
     * Turnstile tokens go up to 2048 characters, Altcha payloads are base64
     * encoded JSON, Friendly Captcha responses up to 16 KB; anything beyond
     * this is not a token. Each driver applies its own tighter limit.
     */
    public const int MAX_TOKEN_LENGTH = 20480;

    /**
     * The Livewire asset key of the page script (see shareScriptWithMorph()).
     */
    public const string SCRIPT_ASSET_KEY = 'livewire-gate-script';

    #[Locked]
    public ?string $driver = null;

    /**
     * The page the gate sits on, query string included. Locked, so the
     * client cannot turn the reveal into an open redirect.
     */
    #[Locked]
    public string $url = '';

    /**
     * "navigate" or "reload"; null follows the "reveal" config.
     */
    #[Locked]
    public ?string $reveal = null;

    public ?string $error = null;

    protected static ?string $script = null;

    protected static ?string $focusScript = null;

    public function mount(?string $driver = null, ?string $reveal = null): void
    {
        $this->driver = filled($driver) ? $driver : null;
        $this->reveal = filled($reveal) ? $reveal : null;
        $this->url = $this->currentUrl();

        // Livewire seeds a component's error bag from the errors shared with
        // the views and keeps those whose key matches a property in the
        // snapshot; the gate shows no form errors, so it starts empty.
        $this->setErrorBag([]);

        $this->captcha()->carriedFlash()->capture($this->url);

        $this->shareScriptWithMorph();
    }

    /**
     * Verify the widget token. On a pass the session pass is stored and the
     * page is swapped to the current URL, which then renders the slot.
     */
    public function verify(mixed $token = null): void
    {
        $captcha = $this->captcha();

        if ($captcha->hasPassed($this->driver)) {
            $this->reveal();

            return;
        }

        $this->error = null;

        $validator = Validator::make(
            ['token' => $token],
            ['token' => ['required', 'string', 'max:'.self::MAX_TOKEN_LENGTH]],
        );

        if ($validator->fails()) {
            $this->error = Messages::failed();

            return;
        }

        $key = $this->rateLimitKey();
        $limit = (int) config('livewire-gate.rate_limit', 10);

        if ($limit > 0) {
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                $this->error = Messages::throttled(RateLimiter::availableIn($key));

                return;
            }

            RateLimiter::hit($key, 60);
        }

        if ($captcha->verify((string) $token, request()->ip(), $this->driver)->failed()) {
            $this->error = Messages::failed();

            return;
        }

        $captcha->markPassed($this->driver);

        $this->reveal();
    }

    /**
     * Clear the error state; the page script resets the widget.
     */
    public function retry(): void
    {
        $this->error = null;
    }

    public function render(): View
    {
        $driver = $this->captcha()->driver($this->driver);

        return view('gate::livewire.captcha', [
            'widget' => $driver->widget(),
            'invisible' => $driver->invisible(),
            'revealMode' => Reveal::mode($this->reveal),
            'nonce' => static::nonce(),
            'script' => static::script(),
            'messages' => [
                'checking' => __('gate::gate.checking'),
                'verifying' => __('gate::gate.verifying'),
                'passed' => __('gate::gate.passed'),
                'expired' => __('gate::gate.expired'),
                'error' => __('gate::gate.error'),
                'failed' => Messages::failed(),
            ],
        ]);
    }

    /**
     * The nonce for the page script: the configured string (or callable),
     * otherwise the Vite nonce when the app uses one.
     */
    public static function nonce(): ?string
    {
        $nonce = config('livewire-gate.nonce');

        if (is_callable($nonce)) {
            $nonce = $nonce();
        }

        if (blank($nonce) && class_exists(Vite::class)) {
            $nonce = app(Vite::class)->cspNonce();
        }

        return filled($nonce) ? (string) $nonce : null;
    }

    public static function script(): string
    {
        return static::$script ??= (string) file_get_contents(__DIR__.'/../../resources/js/livewire-gate.js');
    }

    /**
     * The small script a page revealed by a reload runs once to focus the
     * first form field.
     */
    public static function focusScript(): string
    {
        return static::$focusScript ??= (string) file_get_contents(__DIR__.'/../../resources/js/livewire-gate-focus.js');
    }

    /**
     * Swap to the gated page. Errors and old input the gate held back are
     * flashed again first, so the revealed form shows them. "navigate"
     * swaps with Livewire navigate; "reload" is a plain page load that
     * focuses the first form field once.
     */
    protected function reveal(): void
    {
        $url = $this->url !== '' ? $this->url : $this->currentUrl();
        $mode = Reveal::mode($this->reveal);

        $this->captcha()->carriedFlash()->restore($url);

        Reveal::remember($mode);

        if ($mode === Reveal::RELOAD) {
            Reveal::flashFocus($url);

            $this->redirect($url);

            return;
        }

        $this->redirect($url, navigate: true);
    }

    /**
     * A gate mounted inside a Livewire update (a parent re-render that
     * shows it for the first time) reaches the page through a morph, and a
     * morph never runs the inline script in the gate markup. So the page
     * script travels as a Livewire asset as well: Livewire runs it once per
     * page (in Livewire 4 with the page nonce), its MutationObserver then
     * boots this gate and every later one and tears them down when they
     * leave, and a page that already runs it only rescans. On a page load
     * the inline script is enough.
     */
    protected function shareScriptWithMorph(): void
    {
        if (! Livewire::isLivewireRequest()
            || ! function_exists('Livewire\store')
            || ! property_exists(SupportScriptsAndAssets::class, 'alreadyRunAssetKeys')
            || in_array(self::SCRIPT_ASSET_KEY, SupportScriptsAndAssets::$alreadyRunAssetKeys, true)) {
            return;
        }

        SupportScriptsAndAssets::$alreadyRunAssetKeys[] = self::SCRIPT_ASSET_KEY;

        $nonce = static::nonce();
        $tag = '<script data-gate-asset'.($nonce !== null ? ' nonce="'.e($nonce).'"' : '').'>'.static::script().'</script>';

        store($this)->push('assets', $tag, self::SCRIPT_ASSET_KEY);
    }

    protected function captcha(): CaptchaManager
    {
        return app(CaptchaManager::class);
    }

    protected function rateLimitKey(): string
    {
        return 'livewire-gate:verify:'.sha1((string) request()->ip());
    }

    /**
     * The full URL of the page, also when the gate mounts inside a Livewire
     * update request (then the same-host referer, or Livewire's original
     * URL).
     */
    protected function currentUrl(): string
    {
        return PageUrl::current();
    }
}
