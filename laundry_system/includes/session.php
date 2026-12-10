<?php
/**
 * Secure session bootstrap.
 *
 * Include this file BEFORE any session_start(). It applies identical cookie
 * and session settings on every page (login, admin, user, logout) so the
 * session cookie name and flags never differ between pages.
 *
 * Safe to include multiple times.
 */

if (session_status() === PHP_SESSION_NONE) {
    // Constants provide SESSION_TIMEOUT (guarded, cheap to load)
    if (!defined('SESSION_TIMEOUT')) {
        require_once __DIR__ . '/constants.php';
    }

    ini_set('session.cookie_httponly', 1);
    ini_set('session.cookie_secure', (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 1 : 0);
    ini_set('session.use_strict_mode', 1);
    ini_set('session.cookie_samesite', 'Strict');
    ini_set('session.gc_maxlifetime', SESSION_TIMEOUT);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.name', 'LAUNDRY_SESSION');

    @session_start();
}
