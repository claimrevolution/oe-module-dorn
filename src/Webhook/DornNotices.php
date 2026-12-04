<?php

/**
 * Notices from work nobody is watching (pushes and the background service): an OpenEMR message (pnotes) titled "Lab Results",
 * the title the module's lab-results notices already use, to the user who turned notifications on (else admin). $pid is the
 * patient when it is known (a rejected order) and 0 when it isn't (a result that couldn't be filed).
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

final class DornNotices
{
    public const TITLE = 'Lab Results';

    public static function raise(int $pid, string $text): void
    {
        $user = WebhookSettings::noticeUser();
        try {
            QueryUtils::sqlInsert(
                "INSERT INTO pnotes (date, body, pid, user, groupname, authorized, activity, title, assigned_to, message_status) "
                . "VALUES (NOW(), ?, ?, ?, 'Default', 0, 1, ?, ?, 'New')",
                [date('Y-m-d H:i') . ' (DORN) ' . $text, $pid, $user, self::TITLE, $user]
            );
        } catch (\Throwable $e) {
            error_log('DORN module: could not raise a notice: ' . $e->getMessage());
        }
    }
}
