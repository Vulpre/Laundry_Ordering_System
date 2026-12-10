<?php
/**
 * Customer order tracking - shows each order with its progress.
 */
require '../includes/security.php';
require '../db_connect.php';
/** @var mysqli $conn Connection initialized by db_connect.php. */
$conn = $GLOBALS['conn'];
require '../includes/notification_helper.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== ROLE_USER) {
    header('Location: ../index.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$success = $_SESSION['flash_success'] ?? '';
unset($_SESSION['flash_success']);

$steps = ['Pending', 'In Progress', 'Ready', 'Pickup'];

$orders = [];
$stmt = $conn->prepare("
    SELECT id, options, service_mode, total_cost, status, payment_status, payment_method,
           notes, due_date, created_at
    FROM orders
    WHERE user_id = ? AND status != 'Archived'
    ORDER BY created_at DESC
");
$stmt->bind_param('i', $userId);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $orders[] = $row;
}
$stmt->close();

function stepIndex($status) {
    global $steps;
    $idx = array_search($status, $steps, true);
    return $idx === false ? 0 : $idx;
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Track Orders - FreshFold Laundry</title>
<link rel="stylesheet" href="../css/style.css">
</head>
<body>

<?php include '../includes/header.php'; ?>

<div class="container">
  <div class="card">
    <h2>Track Your Orders</h2>
    <p class="small">Live status of every order you have placed.</p>

    <?php if ($success): ?><div class="success"><?= $success ?></div><?php endif; ?>

    <?php if (empty($orders)): ?>
      <div class="empty">
        <p>You have no active orders.</p>
        <a class="btn" href="create_order.php"><?= uiIcon('plus') ?> Create an order</a>
      </div>
    <?php endif; ?>
  </div>

  <?php foreach ($orders as $o):
      $current = stepIndex($o['status']);
      $isPicked = ($o['status'] === 'Pickup');
      $animClass = '';
      if ($o['status'] === 'In Progress') { $animClass = 'is-washing'; }
      elseif ($o['status'] === 'Ready')   { $animClass = 'is-ready'; }
  ?>
    <div class="order-card">
      <div class="order-head">
        <div>
          <strong style="font-size:18px">Order #<?= (int) $o['id'] ?></strong>
          <div class="small"><?= esc($o['options']) ?></div>
        </div>
        <div style="text-align:right">
          <?= orderStatusBadge($o['status'], $animClass) ?>
          <div style="margin-top:6px"><strong>₱<?= number_format((float) $o['total_cost'], 2) ?></strong></div>
          <div class="small <?= $o['payment_status'] === 'Paid' ? 'status-paid' : 'status-unpaid' ?>">
            <?= esc($o['payment_status']) ?>
          </div>
        </div>
      </div>

      <div class="tracker">
        <?php foreach ($steps as $i => $step): ?>
          <div class="step <?= $i < $current ? 'done' : ($i === $current ? 'current' : '') ?>">
            <div class="dot"></div>
            <div class="lbl"><?= esc(orderStatusLabel($step)) ?></div>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="meta">
        <div><span class="small">Mode</span><strong><?= esc($o['service_mode']) ?></strong></div>
        <div><span class="small">Ready by</span><strong><?= $o['due_date'] ? date('M d, Y', strtotime($o['due_date'])) : 'TBD' ?></strong></div>
        <div><span class="small">Placed</span><strong><?= date('M d, Y h:i A', strtotime($o['created_at'])) ?></strong></div>
        <div><span class="small">Payment</span><strong><?= esc($o['payment_method']) ?></strong></div>
      </div>

      <?php if ($o['notes']): ?>
        <div class="small" style="margin-top:12px"><?= uiIcon('info') ?> <?= esc($o['notes']) ?></div>
      <?php endif; ?>

      <?php if ($isPicked): ?>
        <div class="small" style="margin-top:12px;color:var(--success)"><?= uiIcon('check') ?> Picked up — thank you!</div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>

</body>
</html>
