<?php

/**
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 *
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2022-2025 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\Dorn;

use OpenEMR\Modules\Dorn\Compat\KernelCompat;
use OpenEMR\Modules\Dorn\models\AckViewModel;
use OpenEMR\Modules\Dorn\models\ApiResponseViewModel;
use OpenEMR\Modules\Dorn\models\CompendiumInstallDateViewModel;
use OpenEMR\Modules\Dorn\models\LabOrderViewModel;
use OpenEMR\Modules\Dorn\Webhook\ReadyItems;

class ConnectorApi
{
    /** Seconds to wait for the connection to the DORN API. */
    public const CONNECT_TIMEOUT_SECONDS = 10;
    /** Seconds to wait for a whole call. DORN itself gives up after 60s, so this leaves room for the proxy. */
    public const TOTAL_TIMEOUT_SECONDS = 90;
    /**
     * Seconds to wait for POST PrimaryRoutes/{id}/Update. The Labs API updates the primary's routes one at a time, a DORN GET and PUT
     * each, and DORN may take up to 60s per call, so this call can run far longer than the others.
     */
    public const PRIMARY_ROUTES_UPDATE_TIMEOUT_SECONDS = 300;
    /** The module's webhook registration (CustomerNotificationsController). */
    public const WEBHOOK_PATH = '/api/Customer/v1/Webhook';
    public const WEBHOOK_TEST_PATH = '/api/Customer/v1/Webhook/Test';
    public const READY_ITEMS_PATH = '/api/Customer/v1/ReadyItems';

    /**
     * PUT api/Customer/v1/Webhook: registers $url, turned off until testWebhook() succeeds. The answer (200, or 400 with the reason)
     * carries the new secret, this once only. Never log it.
     */
    public static function registerWebhook(string $url)
    {
        return ConnectorApi::putData(ConnectorApi::getServerInfo() . self::WEBHOOK_PATH, ['url' => $url]);
    }

    /** GET api/Customer/v1/Webhook: { registered, url, enabled, verifiedUtc, failingSinceUtc, lastError, lastPushUtc }, or "" on failure. */
    public static function getWebhook()
    {
        return ConnectorApi::getData(ConnectorApi::getServerInfo() . self::WEBHOOK_PATH);
    }

    /** POST api/Customer/v1/Webhook/Test: the Labs API pings notify.php with the stored secret; a 2xx turns the webhook on. */
    public static function testWebhook()
    {
        return ConnectorApi::postData(ConnectorApi::getServerInfo() . self::WEBHOOK_TEST_PATH, new \stdClass());
    }

    /** DELETE api/Customer/v1/Webhook: turns it off and deletes the secret at the Labs API. */
    public static function deleteWebhook()
    {
        return ConnectorApi::deleteData(ConnectorApi::getServerInfo() . self::WEBHOOK_PATH);
    }

    /**
     * GET api/Customer/v1/ReadyItems, with short timeouts: Home, Results and Lab Setup ask on every load, and a page must not hang
     * on it. Without ?since= the Labs API lists orders changed in the last 24 hours, which is all the module shows.
     */
    public static function getReadyItems(): ReadyItems
    {
        $url = ConnectorApi::getServerInfo() . self::READY_ITEMS_PATH;
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ConnectorApi::buildHeader());
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        $result = curl_exec($ch);
        $httpcode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = ($result === false) ? curl_error($ch) : '';
        curl_close($ch);
        if ($result === false) {
            error_log('DORN API cURL error (GET ' . $url . '): ' . $curlErr);
            return ReadyItems::unavailable();
        }
        // 404 is a Labs API older than ReadyItems: expected, and it would fill the log on every page load.
        if ($httpcode !== 200 && $httpcode !== 404) {
            error_log('DORN API error: HTTP ' . $httpcode . ' from GET ' . $url);
        }
        return ReadyItems::fromResponse($httpcode, (string) $result);
    }

    public static function searchOrderStatus($originalOrderNumber, $primaryId, $startDateTime, $endDateTime)
    {
        $api_server = ConnectorApi::getServerInfo();
        $url = $api_server . "/api/Orders/v1/SearchOrderStatus";
        $url = $url . '?' . http_build_query(ConnectorApi::orderStatusQuery($originalOrderNumber, $primaryId, $startDateTime, $endDateTime));
        $returnData = ConnectorApi::getData($url);
        return $returnData;
    }

    /**
     * Query string for Orders/v1/SearchOrderStatus. A blank primaryId is left out, which the API
     * reads as "all of this account's primaries" (or the order's primary when an order number is given).
     *
     * @return array<string, string>
     */
    public static function orderStatusQuery($originalOrderNumber, $primaryId, $startDateTime, $endDateTime): array
    {
        $params = [];
        if (!empty($originalOrderNumber)) {
            $params['originalOrderNumber'] = (string) $originalOrderNumber;
        }
        if (!empty($primaryId)) {
            $params['primaryId'] = (string) $primaryId;
        }
        if (!empty($startDateTime)) {
            $params['startDateTime'] = (string) $startDateTime;
        }
        if (!empty($endDateTime)) {
            $params['endDateTime'] = (string) $endDateTime;
        }
        return $params;
    }

    public static function sendAck($resultsGuid, $isRejected, $msgs)
    {
        $api_server = ConnectorApi::getServerInfo();
        $url = $api_server . "/api/Orders/v1/AcknowledgeResult";
        $data = new AckViewModel();
        $data->resultsGuid = $resultsGuid;
        $data->isRejected = $isRejected;
        if (is_array($msgs) && !empty($msgs)) {
            $data->errorMessages = $msgs;
        }
        return ConnectorApi::postData($url, $data);
    }

    public static function setCompendiumLastUpdate($labGuid)
    {
        $api_server = ConnectorApi::getServerInfo();
        $url = $api_server . "/api/Labs/v1/SetCompendiumInstallDate";
        $data = new CompendiumInstallDateViewModel();
        $data->installDate = ConnectorApi::compendiumInstallDate(time());
        $data->labGuid = $labGuid;
        return ConnectorApi::putData($url, $data);
    }

    /**
     * The install time for SetCompendiumInstallDate, in UTC with a Z. The Labs API compares it with lab.compendium_available_utc
     * for ReadyItems; a local time without a zone was read as UTC and could leave a just-installed compendium flagged as new.
     */
    public static function compendiumInstallDate(int $now): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', $now);
    }

    public static function searchPendingLabResults($labAccountNumber, $startDateTime, $endDateTime)
    {
        $api_server = ConnectorApi::getServerInfo();
        $url = $api_server . "/api/Orders/v1/GetPendingResults";
        $url = $url . '?' . http_build_query(ConnectorApi::pendingResultsQuery($labAccountNumber, $startDateTime, $endDateTime));
        $returnData = ConnectorApi::getData($url);
        return $returnData;
    }

    /**
     * Query string for Orders/v1/GetPendingResults. The API binds the dates as
     * startDateTimeUtc / endDateTimeUtc (it snaps them to whole days itself), so
     * the old startDateTime / endDateTime names were silently ignored.
     *
     * @return array<string, string>
     */
    public static function pendingResultsQuery($labAccountNumber, $startDateTime, $endDateTime): array
    {
        $params = [];
        if (!empty($labAccountNumber)) {
            $params['labAccountNumber'] = (string) $labAccountNumber;
        }
        if (!empty($startDateTime)) {
            $params['startDateTimeUtc'] = (string) $startDateTime;
        }
        if (!empty($endDateTime)) {
            $params['endDateTimeUtc'] = (string) $endDateTime;
        }
        return $params;
    }

    public static function getLabResults($resultsGuid)
    {
        $api_server = ConnectorApi::getServerInfo();
        $url = $api_server . "/api/Orders/v1/GetResults/" . ConnectorApi::pathSegment($resultsGuid);
        $returnData = ConnectorApi::getData($url);
        return $returnData;
    }


    public static function sendOrder($labGuid, $labAccountNumber, $orderNumber, $patientId, $hl7)
    {
        $api_server = ConnectorApi::getServerInfo();
        $url = $api_server . "/api/Orders/v1/SendLabOrder";
        $base64 = base64_encode((string) $hl7);
        $data = new LabOrderViewModel();
        $data->labGuid = $labGuid . '';
        $data->orderNumber = $orderNumber . '';
        $data->patientId = $patientId . '';
        $data->hl7Base64 = $base64;
        $data->labAccountNumber = $labAccountNumber . '';
        return ConnectorApi::postData($url, $data);
    }

    public static function getCompendium($labGuid)
    {
        $api_server = ConnectorApi::getServerInfo();
        $url = $api_server . "/api/Labs/v1/" . ConnectorApi::pathSegment($labGuid) . "/Compendium";
        $returnData = ConnectorApi::getData($url);
        return $returnData;
    }

    public static function createRoute($data)
    {
        $api_server = ConnectorApi::getServerInfo();
        $url = $api_server . "/api/Route/v1/CreateRoute";
        return ConnectorApi::postData($url, $data);
    }
    public static function getRoutesFromDorn()
    {
        $api_server = ConnectorApi::getServerInfo();
        $url = $api_server . "/api/Route/v1/GetRoutesFromDorn";
        $returnData = ConnectorApi::getData($url);
        return $returnData;
    }

    public static function deleteRoutesFromDorn($labGuid, $labAccountNumber)
    {
        $payload = [
            'LabGuid'      => $labGuid,
            'AccountNumber' => $labAccountNumber
        ];
        $api_server = ConnectorApi::getServerInfo();
        $url = $api_server . "/api/Route/v1/DeleteRoute";
        $returnData = ConnectorApi::postData($url, $payload);
        return $returnData;
    }
    public static function getLab($labGuid)
    {
        $api_server = ConnectorApi::getServerInfo();
        $url = $api_server . "/api/Labs/v1/" . ConnectorApi::pathSegment($labGuid);
        $returnData = ConnectorApi::getData($url);
        return $returnData;
    }

    public static function searchLabs($labName, $phoneNumber, $faxNumber, $city, $state, $zipCode, $isActive, $isConnected)
    {
        $api_server = ConnectorApi::getServerInfo();
        $url = $api_server . "/api/Labs/v1/SearchLabs";
        $params = [];
// Initialize an empty params array

        if (!empty($labName)) {
            $params['labName'] = $labName;
        }
        if (!empty($phoneNumber)) {
            $params['phoneNumber'] = $phoneNumber;
        }
        if (!empty($faxNumber)) {
            $params['faxNumber'] = $faxNumber;
        }
        if (!empty($city)) {
            $params['city'] = $city;
        }
        if (!empty($state)) {
            $params['state'] = $state;
        }
        if (!empty($zipCode)) {
            $params['zipCode'] = $zipCode;
        }
        if (!empty($isActive)) {
            if ($isActive == "yes") {
                $params['isActive'] = "true";
            } elseif ($isActive == "no") {
                $params['isActive'] = "false";
            }
        }
        if (!empty($isConnected)) {
            if ($isConnected == "yes") {
                $params['isConnected'] = "true";
            } elseif ($isConnected == "no") {
                $params['isConnected'] = "false";
            }
        }

        $url = $url . '?' . http_build_query($params);
        $returnData = ConnectorApi::getData($url);
        return $returnData;
    }

    public static function savePrimaryInfo($data)
    {
        $api_server = ConnectorApi::getServerInfo();
        $url = $api_server . "/api/Customer/v1/SaveCustomerPrimaryInfo";
        return ConnectorApi::postData($url, $data);
    }

    public static function getPrimaryInfos($npi)
    {
        $api_server = ConnectorApi::getServerInfo();
        $url = $api_server . "/api/Customer/v1/SearchPrimaryInfo";
        if ($npi) {
            $params = ['npi' => $npi];
            $url = $url . '?' . http_build_query($params);
        }

        $returnData = ConnectorApi::getData($url);
        return $returnData;
    }

    /** GET api/Customer/v1/PrimaryRoutes/{primaryId}: the primary's routes and what DORN has on each. Reads DORN, so it can be slow. */
    public static function getPrimaryRoutes(string $primaryId)
    {
        return ConnectorApi::getData(ConnectorApi::getServerInfo() . ConnectorApi::primaryRoutesPath($primaryId));
    }

    /** POST api/Customer/v1/PrimaryRoutes/{primaryId}/Update: push the saved primary to each of its routes on DORN. */
    public static function updatePrimaryRoutes(string $primaryId)
    {
        return ConnectorApi::postData(
            ConnectorApi::getServerInfo() . ConnectorApi::primaryRoutesUpdatePath($primaryId),
            new \stdClass(),
            self::PRIMARY_ROUTES_UPDATE_TIMEOUT_SECONDS
        );
    }

    /** DELETE api/Customer/v1/PrimaryInfo/{primaryId}: refused while any route uses the primary. */
    public static function deletePrimaryInfo(string $primaryId)
    {
        return ConnectorApi::deleteData(ConnectorApi::getServerInfo() . ConnectorApi::primaryInfoPath($primaryId));
    }

    public static function primaryRoutesPath(string $primaryId): string
    {
        return "/api/Customer/v1/PrimaryRoutes/" . ConnectorApi::pathSegment($primaryId);
    }

    public static function primaryRoutesUpdatePath(string $primaryId): string
    {
        return ConnectorApi::primaryRoutesPath($primaryId) . "/Update";
    }

    public static function primaryInfoPath(string $primaryId): string
    {
        return "/api/Customer/v1/PrimaryInfo/" . ConnectorApi::pathSegment($primaryId);
    }

    /**
     * Authenticated call to fetch this customer's DORN account number,
     * resolved server-side from the OAuth token. Used by the Connectivity page.
     *
     * @return string The account number, or "" when unavailable.
     */
    public static function getAccountNumber(): string
    {
        $api_server = ConnectorApi::getServerInfo();
        $url = $api_server . "/api/Customer/v1/GetAccountNumber";
        $data = ConnectorApi::getData($url);
        return is_string($data) ? $data : "";
    }

    /**
     * Anonymous call (no auth token) to fetch ClaimRev support/contact info.
     * DORN's own lab-api has no SupportInfo endpoint, so this reuses ClaimRev's
     * public endpoint. Returns an associative array (e.g. phone, supportEmail,
     * salesEmail) or false on any failure so callers can fall back to defaults.
     *
     * @return array<string, mixed>|false
     */
    public static function getSupportInfo()
    {
        $url = "https://api.claimrev.com/api/SupportInfo/v1/GetSupportInfo";
        $headers = [
            'accept: application/json',
            'content-type: application/json',
        ];
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        $result = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($result === false || $httpcode !== 200) {
            return false;
        }
        $data = json_decode($result, true);
        return is_array($data) ? $data : false;
    }

    /** One URL path segment, encoded so a stray "/", "?" or "#" can't change which endpoint is called. */
    public static function pathSegment($value): string
    {
        return rawurlencode((string) $value);
    }

    /** Connect and total timeouts for a DORN API call, so a hung call can't hang the page. */
    private static function setTimeouts($ch, int $totalSeconds = self::TOTAL_TIMEOUT_SECONDS): void
    {
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, self::CONNECT_TIMEOUT_SECONDS);
        curl_setopt($ch, CURLOPT_TIMEOUT, $totalSeconds);
    }

    /** The failed-call response, marked timedOut when cURL gave up waiting (the Labs API may still have done the work). */
    public static function failureResponse(string $message, int $curlErrno): ApiResponseViewModel
    {
        $response = new ApiResponseViewModel();
        $response->isSuccess = false;
        $response->responseMessage = $message;
        $response->timedOut = $curlErrno === CURLE_OPERATION_TIMEDOUT;
        return $response;
    }

    public static function getData($url)
    {
        $headers = ConnectorApi::buildHeader();
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        ConnectorApi::setTimeouts($ch);
        $result = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = ($result === false) ? curl_error($ch) : '';
        curl_close($ch);
        if ($result === false) {
            error_log('DORN API cURL error (GET ' . strtok($url, '?') . '): ' . $curlErr);
            return "";
        }
        if ($httpcode == 200 || $httpcode == 400) {
            return json_decode($result);
        }
        error_log('DORN API error: HTTP ' . $httpcode . ' from GET ' . strtok($url, '?'));
        return "";
    }

    public static function putData($url, $sendData)
    {
        $headers = ConnectorApi::buildHeader();
        $payload = json_encode($sendData, JSON_UNESCAPED_SLASHES);
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT'); // Use PUT method
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        ConnectorApi::setTimeouts($ch);
        $result = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = ($result === false) ? curl_error($ch) : '';
        curl_close($ch);
        if ($result !== false && ($httpcode == 200 || $httpcode == 400)) {
            return json_decode($result);
        }
        if ($result === false) {
            error_log('DORN API cURL error (PUT ' . strtok($url, '?') . '): ' . $curlErr);
        } else {
            error_log('DORN API error: HTTP ' . $httpcode . ' from PUT ' . strtok($url, '?'));
        }
        $response = new ApiResponseViewModel();
        $response->isSuccess = false;
        $response->responseMessage = "Error Putting Data!";
        return $response;
    }

    /** @param int|null $totalTimeoutSeconds null for TOTAL_TIMEOUT_SECONDS */
    public static function postData($url, $sendData, ?int $totalTimeoutSeconds = null)
    {
        $headers = ConnectorApi::buildHeader();
        $payload = json_encode($sendData, JSON_UNESCAPED_SLASHES);
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        ConnectorApi::setTimeouts($ch, $totalTimeoutSeconds ?? self::TOTAL_TIMEOUT_SECONDS);
        $result = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = ($result === false) ? curl_error($ch) : '';
        $curlErrno = ($result === false) ? curl_errno($ch) : 0;
        curl_close($ch);
        if ($result !== false && ($httpcode == 200 || $httpcode == 400)) {
            return json_decode($result);
        }
        if ($result === false) {
            error_log('DORN API cURL error (POST ' . strtok($url, '?') . '): ' . $curlErr);
        } else {
            error_log('DORN API error: HTTP ' . $httpcode . ' from POST ' . strtok($url, '?'));
        }
        return ConnectorApi::failureResponse("Error Posting Data!", $curlErrno);
    }

    public static function deleteData($url)
    {
        $headers = ConnectorApi::buildHeader();
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        ConnectorApi::setTimeouts($ch);
        $result = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = ($result === false) ? curl_error($ch) : '';
        curl_close($ch);
        if ($result !== false && ($httpcode == 200 || $httpcode == 400)) {
            $decoded = json_decode($result);
            if (is_object($decoded)) {
                return $decoded;
            }
        }
        if ($result === false) {
            error_log('DORN API cURL error (DELETE ' . strtok($url, '?') . '): ' . $curlErr);
        } else {
            error_log('DORN API error: HTTP ' . $httpcode . ' from DELETE ' . strtok($url, '?'));
        }
        $response = new ApiResponseViewModel();
        $response->isSuccess = false;
        $response->responseMessage = "Error Deleting Data!";
        return $response;
    }

    public static function getServerInfo()
    {
        $bootstrap = new Bootstrap(KernelCompat::resolve()->getEventDispatcher());
        $globalsConfig = $bootstrap->getGlobalConfig();
        $api_server = $globalsConfig->getApiServer();
        return $api_server;
    }

    public static function buildHeader()
    {
        try {
            $token = ConnectorApi::getAccessToken();
        } catch (DornAuthenticationException $e) {
            // The API then answers 401, which every caller already reports; the reason is in the log.
            error_log('DORN sign-in failed: ' . $e->getMessage());
            $token = '';
        }
        $content = 'content-type: application/json';
        // Request JSON explicitly. Without an Accept header, ASP.NET returns
        // bare-string endpoints (e.g. Customer/v1/GetAccountNumber) as
        // text/plain — "HLTH1" instead of "\"HLTH1\"" — and json_decode() then
        // yields null. Asking for JSON makes the server quote the string.
        $accept = 'accept: application/json';
        $bearer = 'authorization: Bearer ' . $token;
        $headers = [
            $content,
            $accept,
            $bearer
        ];
        return $headers;
    }


    /**
     * The account the configured key signs in as, with the HTTP status, for the Setup tab's
     * connection test: 200 with the account, 401 when the API refuses the token, 403 when the
     * service user isn't linked to a DORN customer, 0 when the API can't be reached.
     *
     * @return array{status: int, account: string}
     */
    public static function getAccountNumberResult(): array
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, ConnectorApi::getServerInfo() . "/api/Customer/v1/GetAccountNumber");
        curl_setopt($ch, CURLOPT_HTTPHEADER, ConnectorApi::buildHeader());
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        ConnectorApi::setTimeouts($ch);
        $result = curl_exec($ch);
        $httpcode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($result === false) {
            return ['status' => 0, 'account' => ''];
        }
        $account = $httpcode === 200 ? json_decode((string) $result) : null;
        return ['status' => $httpcode, 'account' => is_string($account) ? $account : ''];
    }

    /**
     * The DORN environment ClaimRev put this account on (GET api/Customer/v1/DornEnvironment), with
     * the HTTP status: 200 with { environment, configurationName }, 404 from an API older than the
     * endpoint, 403 when the service user isn't linked, 0 when the API can't be reached.
     * Most pages go through DornEnvironmentService, which caches this.
     *
     * @return array{status: int, body: string}
     */
    public static function getDornEnvironmentResult(): array
    {
        $url = ConnectorApi::getServerInfo() . "/api/Customer/v1/DornEnvironment";
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ConnectorApi::buildHeader());
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        // The banner asks on every module page (when the cache is stale), so don't hang a page on it.
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        $result = curl_exec($ch);
        $httpcode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = ($result === false) ? curl_error($ch) : '';
        curl_close($ch);
        if ($result === false) {
            error_log('DORN API cURL error (GET ' . $url . '): ' . $curlErr);
            return ['status' => 0, 'body' => ''];
        }
        if ($httpcode !== 200) {
            error_log('DORN API error: HTTP ' . $httpcode . ' from GET ' . $url);
        }
        return ['status' => $httpcode, 'body' => (string) $result];
    }

    /**
     * A ZITADEL access token for the DORN API: the cached one while it is still fresh, otherwise a
     * new one from the JWT-bearer exchange (RFC 7523) with the module's service-user key.
     *
     * @throws DornAuthenticationException when no key is configured or ZITADEL refuses it
     */
    public static function getAccessToken(): string
    {
        $cached = ZitadelKeyStore::getCachedToken();
        if ($cached !== null) {
            return $cached;
        }

        $bootstrap = new Bootstrap(KernelCompat::resolve()->getEventDispatcher());
        $globalsConfig = $bootstrap->getGlobalConfig();
        $authority = $globalsConfig->getZitadelAuthority();
        $form = ZitadelAuth::tokenRequestForm(ZitadelKeyStore::getKeyFile(), $authority, $globalsConfig->getZitadelProjectId(), time());

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, ZitadelAuth::tokenEndpoint($authority));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($form));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['content-type: application/x-www-form-urlencoded']);
        ConnectorApi::setTimeouts($ch);
        $result = curl_exec($ch);
        $httpcode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = ($result === false) ? curl_error($ch) : '';
        curl_close($ch);

        if ($result === false) {
            throw new DornAuthenticationException('Could not reach ZITADEL at ' . $authority . ': ' . $curlErr);
        }
        $data = json_decode((string) $result, true);
        $token = is_array($data) ? ($data['access_token'] ?? null) : null;
        if ($httpcode !== 200 || !is_string($token) || $token === '') {
            // ZITADEL explains in error_description, e.g. a key from another instance (staging vs production).
            $reason = is_array($data) ? (string) ($data['error_description'] ?? $data['error'] ?? '') : '';
            throw new DornAuthenticationException("ZITADEL refused the DORN key (HTTP {$httpcode}) at {$authority}" . ($reason !== '' ? ": {$reason}" : '.'));
        }

        // Machine-to-machine flows get no refresh token: cache this one for its lifetime and sign again after.
        ZitadelKeyStore::saveToken($token, (int) ($data['expires_in'] ?? 0));
        return $token;
    }
}
