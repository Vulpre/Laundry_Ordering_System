<?php
/**
 * Customer order creation.
 */
require '../includes/security.php';
require '../db_connect.php';
/** @var mysqli $conn Connection initialized by db_connect.php. */
$conn = $GLOBALS['conn'];
require '../includes/notification_helper.php';
require '../includes/constants.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== ROLE_USER) {
    header('Location: ../index.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$err = '';
$success = '';

// Customer profile (used as the order's contact details)
$profile = ['name' => $_SESSION['name'] ?? '', 'email' => '', 'phone' => ''];
$ps = $conn->prepare("SELECT name, email FROM users WHERE id = ?");
$ps->bind_param('i', $userId);
$ps->execute();
if ($prow = $ps->get_result()->fetch_assoc()) {
    $profile = array_merge($profile, $prow);
    $_SESSION['name'] = $prow['name'];
}
$ps->close();

$services = [
    'Regular Clothes'      => ['price' => 60,  'unit' => 'kg',     'description' => 'Wash + Dry + Iron'],
    'Delicate Fabrics'     => ['price' => 80,  'unit' => 'kg',     'description' => 'Special care + Dry + Iron'],
    'Beddings (Queen)'     => ['price' => 200, 'unit' => 'set',    'description' => 'Sheets, pillowcases, covers'],
    'Beddings (King)'      => ['price' => 250, 'unit' => 'set',    'description' => 'Sheets, pillowcases, covers'],
    'Comforter (Single)'   => ['price' => 150, 'unit' => 'piece',  'description' => 'Wash + Dry'],
    'Comforter (Double)'   => ['price' => 200, 'unit' => 'piece',  'description' => 'Wash + Dry'],
    'Blanket'              => ['price' => 120, 'unit' => 'piece',  'description' => 'Wash + Dry'],
    'Curtains (per panel)' => ['price' => 100, 'unit' => 'panel',  'description' => 'Wash + Dry + Iron'],
    'Table Cloth'          => ['price' => 80,  'unit' => 'piece',  'description' => 'Wash + Dry + Iron'],
    'Towels (Bath)'        => ['price' => 30,  'unit' => 'piece',  'description' => 'Wash + Dry + Fold'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrfToken()) {
        $err = 'Your session expired. Please refresh the page and try again.';
    } elseif (!checkRateLimit('create_order', RATE_LIMIT_ORDER, RATE_LIMIT_WINDOW)) {
        $err = 'Too many orders submitted. Please wait a moment and try again.';
    } else {
        $serviceMode = $_POST['service_mode'] ?? 'Regular';
        if (!in_array($serviceMode, VALID_SERVICE_MODES, true)) {
            $serviceMode = 'Regular';
        }
        $notes = trim(strip_tags($_POST['notes'] ?? ''));
        if (strlen($notes) > MAX_NOTES_LENGTH) {
            $notes = substr($notes, 0, MAX_NOTES_LENGTH);
        }
        $phone = trim(strip_tags($_POST['customer_phone'] ?? ''));
        if (strlen($phone) > 50) {
            $phone = substr($phone, 0, 50);
        }

        $selected = $_POST['services'] ?? [];
        $quantities = $_POST['quantities'] ?? [];

        $total = 0.0;
        $items = [];
        $invalid = '';

        foreach ($selected as $index => $serviceName) {
            if (!isset($services[$serviceName])) {
                $invalid = 'Invalid service selected.';
                break;
            }
            $qty = floatval($quantities[$index] ?? 0);
            if ($qty <= 0 || $qty > MAX_QUANTITY) {
                continue;
            }
            $data = $services[$serviceName];
            $lineTotal = $data['price'] * $qty;
            $total += $lineTotal;
            $items[] = $serviceName . ' (' . $qty . ' ' . $data['unit'] . ')';
        }

        if ($invalid) {
            $err = $invalid;
        } elseif (empty($items)) {
            $err = 'Please select at least one service with a quantity.';
        } elseif ($total > MAX_ORDER_AMOUNT) {
            $err = 'Order total exceeds the allowed maximum.';
        } else {
            if ($serviceMode === 'Express') {
                $total += 100;
            }

            $options = implode(', ', $items);
            $dueDate = date('Y-m-d', strtotime('+ ' . ($serviceMode === 'Express' ? 1 : 3) . ' days'));
            $paymentMethod = 'Pay on Pickup';
            $paymentStatus = 'Unpaid';
            $status = 'Pending';
            $customerName = $profile['name'] ?: ($_SESSION['name'] ?? 'Customer');
            $customerEmail = $profile['email'] ?? '';

            $stmt = $conn->prepare("
                INSERT INTO orders
                    (user_id, customer_name, customer_email, customer_phone, options, service_mode,
                     payment_method, payment_status, total_cost, status, notes, due_date, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmt->bind_param(
                'isssssssdsss',
                $userId,
                $customerName,
                $customerEmail,
                $phone,
                $options,
                $serviceMode,
                $paymentMethod,
                $paymentStatus,
                $total,
                $status,
                $notes,
                $dueDate
            );

            if ($stmt->execute()) {
                $orderId = $conn->insert_id;
                clearRateLimit('create_order');

                // Notify admins (in-app + email)
                $admins = $conn->query("SELECT id, email, name FROM users WHERE role = 'admin'");
                while ($admin = $admins->fetch_assoc()) {
                    sendNotification(
                        $conn,
                        $admin['id'],
                        'order',
                        'New Order Received',
                        "Order #$orderId from $customerName - Total: ₱" . number_format($total, 2),
                        'manage_orders.php'
                    );
                    sendEmailNotification(
                        $admin['email'],
                        "New Order #$orderId",
                        "<p>Hello " . htmlspecialchars($admin['name']) . ",</p>
                         <p>New order received from <strong>" . htmlspecialchars($customerName) . "</strong></p>
                         <p>Order #: $orderId</p>
                         <p>Total: ₱" . number_format($total, 2) . "</p>",
                        $conn
                    );
                }

                // Confirmation email to the customer
                if (filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
                    sendEmailNotification(
                        $customerEmail,
                        'Your Laundry Order #' . $orderId,
                        "<p>Hello <strong>" . htmlspecialchars($customerName) . "</strong>,</p>
                         <p>Your order has been received.</p>
                         <ul>
                           <li><strong>Order #:</strong> $orderId</li>
                           <li><strong>Services:</strong> " . htmlspecialchars($options) . "</li>
                           <li><strong>Mode:</strong> $serviceMode</li>
                           <li><strong>Ready By:</strong> " . date('F d, Y', strtotime($dueDate)) . "</li>
                           <li><strong>Total:</strong> ₱" . number_format($total, 2) . "</li>
                         </ul>
                         <p>Please pay ₱" . number_format($total, 2) . " when you pick up your order.</p>",
                        $conn
                    );
                }

                $_SESSION['flash_success'] = "Order #$orderId created! Total: ₱" . number_format($total, 2) . " — pay on pickup.";
                header('Location: order_status.php', true, 302);
                exit;
            }

            $err = 'Could not save your order. Please try again.';
            error_log("User order insert failed: " . $stmt->error);
            $stmt->close();
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#08243c">
<title>New Order - FreshFold Laundry</title>
<link rel="stylesheet" href="../css/style.css">
<style>
  /* Two-column layout: form + live summary side by side, stacked on mobile */
  .order-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(260px, 340px);
    gap: var(--sp-5);
    align-items: start;
  }
  .order-fields { min-width: 0; }
  .order-layout .summary { margin-top: 0; }
  .order-submit { grid-column: 1 / -1; }

  /* Service picker grid (cards themselves come from css/style.css) */
  .services-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
    gap: var(--sp-4);
    margin-top: var(--sp-3);
  }
  .services-grid .service-card,
  .mode-options .mode-option { margin: 0; }
  .mode-options { margin-top: var(--sp-2); }
  .service-name {
    display: flex;
    align-items: center;
    gap: 8px;
    font-weight: 700;
    color: var(--text);
  }
  .service-price { color: var(--navy-700); font-weight: 700; white-space: nowrap; }
  .service-desc { font-size: 12.5px; font-weight: 400; color: var(--text-muted); margin: 4px 0; }
  .qty { display: none; margin-top: 10px; }
  .service-card.selected .qty { display: block; }
  .mode-option input { display: none; }

  /* Live order summary lines (box styling comes from .summary in style.css) */
  .summary .line {
    display: flex;
    justify-content: space-between;
    gap: var(--sp-3);
    padding: 8px 0;
    border-bottom: 1px solid rgba(255, 255, 255, 0.2);
  }
  .summary .total {
    font-size: 24px;
    font-weight: 700;
    text-align: center;
    margin-top: 12px;
    padding-top: 10px;
    border-top: 1px solid rgba(255, 255, 255, 0.35);
  }

  @media (max-width: 900px) {
    .order-layout { grid-template-columns: 1fr; }
  }
</style>
</head>
<body>

<?php include '../includes/header.php'; ?>

<div class="container">
  <div class="card">
    <h2>New Laundry Order</h2>
    <p class="small">Select the services you need. Payment is due when you pick up your order.</p>

    <?php if ($err): ?><div class="error"><?= esc($err) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="success"><?= esc($success) ?></div><?php endif; ?>

    <form method="post" id="orderForm">
      <input type="hidden" name="csrf_token" value="<?= esc(getCsrfToken()) ?>">

      <div class="order-layout">
        <div class="order-fields">
          <label>Contact number (for pickup updates)</label>
          <input type="text" name="customer_phone" maxlength="50" placeholder="09XX XXX XXXX"
                 value="<?= esc($profile['phone'] ?? '') ?>">

          <label style="margin-top:var(--sp-5)">Services</label>
          <div class="services-grid">
            <?php foreach ($services as $name => $data): ?>
              <label class="service-card">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px">
                  <span class="service-name">
                    <input type="checkbox" name="services[]" value="<?= esc($name) ?>"
                           onchange="toggleCard(this)">
                    <?= esc($name) ?>
                  </span>
                  <span class="service-price">₱<?= number_format($data['price'], 0) ?></span>
                </div>
                <div class="service-desc"><?= esc($data['description']) ?></div>
                <div class="service-desc">per <?= esc($data['unit']) ?></div>
                <div class="qty">
                  <input type="number" name="quantities[]" min="0" max="<?= MAX_QUANTITY ?>" step="1"
                         value="1" placeholder="Quantity" oninput="updateSummary()">
                </div>
              </label>
            <?php endforeach; ?>
          </div>

          <label style="margin-top:var(--sp-5)">Service mode</label>
          <div class="mode-options">
            <label class="mode-option selected" onclick="selectMode(this, 'Regular')">
              <input type="radio" name="service_mode" value="Regular" checked>
              <strong><?= uiIcon('clock') ?> Regular</strong>
              <div class="service-desc">Ready in 3 days — no extra charge</div>
            </label>
            <label class="mode-option" onclick="selectMode(this, 'Express')">
              <input type="radio" name="service_mode" value="Express">
              <strong><?= uiIcon('wash') ?> Express (+₱100)</strong>
              <div class="service-desc">Ready next day</div>
            </label>
          </div>

          <label>Notes (optional)</label>
          <textarea name="notes" rows="3" maxlength="<?= MAX_NOTES_LENGTH ?>"
                    placeholder="e.g., Separate whites and colors, extra fabric softener..."></textarea>
        </div>

        <div class="summary">
          <div class="line"><span>Services</span><span id="sumItems">0 selected</span></div>
          <div class="line"><span>Service mode</span><span id="sumMode">Regular</span></div>
          <div class="line"><span>Express fee</span><span id="sumExpress">₱0.00</span></div>
          <div class="total">Total: <span id="sumTotal">₱0.00</span></div>
        </div>

        <div class="order-submit">
          <button type="submit" class="btn btn-block btn-lg">
            <?= uiIcon('card') ?> Place Order
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
const prices = <?= json_encode(array_map(fn($s) => $s['price'], $services)) ?>;
const units  = <?= json_encode(array_map(fn($s) => $s['unit'], $services)) ?>;

function toggleCard(checkbox) {
  checkbox.closest('.service-card').classList.toggle('selected', checkbox.checked);
  updateSummary();
}

function selectMode(el, mode) {
  document.querySelectorAll('.mode-option').forEach(o => o.classList.remove('selected'));
  el.classList.add('selected');
  el.querySelector('input[type=radio]').checked = true;
  updateSummary();
}

function updateSummary() {
  let total = 0, count = 0;
  const cards = document.querySelectorAll('.service-card');
  cards.forEach(card => {
    const cb = card.querySelector('input[type=checkbox]');
    if (!cb || !cb.checked) return;
    const qtyInput = card.querySelector('input[type=number]');
    const qty = Math.max(0, Math.min(<?= MAX_QUANTITY ?>, parseFloat(qtyInput.value) || 0));
    const price = prices[cb.value] || 0;
    total += price * qty;
    if (qty > 0) count++;
  });

  const express = document.querySelector('input[name=service_mode]:checked')?.value === 'Express';
  const fee = express ? 100 : 0;

  document.getElementById('sumItems').textContent = count + ' service(s)';
  document.getElementById('sumMode').textContent = express ? 'Express' : 'Regular';
  document.getElementById('sumExpress').textContent = '₱' + fee.toFixed(2);
  document.getElementById('sumTotal').textContent = '₱' + (total + fee).toFixed(2);
}

document.addEventListener('DOMContentLoaded', updateSummary);
</script>

</body>
</html>
