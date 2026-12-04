<?php

/**
 * The address the Labs API pushes to: the suggestion on the Setup tab, and the checks made before asking the Labs API to
 * register it. The Labs API checks again, with DNS (only public addresses); these catch the obvious cases with a plain message.
 *
 * Pure, so it is unit-tested. Messages are English for xlt().
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Webhook;

final class WebhookUrl
{
    /** customer_webhook.url's length on the Labs API (WebhookUrlValidator.UrlMax). */
    public const MAX_LENGTH = 500;

    /**
     * https://<site address><webroot>/interface/modules/custom_modules/<module>/public/notify.php?site=<site id>.
     *
     * @param string $siteAddress OpenEMR's "Site Address Override" global (site_addr_oath), e.g. https://emr.example.com; may be ''
     * @param string $httpHost the Host this page was requested on, used when there is no site address
     * @param string $webRoot OpenEMR's webroot ('' or e.g. /openemr)
     * @param string $siteId the multisite id; notify.php needs it because the Labs API has no OpenEMR session
     * @param string $moduleDirectory the module's folder under custom_modules
     */
    public static function suggest(string $siteAddress, string $httpHost, string $webRoot, string $siteId, string $moduleDirectory): string
    {
        $base = trim($siteAddress) !== '' ? trim($siteAddress) : 'https://' . trim($httpHost);
        if (stripos($base, 'http://') === 0) {
            $base = 'https://' . substr($base, strlen('http://'));
        }
        return rtrim($base, '/') . rtrim($webRoot, '/')
            . '/interface/modules/custom_modules/' . rawurlencode($moduleDirectory) . '/public/notify.php?site=' . rawurlencode($siteId);
    }

    /** Why $url can't be registered, or null when it can be sent to the Labs API. */
    public static function problem(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return 'Enter the address the Labs API should send notifications to.';
        }
        if (strlen($url) > self::MAX_LENGTH) {
            return 'The address is longer than 500 characters.';
        }
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['host'] ?? '') === '' || !isset($parts['scheme'])) {
            return 'The address is not a full URL (https://...).';
        }
        if (strtolower($parts['scheme']) !== 'https') {
            return 'The address must start with https://.';
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'The address must not contain a user name or password.';
        }
        if (isset($parts['fragment'])) {
            return 'The address must not contain a # part.';
        }
        if (self::isInternalHost(strtolower(trim($parts['host'], '[]')))) {
            return 'The address must be reachable from the internet. This one only works inside your network.';
        }
        return null;
    }

    private static function isInternalHost(string $host): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
        }
        return $host === 'localhost' || !str_contains($host, '.')
            || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal');
    }
}
