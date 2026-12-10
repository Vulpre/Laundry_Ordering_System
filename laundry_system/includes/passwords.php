<?php
/**
 * Password hashing helpers.
 *
 * Uses bcrypt/argon2 via password_hash(). Legacy accounts still store an
 * unsalted SHA-256 hash, so verifyPassword() accepts those too, and
 * passwordNeedsRehash() tells the login flow when to upgrade the stored hash.
 *
 * No dependencies - safe to include from anywhere.
 */

if (!function_exists('hashPassword')) {
    /**
     * Hash a plaintext password with the strongest available algorithm.
     *
     * @param string $password
     * @return string
     */
    function hashPassword($password) {
        return password_hash($password, PASSWORD_DEFAULT);
    }
}

if (!function_exists('verifyPassword')) {
    /**
     * Verify a plaintext password against the stored hash.
     * Supports modern password_hash() values and legacy sha256() hex values.
     *
     * @param string $storedHash
     * @param string $password
     * @return bool
     */
    function verifyPassword($storedHash, $password) {
        if (!is_string($storedHash) || $storedHash === '') {
            return false;
        }

        if (password_verify($password, $storedHash)) {
            return true;
        }

        // Legacy: 64-char hex = unsalted sha256()
        if (strlen($storedHash) === 64 && ctype_xdigit($storedHash)) {
            return hash_equals($storedHash, hash('sha256', $password));
        }

        return false;
    }
}

if (!function_exists('passwordNeedsRehash')) {
    /**
     * True when the stored hash should be upgraded to the current algorithm.
     *
     * @param string $storedHash
     * @return bool
     */
    function passwordNeedsRehash($storedHash) {
        if (!is_string($storedHash) || $storedHash === '') {
            return true;
        }
        if (strlen($storedHash) === 64 && ctype_xdigit($storedHash)) {
            return true; // legacy sha256
        }
        return password_needs_rehash($storedHash, PASSWORD_DEFAULT);
    }
}
