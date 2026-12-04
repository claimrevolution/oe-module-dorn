<?php

/**
 * Connectivity information for the DORN module.
 *
 * Gathers the configured client connection settings and, when the module is
 * configured, attempts to authenticate and resolve the account number from the
 * DORN lab-api. All remote work is best-effort: any failure leaves the
 * corresponding field at its default so the Connectivity page still renders.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2022-2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn;

use OpenEMR\Modules\Dorn\Compat\KernelCompat;

class ConnectivityInfo
{
    public string $environment = '';
    public string $zitadelAuthority = '';
    public string $zitadelProjectId = '';
    public string $api_server = '';
    /** @var array{keyId: string, userId: string, keyExpires: string, updatedAt: string}|null */
    public ?array $keyInfo = null;
    public bool $hasToken = false;
    public string $tokenError = '';
    public string $accountNumber = '';
    /** One of the ACCOUNT_* states: what the API said about the signed-in service user. */
    public string $accountState = '';
    public int $accountHttpStatus = 0;
    /** The DORN environment ClaimRev put the account on, asked fresh (not from the banner's cache). */
    public ?DornEnvironmentStatus $dornEnvironment = null;
    /** The DORN environment this OpenEMR's setup was made in; null before any route. */
    public ?string $setupEnvironment = null;

    public const ACCOUNT_LINKED = 'linked';
    /** 403: signed in, but the service user isn't linked to a Dorn customer. */
    public const ACCOUNT_NOT_LINKED = 'not-linked';
    /** 401: the API refused the token (e.g. a staging key against production). */
    public const ACCOUNT_REFUSED = 'refused';
    /** The API couldn't be reached. */
    public const ACCOUNT_UNREACHABLE = 'unreachable';
    public const ACCOUNT_ERROR = 'error';

    public function __construct()
    {
        try {
            $bootstrap = new Bootstrap(KernelCompat::resolve()->getEventDispatcher());
            $globalsConfig = $bootstrap->getGlobalConfig();

            $this->environment = $globalsConfig->getEnvironment();
            $this->zitadelAuthority = $globalsConfig->getZitadelAuthority();
            $this->zitadelProjectId = $globalsConfig->getZitadelProjectId();
            $this->api_server = (string) $globalsConfig->getApiServer();
            $this->keyInfo = ZitadelKeyStore::getKeyInfo();
        } catch (\Throwable) {
            return;
        }

        try {
            $token = ConnectorApi::getAccessToken();
            $this->hasToken = $token !== '';
            if ($this->hasToken) {
                $result = ConnectorApi::getAccountNumberResult();
                $this->accountHttpStatus = $result['status'];
                $this->accountState = self::accountState($result['status'], $result['account']);
                if ($this->accountState === self::ACCOUNT_LINKED) {
                    $this->accountNumber = $result['account'];
                } else {
                    // A token the API won't accept for this module isn't a working connection.
                    $this->hasToken = false;
                }
            }
        } catch (DornAuthenticationException $e) {
            $this->tokenError = $e->getMessage();
        } catch (\Throwable) {
            // Leave hasToken/accountNumber at their defaults on any other failure.
        }

        try {
            $this->dornEnvironment = DornEnvironmentService::current(true);
            $this->setupEnvironment = DornEnvironmentService::setupEnvironment();
        } catch (\Throwable) {
            // Shown as unknown.
        }
    }

    /** What GetAccountNumber's HTTP status (0 when unreachable) and body say about the account. */
    public static function accountState(int $status, string $account): string
    {
        return match (true) {
            $status === 200 && $account !== '' => self::ACCOUNT_LINKED,
            $status === 403 => self::ACCOUNT_NOT_LINKED,
            $status === 401 => self::ACCOUNT_REFUSED,
            $status === 0 => self::ACCOUNT_UNREACHABLE,
            default => self::ACCOUNT_ERROR,
        };
    }
}
