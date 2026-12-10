<?php

require '../db_connect.php';
/** @var mysqli $conn Connection initialized by db_connect.php. */
$conn = $GLOBALS['conn'];
require '../includes/constants.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== ROLE_ADMIN) {
    header('Location: ../index.php');
    exit;
}

$today      = date('Y-m-d');
$thisMonth  = date('Y-m');
$lastMonth  = date('Y-m', strtotime('-1 month'));

// Single aggregate query for all order metrics (was one query per metric)
$statsStmt = $conn->prepare("
    SELECT
        COUNT(*) AS total_orders,
        IFNULL(SUM(CASE WHEN DATE(created_at) = ? THEN 1 ELSE 0 END), 0) AS today_orders,
        IFNULL(SUM(CASE WHEN DATE(created_at) = ? AND payment_status = 'Paid' THEN total_cost ELSE 0 END), 0) AS today_revenue,
        IFNULL(SUM(CASE WHEN DATE_FORMAT(created_at, '%Y-%m') = ? THEN 1 ELSE 0 END), 0) AS month_orders,
        IFNULL(SUM(CASE WHEN DATE_FORMAT(created_at, '%Y-%m') = ? AND payment_status = 'Paid' THEN total_cost ELSE 0 END), 0) AS month_revenue,
        IFNULL(SUM(CASE WHEN DATE_FORMAT(created_at, '%Y-%m') = ? AND payment_status = 'Paid' THEN total_cost ELSE 0 END), 0) AS last_month_revenue,
        IFNULL(SUM(CASE WHEN payment_status = 'Paid' THEN total_cost ELSE 0 END), 0) AS total_revenue,
        IFNULL(SUM(CASE WHEN payment_status != 'Paid' THEN total_cost ELSE 0 END), 0) AS pending_payments,
        IFNULL(SUM(CASE WHEN status NOT IN ('Pickup') THEN 1 ELSE 0 END), 0) AS active_orders,
        IFNULL(SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END), 0) AS pending_orders,
        IFNULL(SUM(CASE WHEN status = 'In Progress' THEN 1 ELSE 0 END), 0) AS in_progress_orders,
        IFNULL(SUM(CASE WHEN status = 'Ready' THEN 1 ELSE 0 END), 0) AS ready_orders,
        IFNULL(SUM(CASE WHEN status = 'Pickup' THEN 1 ELSE 0 END), 0) AS completed_orders
    FROM orders
");
$statsStmt->bind_param('sssss', $today, $today, $thisMonth, $thisMonth, $lastMonth);
$statsStmt->execute();
$s = $statsStmt->get_result()->fetch_assoc() ?: [];
$statsStmt->close();

$todayOrders      = $s['today_orders'] ?? 0;
$todayRevenue     = $s['today_revenue'] ?? 0;
$monthOrders      = $s['month_orders'] ?? 0;
$monthRevenue     = $s['month_revenue'] ?? 0;
$lastMonthRevenue = $s['last_month_revenue'] ?? 0;
$totalOrders      = $s['total_orders'] ?? 0;
$activeOrders     = $s['active_orders'] ?? 0;
$totalRevenue     = $s['total_revenue'] ?? 0;
$pendingPayments  = $s['pending_payments'] ?? 0;
$pendingOrders    = $s['pending_orders'] ?? 0;
$inProgressOrders = $s['in_progress_orders'] ?? 0;
$readyOrders      = $s['ready_orders'] ?? 0;
$completedOrders  = $s['completed_orders'] ?? 0;

$revenueGrowth = $lastMonthRevenue > 0
    ? (($monthRevenue - $lastMonthRevenue) / $lastMonthRevenue) * 100
    : 0;

$avgOrderValue = $totalOrders > 0
    ? $totalRevenue / $totalOrders
    : 0;

// Customer counts (single query)
$customerStmt = $conn->prepare("
    SELECT
        COUNT(*) AS total_customers,
        IFNULL(SUM(CASE WHEN DATE_FORMAT(created_at, '%Y-%m') = ? THEN 1 ELSE 0 END), 0) AS new_customers_month
    FROM users
    WHERE role = 'user'
");
$customerStmt->bind_param('s', $thisMonth);
$customerStmt->execute();
$c = $customerStmt->get_result()->fetch_assoc() ?: [];
$customerStmt->close();

$totalCustomers    = $c['total_customers'] ?? 0;
$newCustomersMonth = $c['new_customers_month'] ?? 0;

$recentOrders = $conn->query("
    SELECT 
        o.id,
        COALESCE(o.customer_name, u.name) AS customer,
        o.total_cost,
        o.status,
        o.payment_status,
        o.created_at
    FROM orders o
    LEFT JOIN users u ON o.user_id = u.id
    ORDER BY o.created_at DESC
    LIMIT 10
");
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#08243c">
    <title>Admin Dashboard - Laundry Management System</title>
    <link rel="stylesheet" href="../css/admin-theme.css">

    <style>
        /* Decorative water bubbles for the dashboard header (gentle, one layer) */
        .bubbles {
            position: absolute;
            inset: 0;
            overflow: hidden;
            pointer-events: none;
            z-index: 0;
        }
        .bubbles span {
            position: absolute;
            bottom: -30px;
            border-radius: 50%;
            background: radial-gradient(circle at 32% 30%, rgba(255,255,255,0.9), rgba(6,182,212,0.35));
            border: 1px solid rgba(6,182,212,0.35);
            animation: ds-bubble-rise 16s linear infinite;
            opacity: 0;
        }
        .bubbles span:nth-child(1) { left: 6%;  width: 16px; height: 16px; animation-delay: 0s;    animation-duration: 15s; }
        .bubbles span:nth-child(2) { left: 24%; width: 10px; height: 10px; animation-delay: 3.5s;  animation-duration: 18s; }
        .bubbles span:nth-child(3) { left: 52%; width: 14px; height: 14px; animation-delay: 7s;    animation-duration: 17s; }
        .bubbles span:nth-child(4) { left: 74%; width: 9px;  height: 9px;  animation-delay: 10s;   animation-duration: 19s; }
        .bubbles span:nth-child(5) { left: 88%; width: 18px; height: 18px; animation-delay: 12.5s; animation-duration: 20s; }

        .dashboard-head {
            position: relative;
            z-index: 1;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }
        .dashboard-head .greeting {
            font-size: 14px;
            font-weight: 600;
            color: var(--aqua-dark);
            background: var(--aqua-soft);
            border: 1px solid #bfeaf3;
            border-radius: 999px;
            padding: 6px 14px;
        }
    </style>
</head>

<body>
<?php include '../includes/header.php'; ?>

<div class="card">
    <div class="bubbles" aria-hidden="true">
        <span></span><span></span><span></span><span></span><span></span>
    </div>

    <div class="dashboard-head">
        <h2><?= uiIcon('dashboard') ?> Admin Dashboard</h2>
        <span class="greeting">FreshFold Laundry · <?= date('l, M d, Y') ?></span>
    </div>

    <!-- KPI GRID -->
    <div class="kpi-grid stagger">
        <div class="kpi-card">
            <div class="kpi-icon"><?= uiIcon('laundry') ?></div>
            <div class="kpi-label">Orders Today</div>
            <div class="kpi-value"><?= (int) $todayOrders ?></div>
            <div class="kpi-change <?= $revenueGrowth >= 0 ? 'positive' : 'negative' ?>">
                <?= $revenueGrowth >= 0 ? '▲' : '▼' ?> <?= number_format(abs($revenueGrowth), 1) ?>% revenue vs last month
            </div>
        </div>

        <div class="kpi-card">
            <div class="kpi-icon"><?= uiIcon('tag') ?></div>
            <div class="kpi-label">Revenue Today</div>
            <div class="kpi-value">₱<?= number_format((float) $todayRevenue, 2) ?></div>
            <div class="kpi-change">Month: ₱<?= number_format((float) $monthRevenue, 2) ?></div>
        </div>

        <div class="kpi-card">
            <div class="kpi-icon"><?= uiIcon('box') ?></div>
            <div class="kpi-label">Active Orders</div>
            <div class="kpi-value"><?= (int) $activeOrders ?></div>
            <div class="kpi-change"><?= (int) $pendingOrders ?> pending · <?= (int) $inProgressOrders ?> in progress</div>
        </div>

        <div class="kpi-card">
            <div class="kpi-icon"><?= uiIcon('check') ?></div>
            <div class="kpi-label">Ready for Pickup</div>
            <div class="kpi-value"><?= (int) $readyOrders ?></div>
            <div class="kpi-change"><?= (int) $completedOrders ?> completed</div>
        </div>

        <div class="kpi-card">
            <div class="kpi-icon"><?= uiIcon('orders') ?></div>
            <div class="kpi-label">Total Revenue</div>
            <div class="kpi-value">₱<?= number_format((float) $totalRevenue, 2) ?></div>
            <div class="kpi-change">Avg order: ₱<?= number_format((float) $avgOrderValue, 2) ?></div>
        </div>

        <div class="kpi-card">
            <div class="kpi-icon"><?= uiIcon('clock') ?></div>
            <div class="kpi-label">Unpaid Balance</div>
            <div class="kpi-value">₱<?= number_format((float) $pendingPayments, 2) ?></div>
            <div class="kpi-change">Collected on pickup</div>
        </div>

        <div class="kpi-card">
            <div class="kpi-icon"><?= uiIcon('users') ?></div>
            <div class="kpi-label">Customers</div>
            <div class="kpi-value"><?= (int) $totalCustomers ?></div>
            <div class="kpi-change positive">+<?= (int) $newCustomersMonth ?> this month</div>
        </div>

        <div class="kpi-card">
            <div class="kpi-icon"><?= uiIcon('chart') ?></div>
            <div class="kpi-label">Orders This Month</div>
            <div class="kpi-value"><?= (int) $monthOrders ?></div>
            <div class="kpi-change"><?= (int) $totalOrders ?> all time</div>
        </div>
    </div>
</div>

<!-- RECENT ORDERS -->
<div class="dashboard-section">
    <div class="section-title">
        <h3 style="margin-top:0"><?= uiIcon('orders') ?> Recent Orders</h3>
        <a class="btn btn-ghost btn-sm" href="manage_orders.php">View all orders <?= uiIcon('arrow-right') ?></a>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">Order</th>
                    <th scope="col">Customer</th>
                    <th scope="col">Total</th>
                    <th scope="col">Status</th>
                    <th scope="col">Payment</th>
                    <th scope="col">Date</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($recentOrders && $recentOrders->num_rows > 0): ?>
                    <?php while ($r = $recentOrders->fetch_assoc()): ?>
                        <tr class="hover-lift">
                            <td>#<?= (int) $r['id'] ?></td>
                            <td><?= esc($r['customer'] ?? 'Walk-in') ?></td>
                            <td>₱<?= number_format((float) $r['total_cost'], 2) ?></td>
                            <td><?= orderStatusBadge($r['status']) ?></td>
                            <td><span class="badge <?= paymentStatusClass($r['payment_status']) ?>"><?= esc($r['payment_status']) ?></span></td>
                            <td class="muted"><?= date('M d, Y', strtotime($r['created_at'])) ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="6">No orders yet.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- QUICK ACTIONS -->
<div class="dashboard-section">
    <h3 style="margin-top:0"><?= uiIcon('plus') ?> Quick Actions</h3>
    <div class="quick-actions">
        <a class="action-btn" href="create_order.php"><?= uiIcon('plus') ?> New Order</a>
        <a class="action-btn" href="manage_orders.php"><?= uiIcon('orders') ?> Manage Orders</a>
        <a class="action-btn" href="reports.php"><?= uiIcon('chart') ?> Reports</a>
        <a class="action-btn" href="price_list.php"><?= uiIcon('tag') ?> Pricing</a>
        <a class="action-btn" href="notifications.php"><?= uiIcon('bell') ?> Notifications</a>
    </div>
</div>

<script>
    setTimeout(() => location.reload(), 300000);
</script>
</body>
</html>
