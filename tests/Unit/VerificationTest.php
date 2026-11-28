<?php

use Webpatser\LivewireGate\Verification;

it('builds a passed verification', function () {
    $verification = Verification::pass(0.8, 'login', 'example.test');

    expect($verification->passed)->toBeTrue()
        ->and($verification->failed())->toBeFalse()
        ->and($verification->toArray())->toBe([
            'passed' => true,
            'score' => 0.8,
            'error_codes' => [],
            'action' => 'login',
            'hostname' => 'example.test',
        ]);
});

it('builds a failed verification', function () {
    $verification = Verification::fail(['invalid-input-response']);

    expect($verification->passed)->toBeFalse()
        ->and($verification->failed())->toBeTrue()
        ->and($verification->errorCodes)->toBe(['invalid-input-response'])
        ->and($verification->score)->toBeNull();
});
