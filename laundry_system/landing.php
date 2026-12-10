<?php
/**
 * Public landing page for the laundry shop.
 *
 * Design-only entry point: it introduces the shop, shows services & pricing,
 * explains how ordering works, and points visitors into the existing ordering
 * flow (register -> create order). It does not change any behaviour or data.
 *
 * Shop details below are realistic placeholders — edit them here to publish
 * the real business information.
 */

require_once __DIR__ . '/includes/security.php';

/* ---------------------------------------------------------------------------
 * Placeholder shop details (replace with the real business information)
 * ------------------------------------------------------------------------ */
$shop = [
    'name'     => 'FreshFold Laundry',
    'tagline'  => 'Fresh clothes, zero hassle.',
    'address'  => '123 Sampaguita Street, Brgy. San Isidro, Quezon City 1101, Philippines',
    'phone'    => '+63 917 555 0142',
    'email'    => 'hello@freshfoldlaundry.ph',
    'facebook' => 'facebook.com/freshfoldlaundry',
    'hours'    => [
        ['days' => 'Monday – Friday', 'open' => '7:00 AM', 'close' => '8:00 PM', 'from' => 7 * 60,  'to' => 20 * 60],
        ['days' => 'Saturday',        'open' => '8:00 AM', 'close' => '8:00 PM', 'from' => 8 * 60,  'to' => 20 * 60],
        ['days' => 'Sunday',          'open' => '9:00 AM', 'close' => '6:00 PM', 'from' => 9 * 60,  'to' => 18 * 60],
    ],
];

/* Services & prices mirror the ordering flow (admin/user create_order.php) so
   the published prices are always the ones customers are actually charged. */
$services = [
    ['name' => 'Regular Clothes',      'price' => 60,  'unit' => 'kg',     'desc' => 'Wash + Dry + Iron',            'icon' => 'laundry'],
    ['name' => 'Delicate Fabrics',     'price' => 80,  'unit' => 'kg',     'desc' => 'Special care + Dry + Iron',    'icon' => 'check'],
    ['name' => 'Beddings (Queen)',     'price' => 200, 'unit' => 'set',    'desc' => 'Sheets, pillowcases, covers',  'icon' => 'box'],
    ['name' => 'Beddings (King)',      'price' => 250, 'unit' => 'set',    'desc' => 'Sheets, pillowcases, covers',  'icon' => 'box'],
    ['name' => 'Comforter (Single)',   'price' => 150, 'unit' => 'piece',  'desc' => 'Wash + Dry',                   'icon' => 'box'],
    ['name' => 'Comforter (Double)',   'price' => 200, 'unit' => 'piece',  'desc' => 'Wash + Dry',                   'icon' => 'box'],
    ['name' => 'Blanket',              'price' => 120, 'unit' => 'piece',  'desc' => 'Wash + Dry',                   'icon' => 'laundry'],
    ['name' => 'Curtains (per panel)', 'price' => 100, 'unit' => 'panel',  'desc' => 'Wash + Dry + Iron',            'icon' => 'home'],
    ['name' => 'Table Cloth',          'price' => 80,  'unit' => 'piece',  'desc' => 'Wash + Dry + Iron',            'icon' => 'laundry'],
    ['name' => 'Towels (Bath)',        'price' => 30,  'unit' => 'piece',  'desc' => 'Wash + Dry + Fold',            'icon' => 'check'],
];

/* Optional: pull the live base-rate pricing from the database when available.
   A short connection timeout plus try/catch guards this so the public page
   still renders (with the placeholder rates) when the database is down. */
$priceList = null;
$dbConfigured = (getenv('DB_HOST') && getenv('DB_USER') && getenv('DB_NAME'))
    || file_exists(__DIR__ . '/includes/config.local.php');
if ($dbConfigured && function_exists('mysqli_init')) {
    $cfg = [];
    if (file_exists(__DIR__ . '/includes/config.local.php')) {
        $loaded = require __DIR__ . '/includes/config.local.php';
        if (is_array($loaded)) {
            $cfg = $loaded;
        }
    }
    $dbHost = getenv('DB_HOST') ?: ($cfg['DB_HOST'] ?? '');
    $dbUser = getenv('DB_USER') ?: ($cfg['DB_USER'] ?? '');
    $dbPass = (getenv('DB_PASS') !== false && getenv('DB_PASS') !== '') ? getenv('DB_PASS') : ($cfg['DB_PASS'] ?? '');
    $dbName = getenv('DB_NAME') ?: ($cfg['DB_NAME'] ?? '');
    $dbChar = getenv('DB_CHARSET') ?: ($cfg['DB_CHARSET'] ?? 'utf8mb4');

    if ($dbHost !== '' && $dbUser !== '' && $dbName !== '') {
        $probe = null;
        try {
            mysqli_report(MYSQLI_REPORT_OFF);
            $probe = mysqli_init();
            if ($probe) {
                @mysqli_options($probe, MYSQLI_OPT_CONNECT_TIMEOUT, 2);
                if (@mysqli_real_connect($probe, $dbHost, $dbUser, $dbPass, $dbName)) {
                    @$probe->set_charset($dbChar);
                    $hasTable = @$probe->query("SHOW TABLES LIKE 'price_list'");
                    if ($hasTable && $hasTable->num_rows > 0) {
                        $res = @$probe->query("SELECT * FROM price_list ORDER BY id DESC LIMIT 1");
                        if ($res) {
                            $priceList = $res->fetch_assoc() ?: null;
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            $priceList = null;
        }
        if ($probe instanceof mysqli) {
            @$probe->close();
        }
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    }
}

/* "Open now" indicator based on the hours above. */
$nowMinutes = ((int) date('H')) * 60 + (int) date('i');
$todayIndex = ((int) date('N')) - 1; // 1 = Monday .. 7 = Sunday
$openNow = false;
if ($todayIndex <= 4) {
    $openNow = $nowMinutes >= $shop['hours'][0]['from'] && $nowMinutes <= $shop['hours'][0]['to'];
} elseif ($todayIndex === 5) {
    $openNow = $nowMinutes >= $shop['hours'][1]['from'] && $nowMinutes <= $shop['hours'][1]['to'];
} else {
    $openNow = $nowMinutes >= $shop['hours'][2]['from'] && $nowMinutes <= $shop['hours'][2]['to'];
}

/* Main call to action — always leads into the existing ordering flow. */
$loggedIn = isset($_SESSION['user_id']);
if ($loggedIn && ($_SESSION['role'] ?? '') === 'admin') {
    $orderUrl = 'admin/create_order.php';
    $orderLabel = 'Create an Order';
} elseif ($loggedIn) {
    $orderUrl = 'user/create_order.php';
    $orderLabel = 'Place an Order';
} else {
    $orderUrl = 'register.php';
    $orderLabel = 'Place an Order';
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="<?= htmlspecialchars($shop['name']) ?> — wash, dry and fold laundry service. Order online and track every step from Received to Picked up.">
  <meta name="theme-color" content="#08243c">
  <title><?= htmlspecialchars($shop['name']) ?> — Fresh Clothes, Zero Hassle</title>
  <link rel="stylesheet" href="css/design-system.css">
  <link rel="stylesheet" href="css/landing.css">
</head>
<body class="landing">
  <a class="skip-link" href="#main">Skip to main content</a>

  <!-- ============================ NAVIGATION ============================ -->
  <nav class="nav lp-nav" aria-label="Primary">
    <a class="nav-brand" href="landing.php">
      <span class="nav-brand-logo"><?= uiIcon('laundry') ?></span>
      <span>FreshFold <span class="nav-brand-sub">Laundry</span></span>
    </a>

    <div class="nav-links">
      <a class="nav-link" href="#services">Services</a>
      <a class="nav-link" href="#how-it-works">How it works</a>
      <a class="nav-link" href="#hours">Hours</a>
      <a class="nav-link" href="#contact">Contact</a>
      <?php if ($loggedIn): ?>
        <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
          <a class="nav-link" href="admin/dashboard.php">Dashboard</a>
        <?php else: ?>
          <a class="nav-link" href="user/home.php">My account</a>
        <?php endif; ?>
      <?php else: ?>
        <a class="nav-link" href="index.php">Login</a>
        <a class="nav-link nav-link-logout" href="register.php">Register</a>
      <?php endif; ?>
      <a class="btn btn-accent btn-sm lp-nav-cta" href="<?= htmlspecialchars($orderUrl) ?>"><?= htmlspecialchars($orderLabel) ?></a>
    </div>
  </nav>

  <main id="main">
    <!-- ============================== HERO ============================== -->
    <header class="lp-hero">
      <div class="bubbles" aria-hidden="true">
        <span></span><span></span><span></span><span></span><span></span><span></span>
      </div>

      <div class="lp-hero-inner">
        <p class="lp-eyebrow">
          <span class="lp-open <?= $openNow ? 'is-open' : '' ?>">
            <span class="lp-open-dot" aria-hidden="true"></span>
            <?= $openNow ? 'Open now' : 'Closed now' ?>
          </span>
          Walk-in or order online
        </p>

        <h1>Fresh clothes,<br><span class="lp-accent-text">zero hassle.</span></h1>

        <p class="lp-hero-lead">
          Drop off your laundry or place an order online — we wash, dry, fold and
          press it, then tell you the moment it is ready. Follow every order from
          <strong>Received</strong> to <strong>Picked up</strong>.
        </p>

        <div class="lp-hero-actions">
          <a class="btn btn-accent btn-lg lp-ripple" href="<?= htmlspecialchars($orderUrl) ?>">
            <?= htmlspecialchars($orderLabel) ?>
          </a>
          <a class="btn btn-ghost btn-lg" href="#services">See services &amp; pricing</a>
        </div>

        <p class="lp-hero-note">
          <?= $loggedIn
              ? 'You are signed in — your order will be saved to your account.'
              : 'New here? Creating an account takes less than a minute.' ?>
        </p>

        <ul class="lp-hero-points">
          <li><?= uiIcon('clock') ?> Express ready in 24 hours</li>
          <li><?= uiIcon('pin') ?> Live order tracking</li>
          <li><?= uiIcon('card') ?> Pay when you pick up</li>
        </ul>
      </div>
    </header>

    <!-- ========================= SERVICES & PRICING ===================== -->
    <section class="lp-section" id="services" aria-labelledby="services-title">
      <div class="lp-container">
        <div class="lp-section-head">
          <p class="lp-kicker">Services &amp; pricing</p>
          <h2 id="services-title">Simple prices, no surprises</h2>
          <p class="lp-section-lead">
            Everything below is priced the same way as the in-store menu. Prices are
            in Philippine pesos and include the service shown.
          </p>
        </div>

        <div class="lp-grid lp-grid-services">
          <?php foreach ($services as $service): ?>
            <article class="lp-service hover-lift">
              <div class="lp-service-top">
                <span class="lp-service-icon"><?= uiIcon($service['icon']) ?></span>
                <h3><?= htmlspecialchars($service['name']) ?></h3>
              </div>
              <p class="lp-service-desc"><?= htmlspecialchars($service['desc']) ?></p>
              <p class="lp-service-price">
                ₱<?= number_format((float) $service['price'], 0) ?>
                <span class="lp-service-unit">/ <?= htmlspecialchars($service['unit']) ?></span>
              </p>
            </article>
          <?php endforeach; ?>
        </div>

        <div class="lp-note">
          <h3>Weight-based wash, dry &amp; fold</h3>
          <?php if ($priceList): ?>
            <p>
              Base rate <strong>₱<?= number_format((float) $priceList['base_price'], 2) ?></strong> for up to 6kg,
              then <strong>₱<?= number_format((float) ($priceList['price_per_kg_excess'] ?? 0), 2) ?></strong> per extra kg.
              Drying <strong>₱<?= number_format((float) ($priceList['price_dry'] ?? 0), 2) ?></strong> ·
              Ironing <strong>₱<?= number_format((float) ($priceList['price_iron'] ?? 0), 2) ?></strong>.
            </p>
          <?php else: ?>
            <p>
              Base rate <strong>₱180.00</strong> for up to 6kg, then <strong>₱30.00</strong> per extra kg.
              Drying <strong>₱50.00</strong> · Ironing <strong>₱30.00</strong>.
            </p>
          <?php endif; ?>
          <p class="muted">Regular service is ready in 3 days. Express service is ready within 24 hours.</p>
        </div>
      </div>
    </section>

    <!-- ========================== HOW IT WORKS ========================== -->
    <section class="lp-section lp-section-alt" id="how-it-works" aria-labelledby="how-title">
      <div class="lp-container">
        <div class="lp-section-head">
          <p class="lp-kicker">How it works</p>
          <h2 id="how-title">Four steps, start to finish</h2>
          <p class="lp-section-lead">
            Every order moves through the same clear stages, and you can see them at any time.
          </p>
        </div>

        <ol class="lp-steps">
          <li class="lp-step">
            <span class="lp-step-num" aria-hidden="true">1</span>
            <span class="badge st-received"><span class="badge-icon"><?= uiIcon('received') ?></span> Received</span>
            <h3>Place your order</h3>
            <p>Choose your services and quantities online, or hand them to us at the counter. We log it right away.</p>
          </li>
          <li class="lp-step">
            <span class="lp-step-num" aria-hidden="true">2</span>
            <span class="badge st-washing"><span class="badge-icon"><?= uiIcon('wash') ?></span> Washing</span>
            <h3>We wash, dry &amp; fold</h3>
            <p>Your laundry is sorted by fabric and washed with care. Express orders jump the queue.</p>
          </li>
          <li class="lp-step">
            <span class="lp-step-num" aria-hidden="true">3</span>
            <span class="badge st-ready"><span class="badge-icon"><?= uiIcon('check') ?></span> Ready</span>
            <h3>Get notified</h3>
            <p>We email you the moment everything is folded, pressed and waiting for you.</p>
          </li>
          <li class="lp-step">
            <span class="lp-step-num" aria-hidden="true">4</span>
            <span class="badge st-picked"><span class="badge-icon"><?= uiIcon('box') ?></span> Picked up</span>
            <h3>Pick up &amp; pay</h3>
            <p>Show your order number, collect your laundry and pay on the spot. Simple.</p>
          </li>
        </ol>

        <div class="lp-cta-band">
          <div>
            <h3>Ready when you are</h3>
            <p>Place an order now and follow it all the way to Picked up.</p>
          </div>
          <a class="btn btn-accent btn-lg" href="<?= htmlspecialchars($orderUrl) ?>"><?= htmlspecialchars($orderLabel) ?></a>
        </div>
      </div>
    </section>

    <!-- ====================== HOURS & CONTACT =========================== -->
    <section class="lp-section" id="hours" aria-labelledby="hours-title">
      <div class="lp-container">
        <div class="lp-section-head">
          <p class="lp-kicker">Visit us</p>
          <h2 id="hours-title">Business hours &amp; contact</h2>
        </div>

        <div class="lp-grid lp-grid-two">
          <div class="lp-card">
            <h3><?= uiIcon('clock') ?> Opening hours</h3>
            <table class="lp-hours">
              <caption class="sr-only">Weekly opening hours</caption>
              <tbody>
                <?php foreach ($shop['hours'] as $row): ?>
                  <tr>
                    <th scope="row"><?= htmlspecialchars($row['days']) ?></th>
                    <td><?= htmlspecialchars($row['open']) ?> – <?= htmlspecialchars($row['close']) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
            <p class="lp-open-line">
              <span class="lp-open <?= $openNow ? 'is-open' : '' ?>">
                <span class="lp-open-dot" aria-hidden="true"></span>
                <?= $openNow ? 'Open now' : 'Closed now' ?>
              </span>
              <span class="muted">Local time · <?= date('h:i A') ?></span>
            </p>
            <p class="muted">Holidays may affect these hours — call ahead to be sure.</p>
          </div>

          <div class="lp-card" id="contact">
            <h3><?= uiIcon('info') ?> Contact details</h3>
            <ul class="lp-contact">
              <li>
                <?= uiIcon('location') ?>
                <span><strong>Address</strong><?= htmlspecialchars($shop['address']) ?></span>
              </li>
              <li>
                <?= uiIcon('phone') ?>
                <span><strong>Phone</strong><a href="tel:<?= preg_replace('/[^0-9+]/', '', $shop['phone']) ?>"><?= htmlspecialchars($shop['phone']) ?></a></span>
              </li>
              <li>
                <?= uiIcon('mail') ?>
                <span><strong>Email</strong><a href="mailto:<?= htmlspecialchars($shop['email']) ?>"><?= htmlspecialchars($shop['email']) ?></a></span>
              </li>
              <li>
                <?= uiIcon('globe') ?>
                <span><strong>Facebook</strong><?= htmlspecialchars($shop['facebook']) ?></span>
              </li>
            </ul>
            <p class="muted">Message us for bulk, commercial or same-day requests.</p>
          </div>
        </div>
      </div>
    </section>

    <!-- ============================ FINAL CTA =========================== -->
    <section class="lp-final-cta" aria-label="Start your order">
      <div class="bubbles" aria-hidden="true">
        <span></span><span></span><span></span>
      </div>
      <div class="lp-container lp-final-inner">
        <h2>Let's get your laundry done.</h2>
        <p>Order online in under a minute — or sign in to track an order you already placed.</p>
        <div class="lp-hero-actions">
          <a class="btn btn-accent btn-lg" href="<?= htmlspecialchars($orderUrl) ?>"><?= htmlspecialchars($orderLabel) ?></a>
          <a class="btn btn-ghost btn-lg" href="index.php">I have an account</a>
        </div>
      </div>
    </section>
  </main>

  <!-- ============================== FOOTER ============================= -->
  <footer class="lp-footer">
    <div class="lp-container lp-footer-grid">
      <div>
        <a class="lp-footer-brand" href="landing.php">
          <span class="nav-brand-logo"><?= uiIcon('laundry') ?></span>
          <?= htmlspecialchars($shop['name']) ?>
        </a>
        <p class="muted"><?= htmlspecialchars($shop['tagline']) ?> Wash, dry, fold and iron — with order tracking from start to finish.</p>
      </div>

      <nav aria-label="Footer">
        <h3>Explore</h3>
        <ul class="lp-footer-links">
          <li><a href="#services">Services &amp; pricing</a></li>
          <li><a href="#how-it-works">How it works</a></li>
          <li><a href="#hours">Business hours</a></li>
          <li><a href="#contact">Contact</a></li>
        </ul>
      </nav>

      <nav aria-label="Account">
        <h3>Account</h3>
        <ul class="lp-footer-links">
          <li><a href="register.php">Create an account</a></li>
          <li><a href="index.php">Login</a></li>
          <li><a href="user/create_order.php">Place an order</a></li>
          <li><a href="user/order_status.php">Track an order</a></li>
        </ul>
      </nav>

      <div>
        <h3>Reach us</h3>
        <ul class="lp-footer-links">
          <li><a href="tel:<?= preg_replace('/[^0-9+]/', '', $shop['phone']) ?>"><?= htmlspecialchars($shop['phone']) ?></a></li>
          <li><a href="mailto:<?= htmlspecialchars($shop['email']) ?>"><?= htmlspecialchars($shop['email']) ?></a></li>
          <li><?= htmlspecialchars($shop['facebook']) ?></li>
        </ul>
      </div>
    </div>

    <div class="lp-container lp-footer-bottom">
      <p>© <?= date('Y') ?> <?= htmlspecialchars($shop['name']) ?>. All rights reserved.</p>
      <p class="muted">Business details are placeholders until the shop publishes its own.</p>
    </div>
  </footer>

  <script>
    // Anchor navigation that works with the sticky header, respecting
    // reduced-motion preferences set in the operating system.
    document.querySelectorAll('a[href^="#"]').forEach(function (link) {
      link.addEventListener('click', function (event) {
        var id = link.getAttribute('href');
        if (id.length < 2) return;
        var target = document.querySelector(id);
        if (!target) return;
        event.preventDefault();
        target.scrollIntoView({
          behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
          block: 'start'
        });
        if (target.tabIndex < 0) target.tabIndex = -1;
        target.focus({ preventScroll: true });
      });
    });
  </script>
</body>
</html>
