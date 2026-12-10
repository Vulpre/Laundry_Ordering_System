<?php
/**
 * Database Connection & Utility Functions
 * InfinityFree – PRODUCTION READY
 *
 * Load order note: this file may be loaded before or after includes/constants.php.
 * Both define esc(), so both are guarded with function_exists() to avoid a
 * fatal "Cannot redeclare esc()" error.
 */

// ============================================================================
// SESSION BOOTSTRAP (identical settings on every page)
// ============================================================================

require_once __DIR__ . '/includes/session.php';

// ============================================================================
// DATABASE CONFIGURATION
//
// Resolution order: environment variable > includes/config.local.php > fail.
// config.local.php is git-ignored and must return an associative array, e.g.
//   return ['DB_HOST' => '...', 'DB_USER' => '...', 'DB_PASS' => '...', 'DB_NAME' => '...'];
// ============================================================================

$localConfig = __DIR__ . '/includes/config.local.php';
$local = [];
if (file_exists($localConfig)) {
    $loaded = require $localConfig;
    if (is_array($loaded)) {
        $local = $loaded;
    }
}

$dbHost = getenv('DB_HOST') ?: ($local['DB_HOST'] ?? '');
$dbUser = getenv('DB_USER') ?: ($local['DB_USER'] ?? '');
$dbPass = getenv('DB_PASS') !== false && getenv('DB_PASS') !== '' ? getenv('DB_PASS') : ($local['DB_PASS'] ?? '');
$dbName = getenv('DB_NAME') ?: ($local['DB_NAME'] ?? '');
$dbCharset = getenv('DB_CHARSET') ?: ($local['DB_CHARSET'] ?? 'utf8mb4');

// Disable debug mode for production by default
define('DB_DEBUG', getenv('DB_DEBUG') === 'true');

if ($dbHost === '' || $dbUser === '' || $dbName === '') {
    if (DB_DEBUG) {
        die("❌ Database configuration missing. Create laundry_system/includes/config.local.php " .
            "returning DB_HOST, DB_USER, DB_PASS and DB_NAME, or set them as environment variables.");
    }
    die("❌ Unable to connect to database.");
}

define('DB_HOST', $dbHost);
define('DB_USER', $dbUser);
define('DB_PASS', $dbPass);
define('DB_NAME', $dbName);
define('DB_CHARSET', $dbCharset);

// ============================================================================
// DATABASE CONNECTION
// ============================================================================

try {
    // Suppress errors for deployment, handle via exceptions
    $conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

    if ($conn->connect_error) {
        throw new Exception($conn->connect_error);
    }

    if (!$conn->set_charset(DB_CHARSET)) {
        throw new Exception($conn->error);
    }

    // Ensure connection is accessible globally for legacy code that expects $conn
    $GLOBALS['conn'] = $conn;

} catch (Exception $e) {
    if (DB_DEBUG) {
        die("❌ Database Connection Error: " . $e->getMessage());
    } else {
        // Generic error for production
        die("❌ Unable to connect to database.");
    }
}

// ============================================================================
// HELPER FUNCTIONS
// ============================================================================

require_once __DIR__ . '/includes/db_helpers.php';

// ============================================================================
// PASSWORD HELPERS (bcrypt/argon2, with legacy sha256 upgrade support)
// ============================================================================

require_once __DIR__ . '/includes/passwords.php';

// Close DB on shutdown
register_shutdown_function(function () {
    global $conn;
    if ($conn instanceof mysqli) {
        @$conn->close();
    }
});
?>
