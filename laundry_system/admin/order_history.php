<?php
require '../db_connect.php';
/** @var mysqli $conn Connection initialized by db_connect.php. */
$conn = $GLOBALS['conn'];
require '../includes/security.php'; // CSRF helpers + session hardening

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
  header('Location: ../index.php');
  exit;
}

$success = '';
$error = '';

// Clear all completed orders history
if (isset($_POST['clear_history'])) {
  verifyCsrfToken();
  if ($conn->query("DELETE FROM orders WHERE status = 'Pickup'")) {
    $success = "Order history cleared successfully!";
  } else {
    $error = "Failed to clear history: " . $conn->error;
  }
}

// Archive order (move to history - optional, for now just mark as archived)
if (isset($_GET['archive'])) {
  if (!validateCsrfToken($_GET['token'] ?? '')) {
    $error = "Invalid security token. Please refresh and try again.";
  } else {
    $order_id = intval($_GET['archive']);
    if ($conn->query("UPDATE orders SET status = 'Archived' WHERE id = $order_id")) {
      $success = "Order #$order_id archived successfully!";
    }
  }
}

// Date filter
$filterDate = $_GET['filter_date'] ?? '';
$filterMonth = $_GET['filter_month'] ?? '';

$whereClause = "status = 'Pickup'"; // Only show completed orders

if ($filterDate) {
  $whereClause .= " AND DATE(created_at) = '" . $conn->real_escape_string($filterDate) . "'";
} else if ($filterMonth) {
  $whereClause .= " AND DATE_FORMAT(created_at, '%Y-%m') = '" . $conn->real_escape_string($filterMonth) . "'";
}

// Get all completed orders with customer info (FIXED QUERY - removed updated_at reference)
$history = $conn->query("
  SELECT o.*, 
  COALESCE(o.customer_name, u.name) AS customer,
  COALESCE(o.customer_email, u.email) AS email
  FROM orders o
  LEFT JOIN users u ON o.user_id = u.id
  WHERE $whereClause
  ORDER BY o.created_at DESC
");

// Calculate statistics
$stats = $conn->query("
  SELECT 
    COUNT(*) as total_orders,
    SUM(total_cost) as total_revenue,
    AVG(total_cost) as avg_order_value,
    SUM(CASE WHEN payment_status = 'Paid' THEN 1 ELSE 0 END) as paid_count,
    SUM(CASE WHEN payment_status = 'Paid' THEN total_cost ELSE 0 END) as paid_revenue
  FROM orders
  WHERE $whereClause
")->fetch_assoc();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#08243c">
<title>Order History - Completed Orders</title>
<link rel="stylesheet" href="../css/admin-theme.css">
<style>
/* Statistics use .kpi-grid/.kpi-card and the filter form uses the shared
   filter-bar styling from admin-theme.css — only the button row below is
   page-specific. */
.action-buttons {
  display: flex;
  align-items: center;
  gap: var(--sp-3);
  flex-wrap: wrap;
  margin-bottom: var(--sp-5);
}
</style>
</head>
<body>
<?php include '../includes/header.php'; ?>

<div class="card">
  <h2><?= uiIcon('history') ?> Order History - Completed Orders</h2>
  <p class="muted" style="margin-bottom: var(--sp-5);">View all completed and picked up orders</p>

  <?php if ($success): ?>
    <div class="success"><?= htmlspecialchars($success) ?></div>
  <?php endif; ?>
  <?php if ($error): ?>
    <div class="error"><?= htmlspecialchars($error) ?></div>
  <?php endif; ?>

  <!-- Statistics -->
  <div class="kpi-grid stagger">
    <div class="kpi-card">
      <div class="kpi-label">Total Completed</div>
      <div class="kpi-value"><?= number_format($stats['total_orders']) ?></div>
    </div>
    <div class="kpi-card">
      <div class="kpi-label">Total Revenue</div>
      <div class="kpi-value">₱<?= number_format($stats['total_revenue'], 2) ?></div>
    </div>
    <div class="kpi-card">
      <div class="kpi-label">Avg Order Value</div>
      <div class="kpi-value">₱<?= number_format($stats['avg_order_value'], 2) ?></div>
    </div>
    <div class="kpi-card">
      <div class="kpi-label">Paid Orders</div>
      <div class="kpi-value"><?= $stats['paid_count'] ?> / <?= $stats['total_orders'] ?></div>
    </div>
  </div>

  <!-- Filter Bar -->
  <form method="get">
      <div>
        <label>Filter by Date</label>
        <input type="date" name="filter_date" value="<?= htmlspecialchars($filterDate) ?>">
      </div>
      <div>
        <label>Filter by Month</label>
        <input type="month" name="filter_month" value="<?= htmlspecialchars($filterMonth) ?>">
      </div>
      <button type="submit" class="btn"><?= uiIcon('search') ?> Filter</button>
      <a href="order_history.php" class="btn btn-neutral">Reset</a>
      <a href="export_csv.php?start=<?= $filterMonth ?: date('Y-m-01') ?>&end=<?= $filterDate ?: date('Y-m-d') ?>" class="btn btn-success"><?= uiIcon('download') ?> Export CSV</a>
  </form>

  <!-- Action Buttons -->
  <div class="action-buttons">
      <button onclick="window.print()" class="btn btn-warning"><?= uiIcon('printer') ?> Print History</button>
    <form method="post" onsubmit="return confirm('This will permanently delete all completed orders from history. Are you sure?');" style="display: inline;">
      <input type="hidden" name="csrf_token" value="<?= esc(getCsrfToken()) ?>">
      <button type="submit" name="clear_history" class="btn btn-danger"><?= uiIcon('trash') ?> Clear All History</button>
    </form>
  </div>

  <!-- Order History Table -->
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th scope="col">Order #</th>
          <th scope="col">Customer</th>
          <th scope="col">Services</th>
          <th scope="col">Mode</th>
          <th scope="col">Payment Method</th>
          <th scope="col">Total</th>
          <th scope="col">Payment Status</th>
          <th scope="col">Order Date</th>
          <th scope="col">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($history->num_rows > 0): ?>
          <?php while ($o = $history->fetch_assoc()): ?>
          <tr class="hover-lift">
            <td><strong>#<?= htmlspecialchars($o['id']) ?></strong></td>
            <td>
              <?= htmlspecialchars($o['customer']) ?><br>
              <small><?= htmlspecialchars($o['email'] ?? '') ?></small>
            </td>
            <td><?= htmlspecialchars($o['options']) ?></td>
            <td><?= htmlspecialchars($o['service_mode']) ?></td>
            <td><?= htmlspecialchars($o['payment_method']) ?></td>
            <td><strong>₱<?= number_format($o['total_cost'], 2) ?></strong></td>
            <td>
              <span class="<?= $o['payment_status'] == 'Paid' ? 'status-paid' : 'status-unpaid' ?>">
                <?= htmlspecialchars($o['payment_status']) ?>
              </span>
            </td>
            <td><?= date('M d, Y h:i A', strtotime($o['created_at'])) ?></td>
            <td>
              <a href="print_receipt.php?id=<?= $o['id'] ?>" target="_blank"
                class="btn btn-ghost btn-sm"
                title="Print Receipt">
                <?= uiIcon('printer') ?>
              </a>
            </td>
          </tr>
          <?php endwhile; ?>
        <?php else: ?>
          <tr>
            <td colspan="9" style="text-align: center; padding: 40px; color: var(--text-muted); font-style: normal;">
              <div class="empty-icon"><?= uiIcon('mail') ?></div>
              <strong>No completed orders yet</strong>
              <p style="margin: 10px 0 0 0; font-size: 14px;">Completed orders will appear here</p>
            </td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($history->num_rows > 0): ?>
  <div style="margin-top: 20px; padding: 15px; background: var(--surface-tint); border-radius: var(--radius-sm); text-align: center;">
    <p class="muted" style="margin: 0;">
      Showing <strong><?= $history->num_rows ?></strong> completed order(s)
      <?php if ($filterDate || $filterMonth): ?>
        | <a href="order_history.php">View all</a>
      <?php endif; ?>
    </p>
  </div>
  <?php endif; ?>
</div>

<script>
// Print functionality
window.onbeforeprint = function() {
  document.querySelector('.card h2').textContent = 'Order History Report - Generated: ' + new Date().toLocaleString();
}
</script>

</body>
</html>
