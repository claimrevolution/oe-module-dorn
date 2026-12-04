<?php

/**
 * The jti store in mod_dorn_webhook_jti. Push tokens live at most 120 s (plus skew), so 10 minutes of jtis is plenty.
 *
 * Duplicate jtis are found by catching the primary-key error and checking the row, not with affectedRows(), which isn't on
 * QueryUtils on every OpenEMR line the module supports.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Webhook;

use OpenEMR\Common\Database\QueryUtils;

final class DbJtiStore implements JtiStore
{
    public const RETENTION_SECONDS = 600;

    public function remember(string $jti, int $now): bool
    {
        QueryUtils::sqlStatementThrowException(
            "DELETE FROM `mod_dorn_webhook_jti` WHERE seen_at < FROM_UNIXTIME(?)",
            [$now - self::RETENTION_SECONDS]
        );
        try {
            QueryUtils::sqlStatementThrowException(
                "INSERT INTO `mod_dorn_webhook_jti` (jti, seen_at) VALUES (?, FROM_UNIXTIME(?))",
                [$jti, $now]
            );
            return true;
        } catch (\Throwable $e) {
            $seen = QueryUtils::querySingleRow("SELECT 1 AS seen FROM `mod_dorn_webhook_jti` WHERE jti = ?", [$jti]);
            if (is_array($seen)) {
                return false;
            }
            throw $e;
        }
    }
}
