<?php
/**
 * Application Header & Navigation
 * 
 * Displays navigation menu with role-based links
 * Handles user session display and logout functionality
 * 
 * @package LaundryManagementSystem
 */

// Start session if needed (shared bootstrap: cookie flags + session name)
require_once __DIR__ . '/session.php';

// Load constants
if (!defined('ROLE_ADMIN')) {
  require_once __DIR__ . '/constants.php';
}

// ============================================================================
// GET USER DATA SAFELY
// ============================================================================

$userName = isset($_SESSION['name']) ? htmlspecialchars($_SESSION['name'], ENT_QUOTES, 'UTF-8') : 'Guest';
$userRole = $_SESSION['role'] ?? null;
$isLoggedIn = isset($_SESSION['user_id']);

// Define BASE_URL from the current script path (works at root or in a sub-directory)
if (!defined('BASE_URL')) {
  define('BASE_URL', appBaseUrl());
}

/**
 * Path of the script currently being rendered (used for active-link state).
 */
function currentScriptPath() {
  $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
  return rtrim($script, '/');
}

/**
 * Generate navigation link safely
 * Checks permissions, marks the active page and properly escapes output
 * 
 * @param string $url Relative URL
 * @param string $label Link label
 * @param string|null $icon Optional emoji/icon
 * @param string|null $requiredRole Required role for display (optional)
 */
function navLink($url, $label, $icon = null, $requiredRole = null) {
  global $userRole;
  
  // Check role permission
  if ($requiredRole !== null && $userRole !== $requiredRole) {
    return;
  }
  
  // Build full URL
  $fullUrl = htmlspecialchars(BASE_URL . '/' . ltrim($url, '/'), ENT_QUOTES, 'UTF-8');

  // Active state: does this link point at the page we are on?
  $linkPath = parse_url($fullUrl, PHP_URL_PATH);
  $isActive = is_string($linkPath) && rtrim($linkPath, '/') === currentScriptPath();
  $class = 'nav-link' . ($isActive ? ' is-active' : '');
  $aria = $isActive ? ' aria-current="page"' : '';
  
  // Keep labels as text and render icons from the shared inline SVG set.
  $label = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
  $iconMarkup = $icon ? uiIcon($icon) : '';
  
  // Output link
  echo "<a href=\"{$fullUrl}\" class=\"{$class}\"{$aria}>{$iconMarkup}<span>{$label}</span></a>";
}

?>
<!--
  Navigation fragment.
  This file only emits the <nav> block and is meant to be included inside the
  <body> of a page that already has its own doctype/head. Visual styling comes
  from css/design-system.css (loaded by every theme stylesheet).
-->

<!-- ================================================================
     NAVIGATION HEADER
     ================================================================ -->

<nav class="nav" role="navigation" aria-label="Main navigation">

  <!-- Brand / public home -->
  <a class="nav-brand" href="<?php echo htmlspecialchars(BASE_URL . '/landing.php', ENT_QUOTES, 'UTF-8'); ?>"
     title="Go to the laundry shop home page">
    <span class="nav-brand-logo"><?php echo uiIcon('laundry'); ?></span>
    <span>FreshFold <span class="nav-brand-sub">Laundry</span></span>
  </a>

  <!-- User Display -->
  <div class="nav-user">
    <?php echo $userName; ?>
    <?php if ($isLoggedIn && $userRole): ?>
      <span style="font-size: 11px; opacity: 0.8;">
        (<?php echo ucfirst(htmlspecialchars($userRole, ENT_QUOTES, 'UTF-8')); ?>)
      </span>
    <?php endif; ?>
  </div>

  <!-- Navigation Links -->
  <div class="nav-links">
    <?php if ($isLoggedIn): ?>
      
      <!-- Admin Navigation -->
      <?php if ($userRole === ROLE_ADMIN): ?>
        <?php navLink('admin/dashboard.php', 'Dashboard', 'dashboard', ROLE_ADMIN); ?>
        <?php navLink('admin/manage_orders.php', 'Orders', 'orders', ROLE_ADMIN); ?>
        <?php navLink('admin/create_order.php', 'Create Order', 'plus', ROLE_ADMIN); ?>
        <?php navLink('admin/reports.php', 'Reports', 'chart', ROLE_ADMIN); ?>
        <?php navLink('admin/price_list.php', 'Pricing', 'tag', ROLE_ADMIN); ?>
        <?php navLink('admin/notifications.php', 'Notifications', 'bell', ROLE_ADMIN); ?>
        <?php navLink('admin/manage_users.php', 'Users', 'users', ROLE_ADMIN); ?>
        <?php navLink('admin/manage_admins.php', 'Admins', 'user', ROLE_ADMIN); ?>
      
      <!-- User Navigation -->
      <?php elseif ($userRole === ROLE_USER): ?>
        <?php navLink('user/home.php', 'Home', 'home', ROLE_USER); ?>
        <?php navLink('user/create_order.php', 'New Order', 'plus', ROLE_USER); ?>
        <?php navLink('user/order_status.php', 'Track Order', 'pin', ROLE_USER); ?>
        <?php navLink('user/order_history.php', 'History', 'history', ROLE_USER); ?>
      
      <?php endif; ?>

      <!-- Logout Link -->
      <a href="<?php echo htmlspecialchars(BASE_URL . '/logout.php', ENT_QUOTES, 'UTF-8'); ?>" 
         class="nav-link nav-link-logout" 
         title="Logout from your account">
        <?php echo uiIcon('logout'); ?><span>Logout</span>
      </a>

    <?php else: ?>
      
      <!-- Guest Navigation -->
      <a href="<?php echo htmlspecialchars(BASE_URL . '/landing.php', ENT_QUOTES, 'UTF-8'); ?>" 
         class="nav-link" 
         title="View the shop home page">
        <?php echo uiIcon('home'); ?><span>Home</span>
      </a>

      <a href="<?php echo htmlspecialchars(BASE_URL . '/landing.php', ENT_QUOTES, 'UTF-8'); ?>#how-it-works" 
         class="nav-link" 
         title="See how ordering works">
        <?php echo uiIcon('info'); ?><span>How it works</span>
      </a>

      <a href="<?php echo htmlspecialchars(BASE_URL . '/index.php', ENT_QUOTES, 'UTF-8'); ?>" 
         class="nav-link" 
         title="Login to your account">
        <?php echo uiIcon('login'); ?><span>Login</span>
      </a>

      <a href="<?php echo htmlspecialchars(BASE_URL . '/register.php', ENT_QUOTES, 'UTF-8'); ?>" 
         class="nav-link nav-link-logout" 
         title="Create a new account">
        <?php echo uiIcon('plus'); ?><span>Register</span>
      </a>

    <?php endif; ?>
  </div>

</nav>

<!-- Navigation Divider -->
<hr class="nav-divider">
