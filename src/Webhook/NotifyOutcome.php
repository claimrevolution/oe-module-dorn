<?php

/**
 * What notify.php answers: 204 with the push, or 400 / 401 / 405 with a reason for the log (never sent back).
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Webhook;

final class NotifyOutcome
{
    private function __construct(
        public readonly int $status,
        public readonly ?WebhookPush $push,
        public readonly string $reason,
    ) {
    }

    public static function accepted(WebhookPush $push): self
    {
        return new self(204, $push, '');
    }

    public static function refused(int $status, string $reason): self
    {
        return new self($status, null, $reason);
    }
}
