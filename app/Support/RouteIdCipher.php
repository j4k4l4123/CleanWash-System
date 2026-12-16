<?php

namespace App\Support;

class RouteIdCipher
{
    private const CIPHER = 'aes-256-cbc';
    private const IV_LENGTH = 16;
    private const MAC_LENGTH = 12;

    /**
     * Encrypt a model route ID scoped to a specific class/scope.
     */
    public static function encode(string $scope, int|string $id): string
    {
        $key = self::resolveKey();
        $payload = "{$scope}:{$id}";
        $iv = substr(hash_hmac('sha256', "iv|{$payload}", $key, true), 0, self::IV_LENGTH);
        $ciphertext = openssl_encrypt($payload, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv);

        if ($ciphertext === false) {
            throw new \RuntimeException('Failed to encrypt route identifier.');
        }

        $mac = substr(hash_hmac('sha256', $iv.$ciphertext, $key, true), 0, self::MAC_LENGTH);

        return rtrim(strtr(base64_encode($iv.$mac.$ciphertext), '+/', '-_'), '=');
    }

    /**
     * Decrypt and verify an encrypted route token for the given scope.
     */
    public static function decode(string $scope, string $token): ?string
    {
        if (! preg_match('/^[A-Za-z0-9_-]+$/', $token)) {
            return null;
        }

        $padded = strtr($token, '-_', '+/');
        $remainder = strlen($padded) % 4;
        if ($remainder !== 0) {
            $padded .= str_repeat('=', 4 - $remainder);
        }

        $raw = base64_decode($padded, true);
        if ($raw === false || strlen($raw) < (self::IV_LENGTH + self::MAC_LENGTH + 16)) {
            return null;
        }

        $iv = substr($raw, 0, self::IV_LENGTH);
        $mac = substr($raw, self::IV_LENGTH, self::MAC_LENGTH);
        $ciphertext = substr($raw, self::IV_LENGTH + self::MAC_LENGTH);

        $key = self::resolveKey();
        $expectedMac = substr(hash_hmac('sha256', $iv.$ciphertext, $key, true), 0, self::MAC_LENGTH);

        if (! hash_equals($expectedMac, $mac)) {
            return null;
        }

        $plaintext = openssl_decrypt($ciphertext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv);
        if ($plaintext === false) {
            return null;
        }

        $prefix = "{$scope}:";
        if (! str_starts_with($plaintext, $prefix)) {
            return null;
        }

        $id = substr($plaintext, strlen($prefix));

        return $id !== '' ? $id : null;
    }

    private static function resolveKey(): string
    {
        $rawKey = (string) config('app.key', '');

        if (str_starts_with($rawKey, 'base64:')) {
            $decoded = base64_decode(substr($rawKey, 7), true);
            if ($decoded !== false && strlen($decoded) >= 32) {
                return substr($decoded, 0, 32);
            }
        }

        if (strlen($rawKey) === 32) {
            return $rawKey;
        }

        return hash('sha256', $rawKey, true);
    }
}
