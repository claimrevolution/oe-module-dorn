<?php

/**
 * Push tokens shaped like the Labs API's (WebhookSender.CreateToken): header {"alg":"HS256","typ":"JWT"}; claims iss "labs-api",
 * aud the registered URL, iat, exp = iat + 120 and a jti; HMAC-SHA256 over the UTF-8 bytes of the base64url secret.
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Support;

use OpenEMR\Modules\Dorn\Webhook\WebhookToken;

final class PushTokens
{
    /** base64url of the 32 bytes "for-tests-only-not-a-real-secret": the same form as a real secret (43 characters). */
    public const SECRET = 'Zm9yLXRlc3RzLW9ubHktbm90LWEtcmVhbC1zZWNyZXQ';
    /** base64url of "another-test-secret-of-32-bytes!". */
    public const OTHER_SECRET = 'YW5vdGhlci10ZXN0LXNlY3JldC1vZi0zMi1ieXRlcyE';
    public const URL = 'https://emr.example.com/interface/modules/custom_modules/oe-module-dorn/public/notify.php?site=default';
    public const NOW = 1_800_000_000;

    /**
     * @param array<string, mixed> $claims claims to add or replace; a null value removes the claim
     * @param array<string, mixed> $header header fields to add or replace; a null value removes the field
     */
    public static function mint(array $claims = [], array $header = [], string $secret = self::SECRET): string
    {
        $header = self::withoutNulls(array_merge(['alg' => 'HS256', 'typ' => 'JWT'], $header));
        $claims = self::withoutNulls(array_merge(
            ['iss' => 'labs-api', 'aud' => self::URL, 'iat' => self::NOW, 'exp' => self::NOW + 120, 'jti' => bin2hex(random_bytes(16))],
            $claims
        ));
        $input = WebhookToken::base64Url((string) json_encode($header, JSON_UNESCAPED_SLASHES))
            . '.' . WebhookToken::base64Url((string) json_encode($claims, JSON_UNESCAPED_SLASHES));
        return $input . '.' . WebhookToken::base64Url(hash_hmac('sha256', $input, $secret, true));
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private static function withoutNulls(array $values): array
    {
        return array_filter($values, fn(mixed $value): bool => $value !== null);
    }
}
