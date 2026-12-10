<?php
/**
 * Customer Home - dashboard for logged-in customers.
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

// Handle "mark all read" from the notifications card
if (isset($_GET['mark_all_read'])) {
    if (validateCsrfToken($_GET['token'] ?? '') && tableExists($conn, 'notifications')) {
        $mc = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
        $mc->bind_param('i', $userId);
        $mc->execute();
        $mc->close();
    }
    header('Location: home.php', true, 302);
    exit;
}

// Profile
$profile = ['name' => $_SESSION['name'] ?? 'Customer', 'email' => ''];
$ps = $conn->prepare("SELECT name, email FROM users WHERE id = ?");
$ps->bind_param('i', $userId);
$ps->execute();
$presult = $ps->get_result();
if ($prow = $presult->fetch_assoc()) {
    $profile = $prow;
    $_SESSION['name'] = $prow['name'];
}
$ps->close();

// Counts
$counts = ['active' => 0, 'ready' => 0, 'done' => 0, 'unread' => 0];
$cs = $conn->prepare("
    SELECT
        SUM(CASE WHEN status IN ('Pending','In Progress') THEN 1 ELSE 0 END) AS active,
        SUM(CASE WHEN status = 'Ready' THEN 1 ELSE 0 END) AS ready,
        SUM(CASE WHEN status IN ('Pickup','Archived') THEN 1 ELSE 0 END) AS done
    FROM orders WHERE user_id = ?
");
$cs->bind_param('i', $userId);
$cs->execute();
$crow = $cs->get_result()->fetch_assoc();
$cs->close();
if ($crow) {
    $counts['active'] = (int) $crow['active'];
    $counts['ready']  = (int) $crow['ready'];
    $counts['done']   = (int) $crow['done'];
}

// Unread notification count (the notifications table is created lazily)
$hasNotifications = tableExists($conn, 'notifications');
if ($hasNotifications) {
    $us = $conn->prepare("SELECT COUNT(*) AS c FROM notifications WHERE user_id = ? AND is_read = 0");
    $us->bind_param('i', $userId);
    $us->execute();
    $counts['unread'] = (int) $us->get_result()->fetch_assoc()['c'];
    $us->close();
}

// Recent orders
$recent = [];
$rs = $conn->prepare("SELECT id, options, service_mode, total_cost, status, payment_status, due_date, created_at
                      FROM orders WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
$rs->bind_param('i', $userId);
$rs->execute();
$rres = $rs->get_result();
while ($row = $rres->fetch_assoc()) {
    $recent[] = $row;
}
$rs->close();

// Recent notifications
$notifications = [];
if ($hasNotifications) {
    $ns = $conn->prepare("SELECT id, title, message, link, is_read, created_at
                          FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
    $ns->bind_param('i', $userId);
    $ns->execute();
    $nres = $ns->get_result();
    while ($row = $nres->fetch_assoc()) {
        $notifications[] = $row;
    }
    $ns->close();
}

function statusBadge($status) {
    $anim = '';
    if ($status === 'In Progress') { $anim = 'is-washing'; }
    elseif ($status === 'Ready')   { $anim = 'is-ready'; }
    return orderStatusBadge($status, $anim);
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#08243c">
<title>Home - FreshFold Laundry</title>
<link rel="stylesheet" href="../css/style.css">
</head>
<body>

<?php include '../includes/header.php'; ?>

<div class="container">
  <div class="card">
    <h2>Hello, <?= esc($profile['name']) ?></h2>
    <p class="small">Here is what is happening with your laundry orders.</p>

    <?php if ($success): ?>
      <div class="success"><?= $success ?></div>
    <?php endif; ?>

    <div class="stats-grid stagger">
      <div class="stat"><div class="num"><?= $counts['active'] ?></div><div class="lbl">Orders in progress</div></div>
      <div class="stat"><div class="num"><?= $counts['ready'] ?></div><div class="lbl">Ready for pickup</div></div>
      <div class="stat"><div class="num"><?= $counts['done'] ?></div><div class="lbl">Completed orders</div></div>
      <div class="stat"><div class="num"><?= $counts['unread'] ?></div><div class="lbl">Unread notifications</div></div>
    </div>

    <div class="actions">
      <a class="btn" href="create_order.php"><?= uiIcon('plus') ?> New Order</a>
      <a class="btn btn-ghost" href="order_status.php"><?= uiIcon('pin') ?> Track Orders</a>
      <a class="btn btn-ghost" href="order_history.php"><?= uiIcon('history') ?> Order History</a>
    </div>
  </div>

  <div class="card" style="margin-top:20px">
    <h2>Recent Orders</h2>
    <?php if (empty($recent)): ?>
      <p class="small">No orders yet. <a href="create_order.php">Create your first order</a>.</p>
    <?php else: ?>
      <?php foreach ($recent as $o): ?>
        <div class="order-row">
          <div>
            <strong>Order #<?= (int) $o['id'] ?></strong>
            <div class="muted"><?= esc($o['options']) ?> · <?= esc($o['service_mode']) ?></div>
            <div class="muted">Due: <?= esc($o['due_date']) ? date('M d, Y', strtotime($o['due_date'])) : 'TBD' ?></div>
          </div>
          <div style="text-align:right">
            <div><strong>₱<?= number_format((float) $o['total_cost'], 2) ?></strong></div>
            <div class="muted <?= $o['payment_status'] === 'Paid' ? 'status-paid' : 'status-unpaid' ?>">
              <?= esc($o['payment_status']) ?>
            </div>
          </div>
          <div><?= statusBadge($o['status']) ?></div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <div class="card" style="margin-top:20px">
    <h2 style="justify-content:space-between">
      <span>Notifications</span>
      <?php if ($counts['unread'] > 0): ?>
        <a class="btn btn-ghost" style="font-size:13px"
           href="?mark_all_read&token=<?= urlencode(getCsrfToken()) ?>"><?= uiIcon('check') ?> Mark all read</a>
      <?php endif; ?>
    </h2>
    <?php if (empty($notifications)): ?>
      <p class="small">No notifications yet.</p>
    <?php else: ?>
      <?php foreach ($notifications as $n): ?>
        <div class="notif <?= $n['is_read'] ? '' : 'unread' ?>">
          <strong><?= esc($n['title']) ?></strong>
          <div class="muted"><?= esc($n['message']) ?></div>
          <div class="muted"><?= date('M d, Y h:i A', strtotime($n['created_at'])) ?></div>
          <?php if ($n['link']): ?>
            <a class="muted" href="<?= esc($n['link']) ?>">View <?= uiIcon('arrow-right') ?></a>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

</body>
</html>
