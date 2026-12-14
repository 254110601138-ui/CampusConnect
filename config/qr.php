<?php
/**
 * CampusConnect QR helpers.
 *
 * The server secret is stored only in config/qr_secret.php (git-ignored).
 * No token or secret is ever logged or exposed by these functions.
 */

if (!function_exists('ccqr_secret')) {
    function ccqr_secret()
    {
        static $secret = null;

        if ($secret === null) {
            $secret = require __DIR__ . '/qr_secret.php';

            if (!is_string($secret) || strlen($secret) < 32) {
                throw new RuntimeException('QR secret unavailable.');
            }
        }

        return $secret;
    }
}

if (!function_exists('ccqr_token')) {
    /**
     * Deterministic, unique token for one registration id.
     * Requires the private server secret; cannot be derived from the id alone.
     */
    function ccqr_token($registrationId)
    {
        return hash_hmac('sha256', (string)(int)$registrationId, ccqr_secret());
    }
}

if (!function_exists('ccqr_hash')) {
    /**
     * Hash stored in registrations.qr_code. Raw tokens are never stored.
     */
    function ccqr_hash($token)
    {
        return hash('sha256', (string)$token);
    }
}

if (!function_exists('ccqr_valid_token')) {
    /**
     * Accepts only a 64-character lowercase hexadecimal token.
     */
    function ccqr_valid_token($token)
    {
        return is_string($token) && preg_match('/^[0-9a-f]{64}$/', $token) === 1;
    }
}
