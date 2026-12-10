<?php
// Smoke test: redeclare guards, BASE_URL detection, password helpers, session bootstrap.
error_reporting(E_ALL);
ini_set('display_errors', '1');

$_SERVER['SCRIPT_NAME']   = '/laundry_system/admin/dashboard.php';
$_SERVER['HTTP_HOST']     = 'example.com';
$_SERVER['HTTPS']         = 'off';
$_SERVER['REMOTE_ADDR']   = '127.0.0.1';
$_SERVER['PHP_SELF']      = '/laundry_system/admin/dashboard.php';
$_SERVER['HTTP_USER_AGENT'] = 'smoke-test';

require __DIR__ . '/laundry_system/includes/session.php';     // starts session
require __DIR__ . '/laundry_system/includes/db_helpers.php';  // esc() without a DB connection
require __DIR__ . '/laundry_system/includes/passwords.php';   // password helpers without a DB connection
require __DIR__ . '/laundry_system/includes/constants.php';   // second load (redeclare check)
require __DIR__ . '/laundry_system/includes/security.php';    // loads constants again (guard check)
require __DIR__ . '/laundry_system/includes/header.php';      // nav fragment (outputs HTML)

echo "\n--- TESTS ---\n";
echo 'BASE_URL=' . BASE_URL . "\n";
echo 'esc=' . esc('<b>"x"</b>') . "\n";

$hash = hashPassword('Secret123');
echo 'modern_hash_prefix=' . substr($hash, 0, 4) . "\n";
echo 'verify_modern=' . (verifyPassword($hash, 'Secret123') ? 'ok' : 'FAIL') . "\n";
echo 'verify_legacy=' . (verifyPassword(hash('sha256', 'Secret123'), 'Secret123') ? 'ok' : 'FAIL') . "\n";
echo 'verify_wrong=' . (verifyPassword($hash, 'nope') ? 'FAIL' : 'ok') . "\n";
echo 'verify_empty=' . (verifyPassword('', 'x') ? 'FAIL' : 'ok') . "\n";
echo 'needs_rehash_legacy=' . (passwordNeedsRehash(hash('sha256', 'Secret123')) ? 'ok' : 'FAIL') . "\n";
echo 'needs_rehash_modern=' . (passwordNeedsRehash($hash) ? 'FAIL' : 'ok') . "\n";
echo 'session_name=' . session_name() . "\n";
echo 'session_status=' . session_status() . "\n";

// CSRF helpers
$token = getCsrfToken();
echo 'csrf_token_len=' . strlen($token) . "\n";
$_SESSION['csrf_token'] = $token;
echo 'csrf_valid=' . (validateCsrfToken($token) ? 'ok' : 'FAIL') . "\n";
echo 'csrf_bad=' . (validateCsrfToken('deadbeef') ? 'FAIL' : 'ok') . "\n";
echo 'rate_limit=' . (checkRateLimit('t', 2, 60) && checkRateLimit('t', 2, 60) ? 'ok' : 'FAIL') . "\n";
echo 'rate_limit_exceeded=' . (checkRateLimit('t', 2, 60) ? 'FAIL' : 'ok') . "\n";

// appBaseUrl variants
$cases = [
    '/index.php' => '',
    '/laundry_system/index.php' => '/laundry_system',
    '/admin/dashboard.php' => '',
    '/laundry_system/admin/dashboard.php' => '/laundry_system',
    '/laundry_system/user/home.php' => '/laundry_system',
    '/sub/dir/admin/dashboard.php' => '/sub/dir',
];
foreach ($cases as $script => $expected) {
    $_SERVER['SCRIPT_NAME'] = $script;
    $base = parse_url(appBaseUrl(), PHP_URL_PATH) ?: '';
    echo ($base === $expected ? 'ok  ' : 'FAIL') . " $script -> '$base' (expected '$expected')\n";
}
