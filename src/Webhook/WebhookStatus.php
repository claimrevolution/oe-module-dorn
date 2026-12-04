<?php

/**
 * The Notifications card's status, from GET api/Customer/v1/Webhook and whether this OpenEMR still holds the secret.
 *
 * Pure, so it is unit-tested. Labels are English for xlt().
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Webhook;

final class WebhookStatus
{
    /** Nothing registered, or turned off here. */
    public const OFF = 'off';
    /** Registered with a secret here, but no test ping has succeeded yet (or the last test failed). */
    public const NOT_CONNECTED = 'not-connected';
    public const CONNECTED = 'connected';
    /** The Labs API ran out of retries and stopped pushing until a test succeeds. */
    public const FAILING = 'failing';
    /** On at the Labs API, but this OpenEMR has lost the secret (e.g. a restored database), so every push is refused. */
    public const NO_LOCAL_SECRET = 'no-local-secret';
    /** The Labs API couldn't be asked, or is older than the webhook endpoints. */
    public const UNKNOWN = 'unknown';

    public const UNREACHABLE_HELP = 'If this OpenEMR cannot be reached from the internet (for example it is behind a firewall or only on your office network), leave notifications off. Results still arrive: use Retrieve Results on the Results tab, and with automatic import on, OpenEMR\'s background services import them every few minutes.';

    public function __construct(
        public readonly string $state,
        public readonly string $url = '',
        public readonly string $lastError = '',
        public readonly string $verifiedUtc = '',
        public readonly string $failingSinceUtc = '',
        public readonly string $lastPushUtc = '',
    ) {
    }

    /** @param mixed $response ConnectorApi::getWebhook(): the decoded CustomerWebhookViewModel, or "" when the call failed */
    public static function fromResponse(mixed $response, bool $hasLocalSecret): self
    {
        if (!is_object($response) || !property_exists($response, 'registered')) {
            return new self(self::UNKNOWN);
        }
        if (empty($response->registered)) {
            return new self(self::OFF);
        }
        $url = self::text($response->url ?? null);
        $lastError = self::text($response->lastError ?? null);
        $verified = self::text($response->verifiedUtc ?? null);
        $failing = self::text($response->failingSinceUtc ?? null);
        $lastPush = self::text($response->lastPushUtc ?? null);
        if (empty($response->enabled)) {
            return new self($hasLocalSecret ? self::NOT_CONNECTED : self::OFF, $url, $lastError, $verified, $failing, $lastPush);
        }
        if (!$hasLocalSecret) {
            return new self(self::NO_LOCAL_SECRET, $url, $lastError, $verified, $failing, $lastPush);
        }
        return new self($failing !== '' ? self::FAILING : self::CONNECTED, $url, $lastError, $verified, $failing, $lastPush);
    }

    /** Pushes are being sent (or retried). */
    public function isOn(): bool
    {
        return $this->state === self::CONNECTED || $this->state === self::FAILING;
    }

    public function label(): string
    {
        return match ($this->state) {
            self::OFF => 'Off',
            self::NOT_CONNECTED => 'Not connected: the last test did not reach this OpenEMR',
            self::CONNECTED => 'Connected',
            self::FAILING => 'Failing: the Labs API stopped sending after repeated errors. Send a test once the problem is fixed.',
            self::NO_LOCAL_SECRET => 'Registered, but this OpenEMR no longer has its secret. Turn notifications on again.',
            default => 'Unknown: the Labs API could not be asked',
        };
    }

    public function cssClass(): string
    {
        return match ($this->state) {
            self::CONNECTED => 'text-success',
            self::FAILING, self::NO_LOCAL_SECRET, self::NOT_CONNECTED => 'text-danger',
            default => 'text-muted',
        };
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
