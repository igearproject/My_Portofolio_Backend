<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;

class VerificationToken
{
    /**
     * Prefix for URL-safe verification tokens. It allows the verifier to
     * distinguish new tokens from legacy encrypted tokens that were put
     * directly into the URL.
     */
    public const PREFIX = 'v2.';

    /**
     * Encrypt the email token and make the result safe to use as a single
     * URL path segment. Laravel's encrypted payload is base64 and may contain
     * "/", "+", and "=" which break route parameters and links.
     */
    public static function encode(string $token): string
    {
        $encrypted = Crypt::encryptString($token);
        $encoded = rtrim(strtr(base64_encode($encrypted), '+/', '-_'), '=');

        return self::PREFIX.$encoded;
    }

    /**
     * Decode a verification token. New tokens use the URL-safe format,
     * while tokens generated before this change are still accepted.
     */
    public static function decode(string $value): ?string
    {
        if (! str_starts_with($value, self::PREFIX)) {
            return Crypt::decryptString($value);
        }

        $encoded = substr($value, strlen(self::PREFIX));
        $normalized = strtr($encoded, '-_', '+/');
        $padding = strlen($normalized) % 4;

        if ($padding > 0) {
            $normalized .= str_repeat('=', 4 - $padding);
        }

        $encrypted = base64_decode($normalized, true);

        if ($encrypted === false) {
            return null;
        }

        return Crypt::decryptString($encrypted);
    }
}
