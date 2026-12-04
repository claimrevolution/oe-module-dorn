<?php

/**
 * Checks the token on a Labs API push to notify.php (design 2026-11-30, "Pushes to the module").
 *
 * The Labs API signs with HS256 using the UTF-8 bytes of the customer's secret (the base64url string PUT Webhook returned) and
 * sends iss "labs-api", aud the registered URL, iat, exp = iat + 120 s and a unique jti (WebhookSender.CreateToken). All must pass:
 *  - alg exactly HS256 (none and every other algorithm are refused), and no crit header;
 *  - the signature, compared in constant time;
 *  - iss "labs-api", and aud exactly the URL this site registered;
 *  - exp and iat present as integers; exp - iat between 1 and 120 s (strict, no skew); 60 s of clock skew only for "expired"
 *    (exp may be up to 60 s past) and for "not valid yet" (iat and nbf may be up to 60 s ahead). There is no separate limit
 *    on exp ahead of now: with exp = iat + 120 it would refuse every token from a clock even a second ahead, and the
 *    lifetime and iat checks already keep exp within 180 s of now;
 *  - a jti not seen in the last 10 minutes. It is recorded only after every other check passed, so a forged token can't fill
 *    the store or use up a real jti.
 *
 * Pure apart from the JtiStore it is given, so it is unit-tested.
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

final class WebhookToken
{
    public const ISSUER = 'labs-api';
    public const MAX_LIFETIME_SECONDS = 120;
    public const CLOCK_SKEW_SECONDS = 60;
    public const MAX_JTI_LENGTH = 64;

    /**
     * @param string $authorization the Authorization header ("Bearer <jwt>")
     * @return string|null why the token is refused (for the log, never sent back), or null when it is good and its jti is recorded
     */
    public static function problem(
        string $authorization,
        #[SensitiveParameter] string $secret,
        string $expectedAudience,
        int $now,
        JtiStore $jtis
    ): ?string {
        if ($secret === '' || $expectedAudience === '') {
            return 'no webhook is registered here';
        }
        if (preg_match('/^Bearer ([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]+)$/', trim($authorization), $parts) !== 1) {
            return 'no bearer token';
        }
        [, $encodedHeader, $encodedClaims, $signature] = $parts;

        $header = self::decode($encodedHeader);
        if ($header === null) {
            return 'unreadable header';
        }
        if (($header['alg'] ?? null) !== 'HS256') {
            return 'alg is not HS256';
        }
        if (array_key_exists('crit', $header)) {
            return 'crit header not supported';
        }
        $expected = self::base64Url(hash_hmac('sha256', $encodedHeader . '.' . $encodedClaims, $secret, true));
        if (!hash_equals($expected, $signature)) {
            return 'bad signature';
        }

        $claims = self::decode($encodedClaims);
        if ($claims === null) {
            return 'unreadable claims';
        }
        if (($claims['iss'] ?? null) !== self::ISSUER) {
            return 'wrong issuer';
        }
        if (!self::audienceIs($claims['aud'] ?? null, $expectedAudience)) {
            return 'wrong audience';
        }
        $exp = $claims['exp'] ?? null;
        $iat = $claims['iat'] ?? null;
        if (!is_int($exp) || !is_int($iat)) {
            return 'exp or iat missing';
        }
        if ($exp <= $now - self::CLOCK_SKEW_SECONDS) {
            return 'expired';
        }
        if ($iat > $now + self::CLOCK_SKEW_SECONDS) {
            return 'issued in the future';
        }
        if ($exp <= $iat || $exp - $iat > self::MAX_LIFETIME_SECONDS) {
            return 'lifetime over 120 seconds';
        }
        if (array_key_exists('nbf', $claims) && (!is_int($claims['nbf']) || $claims['nbf'] > $now + self::CLOCK_SKEW_SECONDS)) {
            return 'not valid yet';
        }
        $jti = $claims['jti'] ?? null;
        if (!is_string($jti) || $jti === '' || strlen($jti) > self::MAX_JTI_LENGTH) {
            return 'jti missing';
        }
        if (!$jtis->remember($jti, $now)) {
            return 'jti replayed';
        }
        return null;
    }

    public static function base64Url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /** @return array<string, mixed>|null a JSON object, or null */
    private static function decode(string $segment): ?array
    {
        $json = base64_decode(strtr($segment, '-_', '+/'), true);
        if ($json === false) {
            return null;
        }
        $value = json_decode($json, true, 16);
        return is_array($value) && $value !== [] && !array_is_list($value) ? $value : null;
    }

    /** A single audience, as a string or a one-element list, equal to the registered URL. */
    private static function audienceIs(mixed $aud, string $expected): bool
    {
        if (is_array($aud)) {
            $aud = count($aud) === 1 ? ($aud[0] ?? null) : null;
        }
        return is_string($aud) && hash_equals($expected, $aud);
    }
}
