<?php

require '../db_connect.php';
/** @var mysqli $conn Connection initialized by db_connect.php. */
$conn = $GLOBALS['conn'];
require '../includes/constants.php';
require '../includes/security.php';
require '../includes/notification_helper.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== ROLE_ADMIN) {
    header('Location: ../index.php');
    exit;
}

$err = '';
$success = '';

if (isset($_POST['ajax_send_email'])) {
    header('Content-Type: application/json');

    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        echo json_encode(['success' => false, 'message' => 'Security token invalid. Refresh the page and try again.']);
        exit;
    }

    $order_id = intval($_POST['order_id']);

    if ($order_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid order ID']);
        exit;
    }

    $stmt = $conn->prepare("
        SELECT 
            o.*,
            COALESCE(o.customer_email, u.email) AS email,
            COALESCE(o.customer_name, u.name) AS name
        FROM orders o
        LEFT JOIN users u ON o.user_id = u.id
        WHERE o.id = ?
    ");

    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database error']);
        exit;
    }

    $stmt->bind_param('i', $order_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Order not found']);
        exit;
    }

    $order = $result->fetch_assoc();
    $stmt->close();

    $emailBody = "
        <p>Hello <strong>" . htmlspecialchars($order['name']) . "</strong>,</p>
        <p>Your laundry order is ready for pickup!</p>

        <div style='background: #f0f9ff; padding: 20px; border-radius: 8px; border-left: 4px solid #2563eb; margin: 20px 0;'>
            <h3 style='margin: 0; color: #1e40af;'>Order Details:</h3>
            <ul style='margin: 10px 0 0 0;'>
                <li><strong>Order #:</strong> {$order_id}</li>
                <li><strong>Services:</strong> " . htmlspecialchars($order['options']) . "</li>
                <li><strong>Total Amount:</strong> ₱" . number_format($order['total_cost'], 2) . "</li>
                <li><strong>Status:</strong> " . htmlspecialchars($order['status']) . "</li>
            </ul>
        </div>

        <p>Please collect your order at your earliest convenience.</p>
    ";

    $emailSent = sendEmailNotification(
        $order['email'],
        "Your Order #{$order_id} is Ready for Pickup",
        buildEmailTemplate([
            'greeting'  => $order['name'],
            'subject'   => 'Order Ready for Pickup',
            'body'      => $emailBody,
            'cta_text'  => 'View Order',
            'cta_link'  => ''
        ])
    );

    if ($emailSent) {
        echo json_encode(['success' => true, 'message' => 'Email sent successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to send email']);
    }

    exit;
}

if (isset($_GET['delete'])) {
    if (!validateCsrfToken($_GET['token'] ?? '')) {
        $err = "Invalid security token. Please refresh and try again.";
    } else {
    $id = intval($_GET['delete']);

    if ($id > 0) {
        $delStmt = $conn->prepare("DELETE FROM orders WHERE id = ?");

        if (!$delStmt) {
            $err = "Database error: " . $conn->error;
        } else {
            $delStmt->bind_param('i', $id);

            if ($delStmt->execute()) {
                $success = "Order #{$id} deleted successfully.";
            } else {
                $err = "Failed to delete order: " . $delStmt->error;
            }

            $delStmt->close();
        }
    } else {
        $err = "Invalid order ID.";
    }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    verifyCsrfToken();

    $id     = intval($_POST['order_id']);
    $status = validateOrderStatus($_POST['status'] ?? '');

    if (!$status) {
        $err = "Invalid status selected.";
    } elseif ($id <= 0) {
        $err = "Invalid order ID.";
    } else {
        $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?");

        if (!$stmt) {
            $err = "Database error: " . $conn->error;
        } else {
            $stmt->bind_param('si', $status, $id);

            if ($stmt->execute()) {
                $justChangedId     = $id;
                $justChangedStatus = $status;
                $success = "Order #{$id} status updated to " . orderStatusLabel($status) . ".";

                $orderStmt = $conn->prepare("SELECT user_id FROM orders WHERE id = ?");
                $orderStmt->bind_param('i', $id);
                $orderStmt->execute();
                $orderResult = $orderStmt->get_result();

                if ($orderResult->num_rows > 0) {
                    $orderData = $orderResult->fetch_assoc();
                    if ($orderData['user_id']) {
                        notifyCustomerStatusChange(
                            $conn,
                            $id,
                            $orderData['user_id'],
                            $status
                        );
                    }
                }

                $orderStmt->close();
            } else {
                $err = "Failed to update status: " . $stmt->error;
            }

            $stmt->close();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_payment'])) {
    verifyCsrfToken();

    $id             = intval($_POST['order_id']);
    $payment_status = validatePaymentStatus($_POST['payment_status'] ?? '');

    if (!$payment_status) {
        $err = "Invalid payment status selected.";
    } elseif ($id <= 0) {
        $err = "Invalid order ID.";
    } else {
        $stmt = $conn->prepare("UPDATE orders SET payment_status = ? WHERE id = ?");

        if (!$stmt) {
            $err = "Database error: " . $conn->error;
        } else {
            $stmt->bind_param('si', $payment_status, $id);

            if ($stmt->execute()) {
                $success = "Order #{$id} payment updated to {$payment_status}.";

                if ($payment_status === PAYMENT_STATUS_PAID) {
                    $orderStmt = $conn->prepare("
                        SELECT user_id, total_cost 
                        FROM orders 
                        WHERE id = ?
                    ");

                    $orderStmt->bind_param('i', $id);
                    $orderStmt->execute();
                    $orderResult = $orderStmt->get_result();

                    if ($orderResult->num_rows > 0) {
                        $orderData = $orderResult->fetch_assoc();
                        if ($orderData['user_id']) {
                            notifyCustomerPaymentReceived(
                                $conn,
                                $id,
                                $orderData['user_id'],
                                $orderData['total_cost']
                            );
                        }
                    }

                    $orderStmt->close();
                }
            } else {
                $err = "Failed to update payment status: " . $stmt->error;
            }

            $stmt->close();
        }
    }
}

$searchTerm    = $_GET['search'] ?? '';
$statusFilter  = $_GET['status_filter'] ?? '';
$paymentFilter = $_GET['payment_filter'] ?? '';

// Order just updated on this request — drives the one-shot status animation
$justChangedId     = 0;
$justChangedStatus = '';

$whereClause = "1=1";

if (!empty($searchTerm)) {
    $safeSearch = $conn->real_escape_string($searchTerm);
    $whereClause .= "
        AND (
            COALESCE(o.customer_name, u.name) LIKE '%$safeSearch%' 
            OR o.id LIKE '%$safeSearch%'
        )
    ";
}

if (!empty($statusFilter)) {
    $safeStatus = $conn->real_escape_string($statusFilter);
    if (in_array($safeStatus, VALID_ORDER_STATUSES)) {
        $whereClause .= " AND o.status = '$safeStatus'";
    }
}

if (!empty($paymentFilter)) {
    $safePayment = $conn->real_escape_string($paymentFilter);
    if (in_array($safePayment, VALID_PAYMENT_STATUSES)) {
        $whereClause .= " AND o.payment_status = '$safePayment'";
    }
}

$orders = $conn->query("
    SELECT 
        o.*,
        COALESCE(o.customer_name, u.name) AS customer,
        COALESCE(o.customer_email, u.email) AS email
    FROM orders o
    LEFT JOIN users u ON o.user_id = u.id
    WHERE $whereClause
    ORDER BY o.created_at DESC
");

if (!$orders) {
    $err = "Database error: " . $conn->error;
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage Orders - Laundry Management System</title>
<link rel="stylesheet" href="../css/admin-theme.css">
<style>
  .filters{display:flex;gap:14px;flex-wrap:wrap;margin-top:16px;align-items:flex-end}
  .filters > div{min-width:160px;flex:1 1 160px}
  .filters label{font-size:12px;font-weight:700;color:var(--navy-900);display:block;margin-bottom:4px;letter-spacing:.04em;text-transform:uppercase}
  .filters input,.filters select{padding:9px 12px;border:1.5px solid var(--line-strong);border-radius:var(--radius-sm);font-size:14px;background:#fff}
  .filters input:focus,.filters select:focus{outline:none;border-color:var(--aqua-dark);box-shadow:var(--focus-ring)}
  .filters .btn{padding:10px 16px}
  .mini-form{display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin-top:8px}
  .mini-form select{padding:7px 30px 7px 10px;border:1px solid var(--line-strong);border-radius:6px;font-size:13px;background:#fff;min-width:132px}
  .mini-form button{padding:7px 12px;font-size:13px;border-radius:6px;border:none;cursor:pointer;font-weight:700;background:var(--navy-700);color:#fff;min-height:34px}
  .mini-form button:hover{background:var(--navy-900);transform:translateY(-1px)}
  .row-actions{display:flex;gap:8px;flex-wrap:wrap}
  .row-actions a,.row-actions button{font-size:12px;padding:7px 11px;border-radius:6px;border:none;cursor:pointer;text-decoration:none;font-weight:700;display:inline-flex;align-items:center;gap:5px;min-height:32px}
  .btn-email{background:var(--aqua-soft);color:var(--aqua-dark);border:1px solid #bfeaf3}
  .btn-email:hover{background:var(--aqua);color:var(--navy-900)}
  .btn-delete{background:var(--danger-bg);color:var(--danger-fg);border:1px solid #f6c8c8}
  .btn-delete:hover{background:var(--danger-fg);color:#fff}
  .muted{color:var(--text-muted);font-size:12px}
  .pay-cell{display:flex;flex-direction:column;gap:8px;align-items:flex-start}
  @media (max-width:900px){ .table th,.table td{padding:9px 8px;font-size:12.5px} }
</style>
</head>
<body>
<?php include '../includes/header.php'; ?>

<div class="card">
  <h2><?= uiIcon('orders') ?> Manage Orders</h2>

  <?php if ($err): ?><div class="error"><?= esc($err) ?></div><?php endif; ?>
  <?php if ($success): ?><div class="success"><?= esc($success) ?></div><?php endif; ?>

  <form method="get" class="filters" role="search">
    <div>
      <label for="search">Search</label>
      <input type="search" id="search" name="search" value="<?= esc($searchTerm) ?>" placeholder="Customer name or order #">
    </div>
    <div>
      <label for="status_filter">Status</label>
      <select id="status_filter" name="status_filter">
        <option value="">All statuses</option>
        <?php foreach (VALID_ORDER_STATUSES as $s): ?>
          <option value="<?= esc($s) ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= esc(orderStatusLabel($s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label for="payment_filter">Payment</label>
      <select id="payment_filter" name="payment_filter">
        <option value="">All payments</option>
        <?php foreach (VALID_PAYMENT_STATUSES as $p): ?>
          <option value="<?= esc($p) ?>" <?= $paymentFilter === $p ? 'selected' : '' ?>><?= esc($p) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn"><?= uiIcon('search') ?> Filter</button>
    <a href="manage_orders.php" class="btn btn-neutral">Reset</a>
  </form>

  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th scope="col">Order</th>
          <th scope="col">Customer</th>
          <th scope="col">Services</th>
          <th scope="col">Total</th>
          <th scope="col">Status</th>
          <th scope="col">Payment</th>
          <th scope="col">Placed</th>
          <th scope="col">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($orders && $orders->num_rows > 0): ?>
          <?php while ($o = $orders->fetch_assoc()):
              $isChanged = ($justChangedId > 0 && (int) $o['id'] === $justChangedId);
              $animClass = '';
              if ($isChanged) {
                  if ($o['status'] === 'In Progress')      { $animClass = 'is-washing'; }
                  elseif ($o['status'] === 'Ready')        { $animClass = 'is-ready'; }
              }
          ?>
            <tr class="<?= $isChanged ? 'row-changed' : '' ?>">
              <td>
                <strong>#<?= (int) $o['id'] ?></strong>
                <div class="muted"><?= esc($o['service_mode']) ?></div>
              </td>
              <td>
                <?= esc($o['customer'] ?? 'Walk-in') ?>
                <div class="muted"><?= esc($o['email'] ?? '') ?></div>
                <div class="muted"><?= esc($o['customer_phone'] ?? '') ?></div>
              </td>
              <td style="max-width:260px">
                <?= esc($o['options']) ?>
                <?php if (!empty($o['notes'])): ?><div class="muted"><?= uiIcon('info') ?> <?= esc($o['notes']) ?></div><?php endif; ?>
              </td>
              <td><strong>₱<?= number_format((float) $o['total_cost'], 2) ?></strong></td>
              <td>
                <?= orderStatusBadge($o['status'], $animClass) ?>
                <form method="post" class="mini-form" style="margin-top:8px">
                  <input type="hidden" name="csrf_token" value="<?= esc(getCsrfToken()) ?>">
                  <input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
                  <label class="sr-only" for="status_<?= (int) $o['id'] ?>">Status for order #<?= (int) $o['id'] ?></label>
                  <select id="status_<?= (int) $o['id'] ?>" name="status">
                    <?php foreach (VALID_ORDER_STATUSES as $s): ?>
                      <option value="<?= esc($s) ?>" <?= $o['status'] === $s ? 'selected' : '' ?>><?= esc(orderStatusLabel($s)) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <button type="submit" name="update_status">Save</button>
                </form>
              </td>
              <td>
                <div class="pay-cell">
                  <span class="badge <?= paymentStatusClass($o['payment_status']) ?>"><?= esc($o['payment_status']) ?></span>
                  <form method="post" class="mini-form">
                    <input type="hidden" name="csrf_token" value="<?= esc(getCsrfToken()) ?>">
                    <input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
                    <label class="sr-only" for="pay_<?= (int) $o['id'] ?>">Payment for order #<?= (int) $o['id'] ?></label>
                    <select id="pay_<?= (int) $o['id'] ?>" name="payment_status">
                      <?php foreach (VALID_PAYMENT_STATUSES as $p): ?>
                        <option value="<?= esc($p) ?>" <?= $o['payment_status'] === $p ? 'selected' : '' ?>><?= esc($p) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <button type="submit" name="update_payment">Save</button>
                  </form>
                </div>
              </td>
              <td class="muted"><?= date('M d, Y', strtotime($o['created_at'])) ?></td>
              <td>
                <div class="row-actions">
                  <button type="button" class="btn-email" onclick="sendReadyEmail(<?= (int) $o['id'] ?>)"><?= uiIcon('mail') ?> Email</button>
                  <a class="btn-delete" href="?delete=<?= (int) $o['id'] ?>&token=<?= urlencode(getCsrfToken()) ?>"
                     onclick="return confirm('Delete order #<?= (int) $o['id'] ?>? This cannot be undone.')"><?= uiIcon('trash') ?> Delete</a>
                </div>
              </td>
            </tr>
          <?php endwhile; ?>
        <?php else: ?>
          <tr><td colspan="8">No orders match your filters.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
function sendReadyEmail(orderId) {
  if (!confirm('Send a "ready for pickup" email for order #' + orderId + '?')) return;

  const data = new FormData();
  data.append('ajax_send_email', '1');
  data.append('order_id', orderId);
  data.append('csrf_token', <?= json_encode(getCsrfToken()) ?>);

  fetch('manage_orders.php', { method: 'POST', body: data })
    .then(r => r.json())
    .then(res => alert(res.message || 'Done'))
    .catch(() => alert('Could not send email.'));
}
</script>

</body>
</html>

