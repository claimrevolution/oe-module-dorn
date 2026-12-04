<?php

/**
 * Where notify.php remembers the jti of each push it accepted, so a captured push can't be replayed.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Webhook;

interface JtiStore
{
    /** Records $jti. False when it was already recorded within the last 10 minutes (a replay). */
    public function remember(string $jti, int $now): bool;
}
