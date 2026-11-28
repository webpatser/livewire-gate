<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use Webpatser\LivewireGate\CaptchaManager;
use Webpatser\LivewireGate\Drivers\HCaptchaDriver;
use Webpatser\LivewireGate\Drivers\TurnstileDriver;

uses(TestCase::class)
    ->beforeEach(function (): void {
        Http::preventStrayRequests();
    })
    ->in('Feature', 'Unit');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
|
| Shared by several test files, so they live here (parallel workers only
| load their own subset of test files).
|
*/

const FAKE_SITE_KEY = 'test-site-key-not-real';

const FAKE_SECRET_KEY = 'test-secret-key-not-real';

/**
 * The siteverify drivers with their endpoints.
 *
 * @return array<string, array{0: string, 1: string}>
 */
function siteverifyDrivers(): array
{
    return [
        'turnstile' => ['turnstile', TurnstileDriver::ENDPOINT],
        'hcaptcha' => ['hcaptcha', HCaptchaDriver::ENDPOINT],
        'recaptcha v2' => ['recaptcha', 'https://www.google.com/recaptcha/api/siteverify'],
    ];
}

/**
 * Configure a driver with fake keys and make it the default.
 *
 * @param  array<string, mixed>  $overrides
 */
function useDriver(string $driver, array $overrides = []): void
{
    config()->set('livewire-gate.default', $driver);
    config()->set("livewire-gate.drivers.{$driver}", array_merge(
        (array) config("livewire-gate.drivers.{$driver}", []),
        ['site_key' => FAKE_SITE_KEY, 'secret_key' => FAKE_SECRET_KEY],
        $overrides,
    ));

    app(CaptchaManager::class)->forgetDrivers();
}

/**
 * The snapshot of the named Livewire component on a rendered page.
 */
function livewireSnapshotFrom(TestResponse $page, string $name): string
{
    preg_match_all('/wire:snapshot="([^"]+)"/', (string) $page->getContent(), $matches);

    foreach ($matches[1] as $encoded) {
        $snapshot = html_entity_decode($encoded, ENT_QUOTES);

        if ((json_decode($snapshot, true)['memo']['name'] ?? null) === $name) {
            return $snapshot;
        }
    }

    throw new RuntimeException("No {$name} snapshot on the page.");
}

/**
 * Call a method on a component of a rendered page through the real Livewire
 * update endpoint, the way the browser does.
 *
 * @param  array<string, mixed>  $updates
 * @param  list<mixed>  $params
 */
function livewireCall(TestResponse $page, string $name, string $method, array $params = [], array $updates = []): TestResponse
{
    $response = test()->withHeader('X-Livewire', 'true')->postJson(app('livewire')->getUpdateUri(), [
        'components' => [[
            'snapshot' => livewireSnapshotFrom($page, $name),
            'updates' => $updates,
            'calls' => [['method' => $method, 'params' => $params, 'metadata' => []]],
        ]],
    ]);

    test()->flushHeaders();

    return $response;
}

/**
 * Store a pass for the driver, granted at the given moment.
 */
function grantPass(string $driver, ?int $passedAt = null): void
{
    session()->put(CaptchaManager::SESSION_KEY, [
        'driver' => $driver,
        'passed_at' => $passedAt ?? now()->getTimestamp(),
    ]);
}
