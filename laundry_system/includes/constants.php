<?php

if (!defined('LAUNDRY_CONSTANTS_LOADED')) {
    define('LAUNDRY_CONSTANTS_LOADED', true);
    
    define('SESSION_TIMEOUT', 3600);
    define('CSRF_TOKEN_LENGTH', 32);
    
    define('ROLE_ADMIN', 'admin');
    define('ROLE_USER', 'user');
    
    define('ORDER_STATUS_PENDING', 'Pending');
    define('ORDER_STATUS_IN_PROGRESS', 'In Progress');
    define('ORDER_STATUS_READY', 'Ready');
    define('ORDER_STATUS_PICKUP', 'Pickup');
    define('ORDER_STATUS_ARCHIVED', 'Archived');
    
    define('VALID_ORDER_STATUSES', [
        ORDER_STATUS_PENDING,
        ORDER_STATUS_IN_PROGRESS,
        ORDER_STATUS_READY,
        ORDER_STATUS_PICKUP,
        ORDER_STATUS_ARCHIVED
    ]);
    
    define('PAYMENT_STATUS_PAID', 'Paid');
    define('PAYMENT_STATUS_UNPAID', 'Unpaid');
    define('PAYMENT_STATUS_PARTIAL', 'Partial');
    
    define('VALID_PAYMENT_STATUSES', [
        PAYMENT_STATUS_PAID,
        PAYMENT_STATUS_UNPAID,
        PAYMENT_STATUS_PARTIAL
    ]);
    
    define('SERVICE_MODE_REGULAR', 'Regular');
    define('SERVICE_MODE_EXPRESS', 'Express');
    
    define('VALID_SERVICE_MODES', [
        SERVICE_MODE_REGULAR,
        SERVICE_MODE_EXPRESS
    ]);
    
    define('NOTIF_TYPE_ORDER', 'order');
    define('NOTIF_TYPE_PAYMENT', 'payment');
    define('NOTIF_TYPE_SYSTEM', 'system');
    define('NOTIF_TYPE_ALERT', 'alert');
    define('NOTIF_TYPE_SUCCESS', 'success');
    define('NOTIF_TYPE_INFO', 'info');
    
    /**
     * Build the application base URL from the current script path.
     *
     * Works whether the app is deployed at the domain root or inside a
     * sub-directory such as /laundry_system, and regardless of whether the
     * current script lives in the root, /admin, /user or /includes.
     *
     * @return string e.g. "https://example.com" or "https://example.com/laundry_system"
     */
    function appBaseUrl() {
        $script = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
        $dir = str_replace('\\', '/', dirname($script));

        $segments = array_values(array_filter(explode('/', $dir), function ($s) {
            return $s !== '';
        }));

        // Page lives in a sub-folder of the app -> drop that folder name.
        if ($segments && in_array(end($segments), ['admin', 'user', 'includes', 'css'], true)) {
            array_pop($segments);
        }

        $path = '/' . implode('/', $segments);
        if ($path === '/') {
            $path = '';
        }

        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

        return $protocol . $host . $path;
    }

    if (!defined('BASE_URL')) {
        define('BASE_URL', appBaseUrl());
    }

    /* ------------------------------------------------------------------------
     * Order status presentation
     *
     * The stored status values (Pending / In Progress / Ready / Pickup) are
     * kept exactly as-is so data, queries and behaviour never change — these
     * helpers only control how a status is SHOWN to people: a friendly label,
     * a glyph and a badge class. Every badge pairs the glyph with the text so
     * the meaning never depends on colour alone.
     * --------------------------------------------------------------------- */
    if (!function_exists('orderStatusInfo')) {
        function orderStatusInfo($status) {
            static $map = [
                'Pending'     => ['label' => 'Received',  'icon' => 'received', 'class' => 'st-received'],
                'In Progress' => ['label' => 'Washing',   'icon' => 'wash', 'class' => 'st-washing'],
                'Ready'       => ['label' => 'Ready',     'icon' => 'check', 'class' => 'st-ready'],
                'Pickup'      => ['label' => 'Picked up', 'icon' => 'box', 'class' => 'st-picked'],
                'Archived'    => ['label' => 'Archived',  'icon' => 'history', 'class' => 'st-archived'],
            ];
            $status = (string) $status;
            return $map[$status] ?? ['label' => $status, 'icon' => '•', 'class' => 'st-received'];
        }
    }

    if (!function_exists('orderStatusLabel')) {
        function orderStatusLabel($status) {
            return orderStatusInfo($status)['label'];
        }
    }

    if (!function_exists('orderStatusBadge')) {
        /**
         * Render a status badge: glyph + text (+ optional "just changed"
         * motion class for the washer-spin / checkmark animations).
         */
        function orderStatusBadge($status, $extraClass = '') {
            $info = orderStatusInfo($status);
            $extra = $extraClass !== '' ? ' ' . trim((string) $extraClass) : '';
            $label = esc($info['label']);
            $icon = '<span class="badge-icon" aria-hidden="true">' . uiIcon($info['icon']) . '</span>';
            return '<span class="badge ' . $info['class'] . $extra . '">' . $icon . ' ' . $label . '</span>';
        }
    }

    if (!function_exists('paymentStatusClass')) {
        /** Badge class for a payment status (Paid / Unpaid / Partial). */
        function paymentStatusClass($status) {
            $map = [
                'Paid'    => 'pay-paid',
                'Unpaid'  => 'pay-unpaid',
                'Partial' => 'pay-partial',
            ];
            return $map[(string) $status] ?? 'pay-unpaid';
        }
    }
    
    define('MIN_PASSWORD_LENGTH', 8);
    define('MAX_ORDER_AMOUNT', 100000);
    define('MAX_QUANTITY', 1000);
    define('MAX_NAME_LENGTH', 255);
    define('MAX_EMAIL_LENGTH', 254);
    define('MAX_NOTES_LENGTH', 1000);
    
    define('RATE_LIMIT_LOGIN', 5);
    define('RATE_LIMIT_REGISTER', 3);
    define('RATE_LIMIT_ORDER', 10);
    define('RATE_LIMIT_WINDOW', 60);
}

if (!function_exists('esc')) {
    function esc($str) {
        return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('uiIcon')) {
    /** Render a compact, consistent stroke icon from the shared inline icon set. */
    function uiIcon($name, $class = 'ui-icon') {
        static $paths = [
            'laundry' => '<path d="M3 7h18l-2 14H5L3 7Z"/><path d="M3 7 5 3h14l2 4M8 11h8M9 15h6"/>',
            'dashboard' => '<rect x="3" y="3" width="8" height="8" rx="1"/><rect x="13" y="3" width="8" height="5" rx="1"/><rect x="13" y="10" width="8" height="11" rx="1"/><rect x="3" y="13" width="8" height="8" rx="1"/>',
            'orders' => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
            'plus' => '<path d="M12 5v14M5 12h14"/>',
            'chart' => '<path d="M3 3v18h18M7 14l4-4 4 3 6-7"/>',
            'tag' => '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8Z"/><circle cx="7.5" cy="7.5" r="1"/>',
            'bell' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>',
            'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M10 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM20 8v6M23 11h-6"/>',
            'user' => '<circle cx="12" cy="8" r="4"/><path d="M5 21a7 7 0 0 1 14 0"/>',
            'home' => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-6v-7h-4v7H4a1 1 0 0 1-1-1V10Z"/>',
            'pin' => '<path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2"/>',
            'history' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/>',
            'logout' => '<path d="M10 17l5-5-5-5M15 12H3M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/>',
            'login' => '<path d="M14 17l5-5-5-5M19 12H5M12 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h6"/>',
            'info' => '<circle cx="12" cy="12" r="10"/><path d="M12 11v5M12 8h.01"/>',
            'check' => '<path d="m5 12 4 4L19 6"/>',
            'received' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>',
            'wash' => '<circle cx="12" cy="13" r="7"/><path d="M5 6h14M8 3l2 3m4-3 2 3"/>',
            'box' => '<path d="m12 3 9 5-9 5-9-5 9-5ZM3 8v9l9 5 9-5V8M12 13v9"/>',
            'clock' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
            'card' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
            'location' => '<path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2"/>',
            'phone' => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2A19.8 19.8 0 0 1 3.1 5.2 2 2 0 0 1 5.1 3h3a2 2 0 0 1 2 1.7l.5 3a2 2 0 0 1-.6 1.7L8.1 11a16 16 0 0 0 4.9 4.9l1.6-1.9a2 2 0 0 1 1.7-.6l3 .5a2 2 0 0 1 1.7 2Z"/>',
            'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
            'globe' => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 0 1 0 20M12 2a15 15 0 0 0 0 20"/>',
        ];
        $path = $paths[$name] ?? $paths['info'];
        $safeClass = preg_replace('/[^a-zA-Z0-9 _-]/', '', (string) $class);
        return '<svg class="' . $safeClass . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $path . '</svg>';
    }
}

?>
