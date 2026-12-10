<?php
require '../db_connect.php';
/** @var mysqli $conn Connection initialized by db_connect.php. */
$conn = $GLOBALS['conn'];

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
  header('Location: ../index.php');
  exit;
}

$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate = $_GET['end_date'] ?? date('Y-m-d');

$salesData = $conn->query("
  SELECT 
    COUNT(*) as total_orders,
    SUM(CASE WHEN payment_status = 'Paid' THEN total_cost ELSE 0 END) as total_revenue,
    SUM(CASE WHEN payment_status = 'Paid' THEN 1 ELSE 0 END) as paid_orders,
    SUM(CASE WHEN payment_status = 'Unpaid' THEN total_cost ELSE 0 END) as unpaid_amount,
    AVG(total_cost) as avg_order_value
  FROM orders
  WHERE DATE(created_at) BETWEEN '$startDate' AND '$endDate'
")->fetch_assoc();

$dailyBreakdown = $conn->query("
  SELECT 
    DATE(created_at) as date,
    COUNT(*) as orders,
    SUM(CASE WHEN payment_status = 'Paid' THEN total_cost ELSE 0 END) as revenue,
    SUM(CASE WHEN payment_status = 'Paid' THEN 1 ELSE 0 END) as paid_orders
  FROM orders
  WHERE DATE(created_at) BETWEEN '$startDate' AND '$endDate'
  GROUP BY DATE(created_at)
  ORDER BY date DESC
");

$serviceBreakdown = $conn->query("
  SELECT 
    options,
    COUNT(*) as order_count,
    SUM(total_cost) as total_revenue
  FROM orders
  WHERE DATE(created_at) BETWEEN '$startDate' AND '$endDate'
  GROUP BY options
  ORDER BY total_revenue DESC
");

$topCustomers = $conn->query("
  SELECT 
    u.name,
    u.email,
    COUNT(o.id) as order_count,
    SUM(o.total_cost) as total_spent
  FROM orders o
  JOIN users u ON o.user_id = u.id
  WHERE DATE(o.created_at) BETWEEN '$startDate' AND '$endDate'
  GROUP BY o.user_id
  ORDER BY total_spent DESC
  LIMIT 10
");

$paymentMethods = $conn->query("
  SELECT 
    payment_method,
    COUNT(*) as count,
    SUM(total_cost) as total
  FROM orders
  WHERE DATE(created_at) BETWEEN '$startDate' AND '$endDate'
  AND payment_status = 'Paid'
  GROUP BY payment_method
");
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#08243c">
<title>Reports & Analytics</title>
<link rel="stylesheet" href="../css/admin-theme.css">
<style>
.action-buttons { display: flex; gap: 10px; flex-wrap: wrap; margin: var(--sp-5) 0; }

.pct-bar { display: flex; align-items: center; gap: 10px; }
.pct-track {
  flex: 1;
  min-width: 60px;
  height: 8px;
  background: var(--line);
  border-radius: var(--radius-pill);
  overflow: hidden;
}
.pct-fill {
  height: 100%;
  background: var(--aqua);
  border-radius: var(--radius-pill);
}

.rank-top { color: var(--warning-fg); }
.rank-other { color: var(--text-muted); }

@media print { .filter-panel { display: none; } }
</style>
</head>
<body>
<?php include '../includes/header.php'; ?>

<div class="card">
  <h2><?= uiIcon('chart') ?> Sales Reports &amp; Analytics</h2>
  <p class="muted">Comprehensive business insights and performance metrics</p>

  <div class="filter-panel">
    <form method="get">
      <div>
        <label for="start_date">Start Date</label>
        <input type="date" id="start_date" name="start_date" value="<?= htmlspecialchars($startDate) ?>" required>
      </div>
      <div>
        <label for="end_date">End Date</label>
        <input type="date" id="end_date" name="end_date" value="<?= htmlspecialchars($endDate) ?>" required>
      </div>
      <button type="submit" class="btn"><?= uiIcon('search') ?> Filter</button>
      <a href="reports.php" class="btn btn-neutral">Reset</a>
    </form>
  </div>

  <div class="kpi-grid stagger">
    <div class="kpi-card">
      <div class="kpi-label">Total Orders</div>
      <div class="kpi-value"><?= number_format($salesData['total_orders']) ?></div>
    </div>
    <div class="kpi-card">
      <div class="kpi-label">Total Revenue</div>
      <div class="kpi-value">₱<?= number_format($salesData['total_revenue'], 2) ?></div>
    </div>
    <div class="kpi-card">
      <div class="kpi-label">Avg Order Value</div>
      <div class="kpi-value">₱<?= number_format($salesData['avg_order_value'], 2) ?></div>
    </div>
    <div class="kpi-card">
      <div class="kpi-label">Unpaid Amount</div>
      <div class="kpi-value">₱<?= number_format($salesData['unpaid_amount'], 2) ?></div>
    </div>
    <div class="kpi-card">
      <div class="kpi-label">Paid Orders</div>
      <div class="kpi-value"><?= number_format($salesData['paid_orders']) ?></div>
    </div>
  </div>

  <div class="action-buttons">
    <a href="export_csv.php?start=<?= $startDate ?>&end=<?= $endDate ?>" class="btn btn-success"><?= uiIcon('download') ?> Export CSV</a>
    <a href="export_excel.php?start=<?= $startDate ?>&end=<?= $endDate ?>" class="btn btn-accent"><?= uiIcon('chart') ?> Export Excel</a>
    <button onclick="window.print()" class="btn btn-warning"><?= uiIcon('printer') ?> Print Report</button>
  </div>

  <div class="dashboard-section">
    <h3><?= uiIcon('calendar') ?> Daily Sales Breakdown</h3>
    <div class="table-wrap">
    <table class="table">
      <thead>
        <tr><th scope="col">Date</th><th scope="col">Orders</th><th scope="col">Paid Orders</th><th scope="col">Revenue</th><th scope="col">Avg per Order</th></tr>
      </thead>
      <tbody>
      <?php if ($dailyBreakdown->num_rows > 0): ?>
        <?php while ($day = $dailyBreakdown->fetch_assoc()): ?>
        <tr>
          <td><strong><?= date('M d, Y (D)', strtotime($day['date'])) ?></strong></td>
          <td><?= $day['orders'] ?></td>
          <td><?= $day['paid_orders'] ?></td>
          <td><strong>₱<?= number_format($day['revenue'], 2) ?></strong></td>
          <td>₱<?= $day['orders'] > 0 ? number_format($day['revenue'] / $day['orders'], 2) : '0.00' ?></td>
        </tr>
        <?php endwhile; ?>
      <?php else: ?>
        <tr><td colspan="5">No data for selected period</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
    </div>
  </div>

  <div class="dashboard-section">
    <h3><?= uiIcon('laundry') ?> Service Performance</h3>
    <div class="table-wrap">
    <table class="table">
      <thead>
        <tr><th scope="col">Service</th><th scope="col">Orders</th><th scope="col">Total Revenue</th><th scope="col">Avg per Order</th><th scope="col">% of Total</th></tr>
      </thead>
      <tbody>
      <?php if ($serviceBreakdown->num_rows > 0): ?>
        <?php while ($service = $serviceBreakdown->fetch_assoc()): 
          $percentage = $salesData['total_revenue'] > 0 ? ($service['total_revenue'] / $salesData['total_revenue']) * 100 : 0;
        ?>
        <tr>
          <td><strong><?= htmlspecialchars($service['options']) ?></strong></td>
          <td><?= $service['order_count'] ?></td>
          <td><strong>₱<?= number_format($service['total_revenue'], 2) ?></strong></td>
          <td>₱<?= number_format($service['total_revenue'] / $service['order_count'], 2) ?></td>
          <td>
            <div class="pct-bar">
              <div class="pct-track">
                <div class="pct-fill" style="width: <?= $percentage ?>%;"></div>
              </div>
              <span><?= number_format($percentage, 1) ?>%</span>
            </div>
          </td>
        </tr>
        <?php endwhile; ?>
      <?php else: ?>
        <tr><td colspan="5">No service data</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
    </div>
  </div>

  <div class="dashboard-section">
    <h3><?= uiIcon('award') ?> Top Customers</h3>
    <div class="table-wrap">
    <table class="table">
      <thead>
        <tr><th scope="col">Rank</th><th scope="col">Customer Name</th><th scope="col">Email</th><th scope="col">Orders</th><th scope="col">Total Spent</th><th scope="col">Avg per Order</th></tr>
      </thead>
      <tbody>
      <?php if ($topCustomers->num_rows > 0): ?>
        <?php $rank = 1; while ($customer = $topCustomers->fetch_assoc()): ?>
        <tr>
          <td class="center">
            <strong class="<?= $rank <= 3 ? 'rank-top' : 'rank-other' ?>">
              <?= $rank <= 3 ? uiIcon('award') : $rank ?>
            </strong>
          </td>
          <td><strong><?= htmlspecialchars($customer['name']) ?></strong></td>
          <td><?= htmlspecialchars($customer['email']) ?></td>
          <td><?= $customer['order_count'] ?></td>
          <td><strong>₱<?= number_format($customer['total_spent'], 2) ?></strong></td>
          <td>₱<?= number_format($customer['total_spent'] / $customer['order_count'], 2) ?></td>
        </tr>
        <?php $rank++; endwhile; ?>
      <?php else: ?>
        <tr><td colspan="6">No customer data</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
    </div>
  </div>

  <div class="dashboard-section">
    <h3><?= uiIcon('card') ?> Payment Method Breakdown</h3>
    <div class="table-wrap">
    <table class="table">
      <thead>
        <tr><th scope="col">Payment Method</th><th scope="col">Transactions</th><th scope="col">Total Amount</th><th scope="col">% of Total</th></tr>
      </thead>
      <tbody>
      <?php if ($paymentMethods->num_rows > 0): ?>
        <?php while ($pm = $paymentMethods->fetch_assoc()): 
          $percentage = $salesData['total_revenue'] > 0 ? ($pm['total'] / $salesData['total_revenue']) * 100 : 0;
        ?>
        <tr>
          <td><strong><?= htmlspecialchars($pm['payment_method']) ?></strong></td>
          <td><?= $pm['count'] ?></td>
          <td><strong>₱<?= number_format($pm['total'], 2) ?></strong></td>
          <td><?= number_format($percentage, 1) ?>%</td>
        </tr>
        <?php endwhile; ?>
      <?php else: ?>
        <tr><td colspan="4">No payment data</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
    </div>
  </div>
</div>

</body>
</html>
