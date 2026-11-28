<?php

namespace Webpatser\LivewireGate;

use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class Verification implements Arrayable
{
    public const string CONNECTION_FAILED = 'connection-failed';

    public const string INVALID_RESPONSE = 'invalid-response';

    public const string MISSING_INPUT_RESPONSE = 'missing-input-response';

    public const string INVALID_INPUT_RESPONSE = 'invalid-input-response';

    public const string MISSING_INPUT_SECRET = 'missing-input-secret';

    public const string SCORE_TOO_LOW = 'score-too-low';

    public const string ACTION_MISMATCH = 'action-mismatch';

    public const string FAKE_FAILURE = 'fake-failure';

    /**
     * @param  list<string>  $errorCodes
     */
    public function __construct(
        public bool $passed,
        public ?float $score = null,
        public array $errorCodes = [],
        public ?string $action = null,
        public ?string $hostname = null,
    ) {}

    public static function pass(?float $score = null, ?string $action = null, ?string $hostname = null): self
    {
        return new self(true, $score, [], $action, $hostname);
    }

    /**
     * @param  list<string>  $errorCodes
     */
    public static function fail(array $errorCodes = [], ?float $score = null, ?string $action = null, ?string $hostname = null): self
    {
        return new self(false, $score, array_values($errorCodes), $action, $hostname);
    }

    public function failed(): bool
    {
        return ! $this->passed;
    }

    /**
     * @return array{passed: bool, score: ?float, error_codes: list<string>, action: ?string, hostname: ?string}
     */
    public function toArray(): array
    {
        return [
            'passed' => $this->passed,
            'score' => $this->score,
            'error_codes' => $this->errorCodes,
            'action' => $this->action,
            'hostname' => $this->hostname,
        ];
    }
}
