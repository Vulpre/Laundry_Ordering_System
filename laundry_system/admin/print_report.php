<?php
require '../db_connect.php';
/** @var mysqli $conn Connection initialized by db_connect.php. */
$conn = $GLOBALS['conn'];
require_once __DIR__ . '/../includes/constants.php'; // orderStatusBadge()/labels (idempotent)

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
  header('Location: ../index.php');
  exit;
}

$reportType = $_GET['type'] ?? 'daily';
$date = $_GET['date'] ?? date('Y-m-d');

switch ($reportType) {
  case 'daily':
    $title = "Daily Sales Report - " . date('F d, Y', strtotime($date));
    $whereClause = "DATE(created_at) = '$date'";
    break;
  case 'weekly':
    $startOfWeek = date('Y-m-d', strtotime('monday this week', strtotime($date)));
    $endOfWeek = date('Y-m-d', strtotime('sunday this week', strtotime($date)));
    $title = "Weekly Sales Report - " . date('F d', strtotime($startOfWeek)) . " to " . date('F d, Y', strtotime($endOfWeek));
    $whereClause = "DATE(created_at) BETWEEN '$startOfWeek' AND '$endOfWeek'";
    break;
  case 'monthly':
    $month = date('Y-m', strtotime($date));
    $title = "Monthly Sales Report - " . date('F Y', strtotime($date));
    $whereClause = "DATE_FORMAT(created_at, '%Y-%m') = '$month'";
    break;
  default:
    $title = "Sales Report";
    $whereClause = "1=1";
}

$summary = $conn->query("
  SELECT 
    COUNT(*) as total_orders,
    SUM(CASE WHEN payment_status = 'Paid' THEN total_cost ELSE 0 END) as total_revenue,
    SUM(CASE WHEN payment_status = 'Paid' THEN 1 ELSE 0 END) as paid_orders,
    SUM(CASE WHEN payment_status != 'Paid' THEN total_cost ELSE 0 END) as unpaid_amount,
    AVG(total_cost) as avg_order_value,
    COUNT(CASE WHEN status = 'Pending' THEN 1 END) as pending_count,
    COUNT(CASE WHEN status = 'In Progress' THEN 1 END) as progress_count,
    COUNT(CASE WHEN status = 'Ready' THEN 1 END) as ready_count,
    COUNT(CASE WHEN status = 'Pickup' THEN 1 END) as completed_count
  FROM orders
  WHERE $whereClause
")->fetch_assoc();

$orders = $conn->query("
  SELECT o.*, u.name as customer, u.email
  FROM orders o
  JOIN users u ON o.user_id = u.id
  WHERE $whereClause
  ORDER BY o.created_at DESC
");

$services = $conn->query("
  SELECT options, COUNT(*) as count, SUM(total_cost) as revenue
  FROM orders
  WHERE $whereClause
  GROUP BY options
  ORDER BY revenue DESC
");

$paymentMethods = $conn->query("
  SELECT payment_method, COUNT(*) as count, SUM(total_cost) as total
  FROM orders
  WHERE $whereClause AND payment_status = 'Paid'
  GROUP BY payment_method
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#08243c">
<title><?= $title ?></title>
<link rel="stylesheet" href="../css/design-system.css">
<style>
@media print {
  .no-print { display: none !important; }
  body { margin: 0; padding: 20px; }
  .page-break { page-break-before: always; }
}

* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'Segoe UI', Arial, sans-serif; padding: 40px; background: var(--bg); }
.report-container { max-width: 1000px; margin: 0 auto; background: var(--surface); padding: 40px; box-shadow: var(--shadow-lg); }
.report-header { text-align: center; border-bottom: 3px solid var(--aqua); padding-bottom: 20px; margin-bottom: 30px; }
.report-header h1 { font-size: 28px; color: var(--navy-900); margin-bottom: 10px; }
.report-header .subtitle { font-size: 18px; color: var(--text-muted); font-weight: 600; }
.report-header .meta { font-size: 12px; color: var(--text-faint); margin-top: 10px; }
.summary-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin: 30px 0; }
.summary-box { background: var(--surface-tint); border-left: 4px solid var(--aqua); padding: 20px; border-radius: var(--radius-sm); }
.summary-box.revenue { border-left-color: var(--success-fg); }
.summary-box.orders { border-left-color: var(--warning-fg); }
.summary-box.unpaid { border-left-color: var(--danger-fg); }
.summary-label { font-size: 12px; color: var(--text-muted); text-transform: uppercase; font-weight: 600; margin-bottom: 8px; }
.summary-value { font-size: 28px; font-weight: 700; color: var(--navy-900); }
.report-section { margin: 30px 0; }
.section-title { display: block; font-size: 18px; font-weight: 700; color: var(--navy-900); margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid var(--line); }
table { width: 100%; border-collapse: collapse; margin: 15px 0; }
th { background: var(--navy-900); color: white; padding: 12px; text-align: left; font-size: 13px; text-transform: uppercase; }
td { padding: 10px 12px; border-bottom: 1px solid var(--line); font-size: 13px; }
tr:hover { background: var(--aqua-soft); }
.status-badge { padding: 4px 10px; border-radius: var(--radius-pill); font-size: 11px; font-weight: 600; }
.status-pending { background: var(--st-received-bg); color: var(--st-received-fg); }
.status-progress { background: var(--st-washing-bg); color: var(--st-washing-fg); }
.status-ready { background: var(--st-ready-bg); color: var(--st-ready-fg); }
.status-pickup { background: var(--st-picked-bg); color: var(--st-picked-fg); }
.report-footer { margin-top: 50px; padding-top: 20px; border-top: 2px solid var(--line); text-align: center; color: var(--text-muted); font-size: 12px; }
.print-controls { position: fixed; top: 20px; right: 20px; background: var(--surface); padding: 15px; border-radius: var(--radius); box-shadow: var(--shadow-lg); z-index: 1000; }
.print-btn { background: var(--navy-700); color: white; border: none; padding: 10px 20px; border-radius: var(--radius-sm); cursor: pointer; font-weight: 600; margin: 5px 0; display: block; width: 100%; }
.print-btn:hover { background: var(--navy-800); }
.print-btn.secondary { background: var(--text-muted); }
.chart-bar { height: 30px; background: var(--line); border-radius: var(--radius-sm); overflow: hidden; margin: 10px 0; }
.chart-fill { height: 100%; background: linear-gradient(90deg, var(--aqua), var(--navy-700)); display: flex; align-items: center; padding: 0 10px; color: white; font-size: 12px; font-weight: 600; }
</style>
</head>
<body>

<div class="print-controls no-print">
  <button class="print-btn" onclick="window.print()"><?= uiIcon('printer') ?> Print Report</button>
  <button class="print-btn secondary" onclick="window.close()"><?= uiIcon('x') ?> Close</button>
  <select onchange="location.href='print_report.php?type='+this.value" class="print-btn" style="cursor: pointer;">
    <option value="daily" <?= $reportType === 'daily' ? 'selected' : '' ?>>Daily Report</option>
    <option value="weekly" <?= $reportType === 'weekly' ? 'selected' : '' ?>>Weekly Report</option>
    <option value="monthly" <?= $reportType === 'monthly' ? 'selected' : '' ?>>Monthly Report</option>
  </select>
</div>

<div class="report-container">
  <div class="report-header">
    <h1><?= uiIcon('laundry') ?> LAUNDRY MANAGEMENT SYSTEM</h1>
    <div class="subtitle"><?= $title ?></div>
    <div class="meta">
      Generated on <?= date('F d, Y h:i A') ?> by <?= htmlspecialchars($_SESSION['name']) ?>
    </div>
  </div>

  <div class="summary-grid">
    <div class="summary-box revenue">
      <div class="summary-label">Total Revenue</div>
      <div class="summary-value">₱<?= number_format($summary['total_revenue'], 2) ?></div>
    </div>
    <div class="summary-box orders">
      <div class="summary-label">Total Orders</div>
      <div class="summary-value"><?= $summary['total_orders'] ?></div>
    </div>
    <div class="summary-box">
      <div class="summary-label">Avg Order Value</div>
      <div class="summary-value">₱<?= number_format($summary['avg_order_value'], 2) ?></div>
    </div>
    <div class="summary-box unpaid">
      <div class="summary-label">Unpaid Amount</div>
      <div class="summary-value">₱<?= number_format($summary['unpaid_amount'], 2) ?></div>
    </div>
  </div>

  <div class="report-section">
    <h3 class="section-title">Order Status Distribution</h3>
    <table>
      <tr><th>Status</th><th>Count</th><th>Percentage</th></tr>
      <tr>
        <td><?= orderStatusBadge('Pending') ?></td>
        <td><?= $summary['pending_count'] ?></td>
        <td><?= $summary['total_orders'] > 0 ? number_format(($summary['pending_count'] / $summary['total_orders']) * 100, 1) : 0 ?>%</td>
      </tr>
      <tr>
        <td><?= orderStatusBadge('In Progress') ?></td>
        <td><?= $summary['progress_count'] ?></td>
        <td><?= $summary['total_orders'] > 0 ? number_format(($summary['progress_count'] / $summary['total_orders']) * 100, 1) : 0 ?>%</td>
      </tr>
      <tr>
        <td><?= orderStatusBadge('Ready') ?></td>
        <td><?= $summary['ready_count'] ?></td>
        <td><?= $summary['total_orders'] > 0 ? number_format(($summary['ready_count'] / $summary['total_orders']) * 100, 1) : 0 ?>%</td>
      </tr>
      <tr>
        <td><?= orderStatusBadge('Pickup') ?></td>
        <td><?= $summary['completed_count'] ?></td>
        <td><?= $summary['total_orders'] > 0 ? number_format(($summary['completed_count'] / $summary['total_orders']) * 100, 1) : 0 ?>%</td>
      </tr>
    </table>
  </div>

  <div class="report-section">
    <h3 class="section-title">Service Performance</h3>
    <?php while ($service = $services->fetch_assoc()): 
      $percentage = $summary['total_revenue'] > 0 ? ($service['revenue'] / $summary['total_revenue']) * 100 : 0;
    ?>
    <div style="margin: 15px 0;">
      <div style="display: flex; justify-content: space-between; margin-bottom: 5px;">
        <strong><?= htmlspecialchars($service['options']) ?></strong>
        <span>₱<?= number_format($service['revenue'], 2) ?> (<?= $service['count'] ?> orders)</span>
      </div>
      <div class="chart-bar">
        <div class="chart-fill" style="width: <?= $percentage ?>%;">
          <?= number_format($percentage, 1) ?>%
        </div>
      </div>
    </div>
    <?php endwhile; ?>
  </div>

  <?php if ($paymentMethods->num_rows > 0): ?>
  <div class="report-section">
    <h3 class="section-title">Payment Methods</h3>
    <table>
      <tr><th>Method</th><th>Transactions</th><th>Total Amount</th></tr>
      <?php while ($pm = $paymentMethods->fetch_assoc()): ?>
      <tr>
        <td><?= htmlspecialchars($pm['payment_method']) ?></td>
        <td><?= $pm['count'] ?></td>
        <td><strong>₱<?= number_format($pm['total'], 2) ?></strong></td>
      </tr>
      <?php endwhile; ?>
    </table>
  </div>
  <?php endif; ?>

  <div class="page-break"></div>

  <div class="report-section">
    <h3 class="section-title">Detailed Order List</h3>
    <table>
      <tr><th>Order #</th><th>Customer</th><th>Services</th><th>Amount</th><th>Status</th><th>Payment</th><th>Date</th></tr>
      <?php while ($order = $orders->fetch_assoc()): ?>
      <tr>
        <td><strong>#<?= $order['id'] ?></strong></td>
        <td><?= htmlspecialchars($order['customer']) ?></td>
        <td><?= htmlspecialchars($order['options']) ?></td>
        <td><strong>₱<?= number_format($order['total_cost'], 2) ?></strong></td>
        <td><?= orderStatusBadge($order['status']) ?></td>
        <td><?= $order['payment_status'] ?></td>
        <td><?= date('M d, Y', strtotime($order['created_at'])) ?></td>
      </tr>
      <?php endwhile; ?>
    </table>
  </div>

  <div class="report-footer">
    <p><strong>© <?= date('Y') ?> Laundry Management System</strong></p>
    <p>This is a computer-generated report. No signature required.</p>
    <p style="margin-top: 10px;">For inquiries: info@laundrysystem.com | Tel: (02) 1234-5678</p>
  </div>
</div>

<script>
if (window.location.href.indexOf('auto_print=1') > -1) {
  setTimeout(() => window.print(), 1000);
}
</script>

</body>
</html>
