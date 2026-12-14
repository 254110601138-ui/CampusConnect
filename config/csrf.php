<?php

/**
 * CampusConnect - shared CSRF token helper.
 *
 * Tokens are stored only in the session, are never placed in URLs or logs,
 * and are compared with a timing-safe hash_equals() check.
 *
 * This file is a helper only: it does not perform any database operation
 * and does not change any existing session behaviour.
 */

require_once __DIR__ . '/session.php';

if (!function_exists('ccsrf_token')) {

    /**
     * Return the current session CSRF token, creating a secure one if needed.
     *
     * @return string 64-character hexadecimal token
     */
    function ccsrf_token()
    {
        $current = $_SESSION['cc_csrf_token'] ?? null;

        if (
            !is_string($current) ||
            strlen($current) !== 64 ||
            !ctype_xdigit($current)
        ) {
            $current = bin2hex(random_bytes(32));
            $_SESSION['cc_csrf_token'] = $current;
        }

        return $current;
    }
}

if (!function_exists('ccsrf_validate')) {

    /**
     * Validate a submitted token against the current session token.
     *
     * Rejects missing, empty, malformed, and invalid tokens.
     *
     * @param mixed $token
     * @return bool
     */
    function ccsrf_validate($token)
    {
        if (!is_string($token) || $token === '') {
            return false;
        }

        if (strlen($token) !== 64 || !ctype_xdigit($token)) {
            return false;
        }

        $stored = $_SESSION['cc_csrf_token'] ?? null;

        if (!is_string($stored) || strlen($stored) !== 64 || !ctype_xdigit($stored)) {
            return false;
        }

        return hash_equals($stored, $token);
    }
}

if (!function_exists('ccsrf_rotate')) {

    /**
     * Replace the session token with a new secure random value.
     *
     * @return string the new 64-character hexadecimal token
     */
    function ccsrf_rotate()
    {
        $token = bin2hex(random_bytes(32));
        $_SESSION['cc_csrf_token'] = $token;

        return $token;
    }
}
