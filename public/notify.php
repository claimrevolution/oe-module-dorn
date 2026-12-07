<?php

/**
 * The module's webhook (design 2026-11-30, "Module" 1). The Labs API POSTs {type, guid, orderNumber?} here when a result, an
 * order status or a compendium is ready for this practice, and a "ping" when Setup sends a test.
 *
 * No OpenEMR login: the request is authenticated by its HS256 token alone (WebhookToken). Answers: 404, with nothing read
 * but two settings and nothing written, unless the module is enabled and notifications are on (NotifyGate); 204 once
 * stored, 400 for a bad body or unknown type, 401 for any token failure, 405 for anything but POST, 500/503 when this
 * OpenEMR can't store it
 * (the Labs API then retries). The push is stored in mod_dorn_inbox before the answer and handled after it when PHP-FPM allows
 * (fastcgi_finish_request); otherwise the background service handles it within 5 minutes.
 *
 * The URL carries ?site=<site id>: globals.php needs it, since there is no session to take it from.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

// No OpenEMR login. globals.php writes the site id from ?site= into a fresh session, so it needs write access.
$ignoreAuth = true;
$sessionAllowWrite = true;
require_once __DIR__ . "/../../../../globals.php";

use OpenEMR\Modules\Dorn\DornSchema;
use OpenEMR\Modules\Dorn\Webhook\DbJtiStore;
use OpenEMR\Modules\Dorn\Webhook\DornInbox;
use OpenEMR\Modules\Dorn\Webhook\InboxProcessor;
use OpenEMR\Modules\Dorn\Webhook\NotifyGate;
use OpenEMR\Modules\Dorn\Webhook\NotifyHandler;
use OpenEMR\Modules\Dorn\Webhook\WebhookPush;
use OpenEMR\Modules\Dorn\Webhook\WebhookSettings;

$answer = static function (int $status): void {
    http_response_code($status);
    if ($status === 405) {
        header('Allow: POST');
    }
    header('Cache-Control: no-store');
    header('Content-Length: 0');
};

// Before anything that could write: a disabled module, or one where notifications were never turned on, has nothing here.
if (!NotifyGate::isOpen(basename(dirname(__DIR__)))) {
    $answer(404);
    exit;
}

if (!DornSchema::ensure()) {
    $answer(503);
    exit;
}

// Read only once the method and token have passed. One byte over the limit is enough to know the body is too big.
$body = static fn(): string => (string) file_get_contents('php://input', false, null, 0, WebhookPush::MAX_BODY_BYTES + 1);
$headers = function_exists('getallheaders') ? (getallheaders() ?: []) : [];
try {
    $outcome = (new NotifyHandler(WebhookSettings::secret(), WebhookSettings::url(), new DbJtiStore()))->handle(
        (string) ($_SERVER['REQUEST_METHOD'] ?? ''),
        NotifyHandler::authorizationHeader($_SERVER, $headers),
        $body,
        time()
    );
} catch (\Throwable $e) {
    error_log('DORN notify: could not check a push: ' . $e->getMessage());
    $answer(500);
    exit;
}

if ($outcome->push === null) {
    if ($outcome->status === 401) {
        // The reason only: never the token.
        error_log('DORN notify: refused a push: ' . $outcome->reason);
    }
    $answer($outcome->status);
    exit;
}

$push = $outcome->push;
$inboxId = 0;
if ($push->type !== WebhookPush::TYPE_PING) {
    try {
        $inboxId = DornInbox::add($push->type, $push->guid, $push->orderNumber, DornInbox::SOURCE_PUSH);
    } catch (\Throwable $e) {
        error_log('DORN notify: could not store a push: ' . $e->getMessage());
        $answer(500);
        exit;
    }
}

$answer(204);
if ($inboxId > 0 && function_exists('fastcgi_finish_request')) {
    // The Labs API has its answer; carry on with the work.
    fastcgi_finish_request();
    ignore_user_abort(true);
    set_time_limit(300);
    try {
        (new InboxProcessor())->processId($inboxId);
    } catch (\Throwable $e) {
        error_log('DORN notify: handling push ' . $inboxId . ' failed; the background service will try again: ' . $e->getMessage());
    }
}
exit;
