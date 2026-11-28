<?php

namespace Webpatser\LivewireGate\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Webpatser\LivewireGate\CaptchaManager;
use Webpatser\LivewireGate\Drivers\AltchaDriver;

/**
 * Serves a fresh ALTCHA challenge. Built from the real driver config, so a
 * faked manager in tests still hands out solvable challenges.
 */
class AltchaChallengeController
{
    public function __invoke(CaptchaManager $captcha): JsonResponse
    {
        $driver = new AltchaDriver('altcha', $captcha->configFor('altcha'));

        abort_unless($driver->enabled(), 404);

        return response()
            ->json($driver->createChallenge())
            ->header('Cache-Control', 'no-store, max-age=0');
    }
}
