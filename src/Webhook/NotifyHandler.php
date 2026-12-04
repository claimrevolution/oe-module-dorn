<?php

/**
 * Decides notify.php's answer (design 2026-11-30, "Module" 1): POST only (405), then the token (401 for any failure, checked
 * before the body so an unauthenticated caller learns nothing), then the body (400). A good push is 204.
 *
 * Pure apart from the JtiStore, so it is unit-tested; notify.php does the storing and the work.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Webhook;

use SensitiveParameter;

final class NotifyHandler
{
    /**
     * @param string|null $secret the decrypted webhook secret, null when none is stored
     * @param string|null $registeredUrl the URL exactly as the Labs API stored it (the token's aud)
     */
    public function __construct(
        #[SensitiveParameter] private readonly ?string $secret,
        private readonly ?string $registeredUrl,
        private readonly JtiStore $jtis,
    ) {
    }

    /**
     * @param string|\Closure(): string $body the body, or a reader for it; a reader is called only once the method and the
     *        token have passed, so notify.php reads nothing an unauthenticated caller sent
     */
    public function handle(string $method, string $authorization, string|\Closure $body, int $now): NotifyOutcome
    {
        if (strtoupper($method) !== 'POST') {
            return NotifyOutcome::refused(405, 'not a POST');
        }
        $problem = WebhookToken::problem($authorization, $this->secret ?? '', $this->registeredUrl ?? '', $now, $this->jtis);
        if ($problem !== null) {
            return NotifyOutcome::refused(401, $problem);
        }
        $push = WebhookPush::parse(is_string($body) ? $body : $body());
        return $push === null ? NotifyOutcome::refused(400, 'not a push body') : NotifyOutcome::accepted($push);
    }

    /**
     * The Authorization header wherever the web server put it: PHP-FPM and mod_php set HTTP_AUTHORIZATION only when the server
     * passes it on, a rewrite moves it to REDIRECT_HTTP_AUTHORIZATION, and getallheaders() has it under any casing.
     *
     * @param array<string, mixed> $server $_SERVER
     * @param array<string, mixed> $headers getallheaders()
     */
    public static function authorizationHeader(array $server, array $headers): string
    {
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $key) {
            if (is_string($server[$key] ?? null) && $server[$key] !== '') {
                return $server[$key];
            }
        }
        foreach ($headers as $name => $value) {
            if (strcasecmp((string) $name, 'Authorization') === 0 && is_string($value)) {
                return $value;
            }
        }
        return '';
    }
}
