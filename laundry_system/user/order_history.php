<?php
/**
 * Customer order history - completed orders with totals.
 */
require '../includes/security.php';
require '../db_connect.php';
/** @var mysqli $conn Connection initialized by db_connect.php. */
$conn = $GLOBALS['conn'];

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== ROLE_USER) {
    header('Location: ../index.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];

// Summary of completed work
$summary = ['orders' => 0, 'spent' => 0.0, 'unpaid' => 0.0];
$ss = $conn->prepare("
    SELECT COUNT(*) AS orders,
           IFNULL(SUM(total_cost), 0) AS spent,
           IFNULL(SUM(CASE WHEN payment_status != 'Paid' THEN total_cost ELSE 0 END), 0) AS unpaid
    FROM orders
    WHERE user_id = ? AND status IN ('Pickup','Archived')
");
$ss->bind_param('i', $userId);
$ss->execute();
$srow = $ss->get_result()->fetch_assoc();
$ss->close();
if ($srow) {
    $summary = [
        'orders' => (int) $srow['orders'],
        'spent'  => (float) $srow['spent'],
        'unpaid' => (float) $srow['unpaid'],
    ];
}

// Completed orders
$orders = [];
$stmt = $conn->prepare("
    SELECT id, options, service_mode, total_cost, status, payment_status, due_date, created_at
    FROM orders
    WHERE user_id = ? AND status IN ('Pickup','Archived')
    ORDER BY created_at DESC
");
$stmt->bind_param('i', $userId);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $orders[] = $row;
}
$stmt->close();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#08243c">
<title>Order History - FreshFold Laundry</title>
<link rel="stylesheet" href="../css/style.css">
</head>
<body>

<?php include '../includes/header.php'; ?>

<div class="container">
  <div class="card">
    <h2>Order History</h2>
    <p class="small">Every completed order, newest first.</p>

    <div class="stats-grid stagger">
      <div class="stat"><div class="num"><?= $summary['orders'] ?></div><div class="lbl">Completed orders</div></div>
      <div class="stat"><div class="num">₱<?= number_format($summary['spent'], 2) ?></div><div class="lbl">Total spent</div></div>
      <div class="stat"><div class="num">₱<?= number_format($summary['unpaid'], 2) ?></div><div class="lbl">Outstanding balance</div></div>
    </div>

    <?php if (empty($orders)): ?>
      <div class="empty-state">
        <span class="empty-icon"><?= uiIcon('laundry') ?></span>
        <p>No completed orders yet.</p>
      </div>
    <?php else: ?>
      <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Order #</th>
            <th>Services</th>
            <th>Mode</th>
            <th>Completed</th>
            <th>Total</th>
            <th>Payment</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($orders as $o): ?>
            <tr>
              <td><strong><?= (int) $o['id'] ?></strong></td>
              <td><?= esc($o['options']) ?></td>
              <td><?= esc($o['service_mode']) ?></td>
              <td><?= date('M d, Y', strtotime($o['created_at'])) ?></td>
              <td><strong>₱<?= number_format((float) $o['total_cost'], 2) ?></strong></td>
              <td class="<?= $o['payment_status'] === 'Paid' ? 'status-paid' : 'status-unpaid' ?>">
                <?= esc($o['payment_status']) ?>
              </td>
              <td><?= orderStatusBadge($o['status']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </div>
</div>

</body>
</html>
