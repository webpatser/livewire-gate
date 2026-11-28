<?php

namespace Webpatser\LivewireGate\Facades;

use Illuminate\Support\Facades\Facade;
use Webpatser\LivewireGate\CaptchaManager;

/**
 * @method static \Webpatser\LivewireGate\Contracts\Driver driver(?string $driver = null)
 * @method static \Webpatser\LivewireGate\CaptchaManager extend(string $driver, \Closure $callback)
 * @method static \Webpatser\LivewireGate\CaptchaManager fake(bool $passes = true)
 * @method static bool enabled(?string $driver = null)
 * @method static string|null siteKey(?string $driver = null)
 * @method static \Webpatser\LivewireGate\Verification verify(string $token, ?string $ip = null, ?string $driver = null)
 * @method static array<string, list<string>> cspHosts(?string $driver = null)
 * @method static void markPassed(?string $driver = null)
 * @method static bool hasPassed(?string $driver = null)
 * @method static bool showsContent(?string $driver = null)
 * @method static bool consume(?string $driver = null)
 * @method static void ensurePassed(?string $driver = null)
 * @method static int maxUses()
 * @method static void forget()
 * @method static int passTtl()
 * @method static array<string, mixed> configFor(string $driver)
 * @method static string getDefaultDriver()
 *
 * @see CaptchaManager
 */
class Captcha extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return CaptchaManager::class;
    }
}
