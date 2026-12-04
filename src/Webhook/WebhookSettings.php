<?php

/**
 * The webhook's settings in mod_dorn_settings: the URL exactly as the Labs API stored it (the push token's aud), the secret
 * encrypted with OpenEMR's CryptoGen like the ZITADEL key, the import mode, and the user notices go to.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Webhook;

use OpenEMR\BC\ServiceContainer;
use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Modules\Dorn\DornSettings;
use SensitiveParameter;

final class WebhookSettings
{
    /** Who gets notices when nobody turned notifications on from this OpenEMR. */
    public const DEFAULT_NOTICE_USER = 'admin';

    public static function url(): ?string
    {
        $url = DornSettings::get(DornSettings::WEBHOOK_URL);
        return $url !== null && $url !== '' ? $url : null;
    }

    /** The decrypted secret, or null when none is stored or it can't be decrypted. */
    public static function secret(): ?string
    {
        $encrypted = DornSettings::get(DornSettings::WEBHOOK_SECRET);
        if ($encrypted === null || $encrypted === '') {
            return null;
        }
        try {
            $secret = ServiceContainer::getCrypto()->decryptStandard($encrypted);
        } catch (\Throwable) {
            return null;
        }
        return is_string($secret) && $secret !== '' ? $secret : null;
    }

    public static function hasSecret(): bool
    {
        return self::secret() !== null;
    }

    /** Stores what PUT Webhook returned: the URL as the Labs API stored it, and the secret (encrypted). */
    public static function saveRegistration(string $url, #[SensitiveParameter] string $secret): void
    {
        DornSettings::set(DornSettings::WEBHOOK_SECRET, ServiceContainer::getCrypto()->encryptStandard($secret));
        DornSettings::set(DornSettings::WEBHOOK_URL, $url);
    }

    /** Turning off forgets the secret, so notify.php refuses every push; the URL stays to prefill the form. */
    public static function clearSecret(): void
    {
        DornSettings::delete(DornSettings::WEBHOOK_SECRET);
    }

    /** The import mode chosen on the Setup card: auto-import unless "only notify me" was saved. The card shows this one. */
    public static function chosenImportMode(): string
    {
        return InboxDecision::mode(DornSettings::get(DornSettings::IMPORT_MODE));
    }

    /**
     * Auto-import waits for an admin: it is active only once someone turned notifications on (which records the notice user)
     * or saved an import mode. Until then nothing is imported without a person clicking Retrieve Results.
     */
    public static function autoImportActive(): bool
    {
        foreach ([DornSettings::IMPORT_MODE, DornSettings::NOTICE_USER] as $key) {
            $value = DornSettings::get($key);
            if ($value !== null && $value !== '') {
                return true;
            }
        }
        return false;
    }

    /**
     * The mode automatic work runs in (notify.php, the background service, the Results tab's labels): the chosen mode once an
     * admin has acted (autoImportActive), else "only notify", so no result is imported automatically before that.
     */
    public static function importMode(): string
    {
        return self::autoImportActive() ? self::chosenImportMode() : InboxDecision::MODE_NOTIFY;
    }

    public static function setImportMode(string $mode): void
    {
        DornSettings::set(DornSettings::IMPORT_MODE, InboxDecision::mode($mode));
    }

    public static function noticeUser(): string
    {
        $user = DornSettings::get(DornSettings::NOTICE_USER);
        return $user !== null && $user !== '' ? $user : self::DEFAULT_NOTICE_USER;
    }

    /** The notice user's users.id (0 when unknown): the owner of documents filed by automatic imports. */
    public static function noticeUserId(): int
    {
        try {
            $row = QueryUtils::querySingleRow("SELECT id FROM users WHERE username = ? LIMIT 1", [self::noticeUser()]);
        } catch (\Throwable) {
            return 0;
        }
        return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
    }

    public static function setNoticeUser(string $user): void
    {
        if (trim($user) !== '') {
            DornSettings::set(DornSettings::NOTICE_USER, trim($user));
        }
    }
}
