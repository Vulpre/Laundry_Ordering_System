<?php
require '../db_connect.php';
/** @var mysqli $conn Connection initialized by db_connect.php. */
$conn = $GLOBALS['conn'];

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
  header('Location: ../index.php');
  exit;
}

$thisMonth = date('Y-m');
$lastMonth = date('Y-m', strtotime('-1 month'));

// Monthly comparison
$thisMonthData = $conn->query("
  SELECT 
    COUNT(*) as orders,
    SUM(CASE WHEN payment_status = 'Paid' THEN total_cost ELSE 0 END) as revenue
  FROM orders 
  WHERE DATE_FORMAT(created_at, '%Y-%m') = '$thisMonth'
")->fetch_assoc();

$lastMonthData = $conn->query("
  SELECT 
    COUNT(*) as orders,
    SUM(CASE WHEN payment_status = 'Paid' THEN total_cost ELSE 0 END) as revenue
  FROM orders 
  WHERE DATE_FORMAT(created_at, '%Y-%m') = '$lastMonth'
")->fetch_assoc();

// Last 7 days data (single grouped query instead of one query per day)
$startDate = date('Y-m-d', strtotime('-6 days'));
$endDate   = date('Y-m-d');

$weekStmt = $conn->prepare("
    SELECT DATE(created_at) AS d,
           COUNT(*) AS orders,
           IFNULL(SUM(CASE WHEN payment_status = 'Paid' THEN total_cost ELSE 0 END), 0) AS revenue
    FROM orders
    WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY DATE(created_at)
");
$weekStmt->bind_param('ss', $startDate, $endDate);
$weekStmt->execute();
$byDay = [];
$weekResult = $weekStmt->get_result();
while ($row = $weekResult->fetch_assoc()) {
    $byDay[$row['d']] = $row;
}
$weekStmt->close();

$last7Days = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $dayData = $byDay[$date] ?? ['orders' => 0, 'revenue' => 0];

    $last7Days[] = [
        'date' => date('D', strtotime($date)),
        'orders' => $dayData['orders'],
        'revenue' => $dayData['revenue']
    ];
}

// Peak hours analysis
$peakHours = $conn->query("
  SELECT 
    HOUR(created_at) as hour,
    COUNT(*) as order_count
  FROM orders
  WHERE DATE(created_at) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
  GROUP BY HOUR(created_at)
  ORDER BY order_count DESC
  LIMIT 5
");

// Customer retention
$totalCustomers = $conn->query("SELECT COUNT(DISTINCT user_id) as count FROM orders")->fetch_assoc()['count'];
$repeatCustomers = $conn->query("
  SELECT COUNT(*) as count FROM (
    SELECT user_id FROM orders 
    GROUP BY user_id 
    HAVING COUNT(*) > 1
  ) as repeat_customers
")->fetch_assoc()['count'];

$retentionRate = $totalCustomers > 0 ? ($repeatCustomers / $totalCustomers) * 100 : 0;

// Average order processing time
$avgProcessingTime = $conn->query("
  SELECT AVG(TIMESTAMPDIFF(HOUR, created_at, updated_at)) as avg_hours
  FROM orders
  WHERE status = 'Pickup' AND updated_at IS NOT NULL
")->fetch_assoc()['avg_hours'] ?? 0;
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#08243c">
<title>Business Analytics</title>
<link rel="stylesheet" href="../css/admin-theme.css">
<style>
.analytics-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
  gap: var(--sp-4);
  margin: var(--sp-5) 0;
}
.analytics-card {
  background: var(--surface);
  border: 1px solid var(--line);
  border-radius: var(--radius);
  padding: var(--sp-5);
  box-shadow: var(--shadow-sm);
}
.analytics-card h3 { color: var(--navy-900); margin-bottom: var(--sp-4); font-size: 18px; }

.comparison-box {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: var(--sp-3);
  padding: var(--sp-4);
  background: var(--surface-tint);
  border-radius: var(--radius-sm);
  margin: 10px 0;
}
.comparison-label { font-size: 13px; color: var(--text-muted); font-weight: 600; }
.comparison-value { font-size: 24px; font-weight: 700; color: var(--navy-900); }
.trend-indicator { font-size: 14px; font-weight: 600; display: flex; align-items: center; gap: 5px; }
.trend-up { color: var(--success-fg); }
.trend-down { color: var(--danger-fg); }

.chart-container { margin: var(--sp-5) 0; overflow-x: auto; }
.bar-chart { display: flex; align-items: flex-end; gap: 10px; height: 200px; min-width: 320px; }
.bar {
  flex: 1;
  min-width: 22px;
  background: linear-gradient(to top, var(--aqua-dark), var(--aqua));
  border-radius: var(--radius-sm) var(--radius-sm) 0 0;
  position: relative;
  display: flex;
  flex-direction: column;
  justify-content: flex-end;
  align-items: center;
  transition: transform var(--dur) var(--ease);
}
.bar:hover { background: linear-gradient(to top, var(--navy-700), var(--aqua-dark)); transform: translateY(-5px); }
.bar-label { font-size: 11px; color: var(--text-muted); margin-top: 8px; text-align: center; }
.bar-value { font-size: 12px; color: #fff; font-weight: 600; padding: 5px; }

.metric-box {
  background: var(--surface-tint);
  padding: var(--sp-5);
  border-radius: var(--radius);
  text-align: center;
  border-left: 4px solid var(--aqua);
}
.metric-value { font-size: clamp(1.7rem, 1.3rem + 1.4vw, 2.25rem); font-weight: 700; color: var(--navy-900); line-height: 1.2; }
.metric-label { font-size: 13px; color: var(--text-muted); margin-top: 8px; }

.peak-hours-list { list-style: none; padding: 0; margin: 0; }
.peak-hours-list li {
  padding: var(--sp-3);
  background: var(--surface-tint);
  border-radius: var(--radius-sm);
  margin: 8px 0;
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: var(--sp-3);
}
.hour-badge {
  background: var(--navy-700);
  color: #fff;
  padding: 5px 12px;
  border-radius: var(--radius-pill);
  font-weight: 600;
  font-size: 12px;
}

.stat-row {
  display: flex;
  justify-content: space-between;
  gap: var(--sp-3);
  margin: 5px 0;
  font-size: 13px;
  color: var(--text-muted);
}
.stat-row strong { color: var(--navy-900); }
.stat-row strong.positive { color: var(--success-fg); }

.info-panel { margin-top: var(--sp-4); padding: var(--sp-4); background: var(--aqua-soft); border-radius: var(--radius); }
.note-panel { margin-top: var(--sp-4); padding: var(--sp-4); background: var(--warning-bg); border-radius: var(--radius); text-align: center; }
.note-panel p { margin: 0; color: var(--warning-fg); font-size: 13px; }
</style>
</head>
<body>
<?php include '../includes/header.php'; ?>

<div class="card">
  <h2><?= uiIcon('chart') ?> Business Analytics</h2>
  <p class="muted">Deep insights into your laundry business performance and trends.</p>

  <!-- Monthly Comparison -->
  <div class="analytics-grid stagger">
    <div class="analytics-card">
      <h3><?= uiIcon('chart') ?> Monthly Performance</h3>
      
      <div class="comparison-box">
        <div>
          <div class="comparison-label">This Month</div>
          <div class="comparison-value">₱<?= number_format($thisMonthData['revenue'], 2) ?></div>
          <div style="font-size: 13px; color: #6b7280; margin-top: 5px;"><?= $thisMonthData['orders'] ?> orders</div>
        </div>
        <?php 
        $revenueChange = $lastMonthData['revenue'] > 0 ? 
          (($thisMonthData['revenue'] - $lastMonthData['revenue']) / $lastMonthData['revenue']) * 100 : 0;
        $isPositive = $revenueChange >= 0;
        ?>
        <div class="trend-indicator <?= $isPositive ? 'trend-up' : 'trend-down' ?>">
          <?= $isPositive ? '↑' : '↓' ?> <?= abs(number_format($revenueChange, 1)) ?>%
        </div>
      </div>

      <div class="comparison-box">
        <div>
          <div class="comparison-label">Last Month</div>
          <div class="comparison-value">₱<?= number_format($lastMonthData['revenue'], 2) ?></div>
          <div style="font-size: 13px; color: #6b7280; margin-top: 5px;"><?= $lastMonthData['orders'] ?> orders</div>
        </div>
      </div>
    </div>

    <div class="analytics-card">
      <h3><?= uiIcon('history') ?> Customer Retention</h3>
      <div class="metric-box">
        <div class="metric-value"><?= number_format($retentionRate, 1) ?>%</div>
        <div class="metric-label">Repeat Customer Rate</div>
      </div>
      <div style="margin-top: 15px; padding: 15px; background: #f0f9ff; border-radius: 8px;">
        <div style="display: flex; justify-content: space-between; margin: 5px 0;">
          <span style="color: #6b7280; font-size: 13px;">Total Customers:</span>
          <strong><?= $totalCustomers ?></strong>
        </div>
        <div style="display: flex; justify-content: space-between; margin: 5px 0;">
          <span style="color: #6b7280; font-size: 13px;">Repeat Customers:</span>
          <strong style="color: #10b981;"><?= $repeatCustomers ?></strong>
        </div>
      </div>
    </div>

    <div class="analytics-card">
      <h3><?= uiIcon('clock') ?> Processing Time</h3>
      <div class="metric-box">
        <div class="metric-value"><?= number_format($avgProcessingTime, 1) ?>h</div>
        <div class="metric-label">Average Processing Time</div>
      </div>
      <div style="margin-top: 15px; padding: 15px; background: #fef3c7; border-radius: 8px; text-align: center;">
        <p style="color: #92400e; font-size: 13px; margin: 0;">
          <?php if ($avgProcessingTime < 24): ?>
            <?= uiIcon('check') ?> Excellent! Orders processed within 24 hours
          <?php elseif ($avgProcessingTime < 48): ?>
            <?= uiIcon('info') ?> Good! Most orders processed within 2 days
          <?php else: ?>
            <?= uiIcon('clock') ?> Consider optimizing workflow
          <?php endif; ?>
        </p>
      </div>
    </div>
  </div>

  <!-- Last 7 Days Chart -->
  <div class="analytics-card" style="margin: 20px 0;">
    <h3><?= uiIcon('calendar') ?> Last 7 Days Performance</h3>
    <div class="chart-container">
      <div class="bar-chart">
        <?php 
        $maxRevenue = max(array_column($last7Days, 'revenue'));
        foreach ($last7Days as $day): 
          $height = $maxRevenue > 0 ? ($day['revenue'] / $maxRevenue) * 100 : 0;
        ?>
        <div style="flex: 1; display: flex; flex-direction: column; align-items: center;">
          <div class="bar" style="height: <?= $height ?>%; min-height: 20px;" title="₱<?= number_format($day['revenue'], 2) ?>">
            <div class="bar-value"><?= $day['orders'] ?></div>
          </div>
          <div class="bar-label"><?= $day['date'] ?></div>
        </div>
        <?php endforeach; ?>
      </div>
      <div style="text-align: center; margin-top: 15px; color: #6b7280; font-size: 13px;">
        Orders per day (Bar height represents revenue)
      </div>
    </div>
  </div>

  <!-- Peak Hours -->
  <div class="analytics-card">
    <h3><?= uiIcon('clock') ?> Peak Business Hours</h3>
    <p style="color: #6b7280; font-size: 14px; margin-bottom: 15px;">Top 5 busiest hours based on last 30 days</p>
    <ul class="peak-hours-list">
      <?php while ($hour = $peakHours->fetch_assoc()): ?>
      <li>
        <span class="hour-badge">
          <?= $hour['hour'] == 0 ? '12 AM' : ($hour['hour'] < 12 ? $hour['hour'] . ' AM' : ($hour['hour'] == 12 ? '12 PM' : ($hour['hour'] - 12) . ' PM')) ?>
        </span>
        <span style="font-weight: 600; color: #1f2937;"><?= $hour['order_count'] ?> orders</span>
      </li>
      <?php endwhile; ?>
    </ul>
  </div>
</div>

</body>
</html>
