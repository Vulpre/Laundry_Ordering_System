<?php
// This is a widget that can be included in dashboard or other pages
require '../db_connect.php';
/** @var mysqli $conn Connection initialized by db_connect.php. */
$conn = $GLOBALS['conn'];

// When requested directly (not included), only admins may view these stats.
if (basename($_SERVER['PHP_SELF'] ?? '') === 'quick_stats.php') {
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
        header('Location: ../index.php');
        exit;
    }
}

$today = date('Y-m-d');

// Today's stats
$todayStats = $conn->query("
  SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN payment_status = 'Paid' THEN total_cost ELSE 0 END) as revenue,
    COUNT(CASE WHEN status = 'Pending' THEN 1 END) as pending,
    COUNT(CASE WHEN status = 'Ready' THEN 1 END) as ready
  FROM orders 
  WHERE DATE(created_at) = '$today'
")->fetch_assoc();

// Pending payments
$pendingPayments = $conn->query("
  SELECT COUNT(*) as count, SUM(total_cost) as amount 
  FROM orders 
  WHERE payment_status != 'Paid'
")->fetch_assoc();

// Recent activity
$recentActivity = $conn->query("
  SELECT o.id, u.name, o.status, o.created_at
  FROM orders o
  JOIN users u ON o.user_id = u.id
  ORDER BY o.created_at DESC
  LIMIT 5
");
?>

<div class="dashboard-section">
  <h3><?= uiIcon('chart') ?> Quick Stats</h3>

  <div class="kpi-grid stagger">
    <div class="kpi-card">
      <div class="kpi-label">Today's Orders</div>
      <div class="kpi-value"><?= $todayStats['total'] ?></div>
    </div>

    <div class="kpi-card">
      <div class="kpi-label">Today's Revenue</div>
      <div class="kpi-value">₱<?= number_format($todayStats['revenue'], 0) ?></div>
    </div>

    <div class="kpi-card">
      <div class="kpi-label">Pending Orders</div>
      <div class="kpi-value"><?= $todayStats['pending'] ?></div>
    </div>

    <div class="kpi-card">
      <div class="kpi-label">Unpaid (<?= $pendingPayments['count'] ?>)</div>
      <div class="kpi-value">₱<?= number_format($pendingPayments['amount'], 0) ?></div>
    </div>
  </div>

  <h4 style="font-size: 14px; margin: 15px 0 10px 0; color: var(--text);">Recent Activity</h4>
  <div style="max-height: 200px; overflow-y: auto;">
    <?php while ($activity = $recentActivity->fetch_assoc()): ?>
    <div class="panel hover-lift" style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 8px; padding: 10px 12px;">
      <div>
        <strong>#<?= $activity['id'] ?></strong> - <?= htmlspecialchars($activity['name']) ?>
        <span style="font-size: 11px; color: var(--text-muted); margin-left: 10px;"><?= date('g:i A', strtotime($activity['created_at'])) ?></span>
      </div>
      <?= orderStatusBadge($activity['status']) ?>
    </div>
    <?php endwhile; ?>
  </div>
</div>
