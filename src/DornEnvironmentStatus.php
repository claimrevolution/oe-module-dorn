<?php

/**
 * What the DORN API said about this OpenEMR's DORN environment (GET api/Customer/v1/DornEnvironment),
 * in a form that can be cached between page loads.
 *
 * Anything but a clean 200 leaves the environment unknown: an older API without the endpoint (404),
 * a key not linked to a DORN customer (403), a refused token (401) or no answer at all. An unknown
 * environment shows no banner and blocks nothing; the Connectivity and Setup tabs explain why.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn;

final class DornEnvironmentStatus
{
    public const STATE_KNOWN = 'known';
    /** No ZITADEL key is configured, so the API wasn't asked. */
    public const STATE_NO_KEY = 'no-key';
    /** 404: the DORN API is older than the DornEnvironment endpoint. */
    public const STATE_NOT_SUPPORTED = 'not-supported';
    /** 403: signed in, but the service user isn't linked to a DORN customer. */
    public const STATE_NOT_LINKED = 'not-linked';
    /** 401: the API refused the token. */
    public const STATE_REFUSED = 'refused';
    /** No HTTP answer (connection failed or timed out). */
    public const STATE_UNREACHABLE = 'unreachable';
    /** Any other status, or a 200 without a usable environment. */
    public const STATE_ERROR = 'error';

    /** Seconds a known environment is reused before the API is asked again. */
    public const KNOWN_TTL_SECONDS = 300;
    /** Seconds a failed lookup is reused, so an unreachable API doesn't slow every page. */
    public const FAILURE_TTL_SECONDS = 120;

    public function __construct(
        public readonly string $state,
        public readonly ?string $environment = null,
        public readonly string $configurationName = '',
        public readonly int $httpStatus = 0,
        public readonly int $checkedAt = 0,
    ) {
    }

    public static function noKey(): self
    {
        return new self(self::STATE_NO_KEY);
    }

    /** Builds the status from the HTTP status (0 when there was no answer) and the response body. */
    public static function fromResponse(int $httpStatus, string $body, int $now): self
    {
        if ($httpStatus === 200) {
            $data = json_decode($body, true);
            $environment = is_array($data) ? DornEnvironment::parse($data['environment'] ?? null) : null;
            if ($environment !== null && ($data['isSuccess'] ?? true) !== false) {
                $name = $data['configurationName'] ?? '';
                return new self(self::STATE_KNOWN, $environment, is_string($name) ? trim($name) : '', 200, $now);
            }
            return new self(self::STATE_ERROR, null, '', 200, $now);
        }
        $state = match ($httpStatus) {
            0 => self::STATE_UNREACHABLE,
            401 => self::STATE_REFUSED,
            403 => self::STATE_NOT_LINKED,
            404 => self::STATE_NOT_SUPPORTED,
            default => self::STATE_ERROR,
        };
        return new self($state, null, '', $httpStatus, $now);
    }

    public function isKnown(): bool
    {
        return $this->state === self::STATE_KNOWN && $this->environment !== null;
    }

    public function isTest(): bool
    {
        return $this->isKnown() && $this->environment === DornEnvironment::TEST;
    }

    /** Whether a cached status is still good at $now. */
    public function isFresh(int $now): bool
    {
        $ttl = $this->isKnown() ? self::KNOWN_TTL_SECONDS : self::FAILURE_TTL_SECONDS;
        return $this->checkedAt > 0 && $now >= $this->checkedAt && $now - $this->checkedAt < $ttl;
    }

    /** "Test (UAT)", "Production" or "Unknown", with the configuration name when the API gave one. */
    public function label(): string
    {
        $label = DornEnvironment::label($this->environment);
        return $this->isKnown() && $this->configurationName !== '' ? $label . ' - ' . $this->configurationName : $label;
    }

    /** Why the environment is unknown, untranslated; '' when it is known. */
    public function unknownReason(): string
    {
        return match ($this->state) {
            self::STATE_KNOWN => '',
            self::STATE_NO_KEY => 'No key is configured, so the DORN environment is not known yet.',
            self::STATE_NOT_SUPPORTED => 'This DORN API does not report the DORN environment yet (it is an older version). The module works as before, without the environment checks.',
            self::STATE_NOT_LINKED => 'The DORN environment is not known: this service user is not linked to a DORN account yet.',
            self::STATE_REFUSED => 'The DORN environment is not known: the DORN API refused the sign-in.',
            self::STATE_UNREACHABLE => 'The DORN environment is not known: the DORN API could not be reached.',
            default => 'The DORN environment is not known: the DORN API did not return it.',
        };
    }

    /** @return array{state: string, environment: ?string, configurationName: string, httpStatus: int, checkedAt: int} */
    public function toArray(): array
    {
        return [
            'state' => $this->state,
            'environment' => $this->environment,
            'configurationName' => $this->configurationName,
            'httpStatus' => $this->httpStatus,
            'checkedAt' => $this->checkedAt,
        ];
    }

    /** The status saved by toArray(), or null when the saved value isn't one. */
    public static function fromArray(mixed $data): ?self
    {
        if (!is_array($data) || !is_string($data['state'] ?? null)) {
            return null;
        }
        $environment = DornEnvironment::parse($data['environment'] ?? null);
        if ($data['state'] === self::STATE_KNOWN && $environment === null) {
            return null;
        }
        return new self(
            $data['state'],
            $environment,
            is_string($data['configurationName'] ?? null) ? $data['configurationName'] : '',
            is_int($data['httpStatus'] ?? null) ? $data['httpStatus'] : 0,
            is_int($data['checkedAt'] ?? null) ? $data['checkedAt'] : 0,
        );
    }
}
