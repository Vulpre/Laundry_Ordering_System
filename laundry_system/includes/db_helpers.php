<?php
/**
 * Small database/output helpers shared by the whole app.
 *
 * Guarded with function_exists() because db_connect.php and
 * includes/constants.php are both loaded by several pages.
 * Safe to include more than once.
 */

if (!function_exists('esc')) {
    /**
     * HTML-escape a value for safe output.
     *
     * @param string|null $str
     * @return string
     */
    function esc($str) {
        return htmlspecialchars($str ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}

if (!function_exists('getDatabase')) {
    /**
     * @return mysqli|null
     */
    function getDatabase() {
        global $conn;
        return $conn;
    }
}

if (!function_exists('tableExists')) {
    /**
     * Check that a table exists before querying it (some tables are created
     * lazily by the page that first uses them).
     *
     * @param mysqli $conn
     * @param string $table
     * @return bool
     */
    function tableExists($conn, $table) {
        if (!$conn instanceof mysqli) {
            return false;
        }
        $table = preg_replace('/[^A-Za-z0-9_]/', '', (string) $table);
        if ($table === '') {
            return false;
        }
        $res = $conn->query("SHOW TABLES LIKE '{$table}'");
        return $res && $res->num_rows > 0;
    }
}
