<?php
require '../db_connect.php';
/** @var mysqli $conn Connection initialized by db_connect.php. */
$conn = $GLOBALS['conn'];
require '../includes/security.php'; // CSRF helpers + session hardening

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
  header('Location: ../index.php');
  exit;
}

if (isset($_GET['mark_read'])) {
  if (validateCsrfToken($_GET['token'] ?? '')) {
    $notif_id = intval($_GET['mark_read']);
    $conn->query("UPDATE notifications SET is_read = 1 WHERE id = $notif_id");
  }
  header('Location: notifications.php');
  exit;
}

if (isset($_GET['mark_all_read'])) {
  if (validateCsrfToken($_GET['token'] ?? '')) {
    $conn->query("UPDATE notifications SET is_read = 1 WHERE user_id = {$_SESSION['user_id']}");
  }
  header('Location: notifications.php');
  exit;
}

if (isset($_GET['delete'])) {
  if (validateCsrfToken($_GET['token'] ?? '')) {
    $notif_id = intval($_GET['delete']);
    $conn->query("DELETE FROM notifications WHERE id = $notif_id");
  }
  header('Location: notifications.php');
  exit;
}

// Create table if not exists
$conn->query("
  CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    type VARCHAR(50) NOT NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    link VARCHAR(255) NULL,
    is_read TINYINT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
  )
");

$notifications = $conn->query("
  SELECT * FROM notifications 
  WHERE user_id = {$_SESSION['user_id']} OR user_id IS NULL
  ORDER BY created_at DESC
");

$unreadCount = $conn->query("
  SELECT COUNT(*) as count FROM notifications 
  WHERE (user_id = {$_SESSION['user_id']} OR user_id IS NULL) AND is_read = 0
")->fetch_assoc()['count'];

function getTimeAgo($timestamp) {
  $time = strtotime($timestamp);
  $diff = time() - $time;
  if ($diff < 60) return "Just now";
  if ($diff < 3600) return floor($diff / 60) . " mins ago";
  if ($diff < 86400) return floor($diff / 3600) . " hours ago";
  if ($diff < 604800) return floor($diff / 86400) . " days ago";
  return date('M d, Y', $time);
}

function getNotifIcon($type) {
  $icons = ['order' => 'box', 'payment' => 'card', 'system' => 'settings', 'alert' => 'info', 'success' => 'check', 'info' => 'info'];
  return uiIcon($icons[$type] ?? 'bell');
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#08243c">
<title>Notifications</title>
<link rel="stylesheet" href="../css/admin-theme.css">
<style>
/* Notification feed (layout only — colours, buttons, badges and the empty
   state all come from the shared design system). */
.notif-list { display: flex; flex-direction: column; gap: var(--sp-3); }
.notif-item {
  display: flex;
  align-items: flex-start;
  gap: 15px;
  background: var(--surface);
  border-left: 4px solid transparent;
  border-radius: var(--radius);
  padding: var(--sp-5);
  box-shadow: var(--shadow-sm);
  transition: box-shadow var(--dur) var(--ease), transform var(--dur) var(--ease);
}
.notif-item:hover { box-shadow: var(--shadow); transform: translateY(-2px); }
.notif-item.unread { background: var(--aqua-soft); border-left-color: var(--aqua); }
.notif-icon { display: flex; align-items: center; justify-content: center; min-width: 40px; color: var(--navy-700); }
.notif-icon .ui-icon { width: 24px; height: 24px; }
.notif-content { flex: 1; min-width: 0; }
.notif-title { font-size: 16px; font-weight: 700; color: var(--navy-900); margin-bottom: 5px; }
.notif-message { font-size: 14px; color: var(--text-muted); line-height: 1.5; }
.notif-time { font-size: 12px; color: var(--text-faint); margin-top: 8px; }
.notif-actions-item { display: flex; flex-direction: column; gap: var(--sp-2); align-items: stretch; }
.notif-badge {
  background: var(--danger-fg);
  color: #fff;
  border-radius: var(--radius-pill);
  padding: 4px 12px;
  font-size: 12px;
  font-weight: 700;
  margin-left: 10px;
}
</style>
</head>
<body>
<?php include '../includes/header.php'; ?>

<div class="card">
  <div class="section-title" style="margin-bottom: var(--sp-5);">
    <div>
      <h2 style="margin: 0;"><?= uiIcon('bell') ?> Notifications
        <?php if ($unreadCount > 0): ?>
          <span class="notif-badge"><?= $unreadCount ?></span>
        <?php endif; ?>
      </h2>
      <p class="muted" style="margin: 5px 0 0 0;">Stay updated with your laundry business</p>
    </div>
    <div>
      <a href="?mark_all_read&token=<?= urlencode(getCsrfToken()) ?>" class="btn btn-success"><?= uiIcon('check') ?> Mark All Read</a>
    </div>
  </div>

  <div class="notif-list">
    <?php if ($notifications->num_rows > 0): ?>
      <?php while ($notif = $notifications->fetch_assoc()): 
        $isUnread = $notif['is_read'] == 0;
        $timeAgo = getTimeAgo($notif['created_at']);
        $icon = getNotifIcon($notif['type']);
      ?>
      <div class="notif-item <?= $isUnread ? 'unread' : '' ?>">
        <div class="notif-icon"><?= $icon ?></div>
        <div class="notif-content">
          <div class="notif-title"><?= htmlspecialchars($notif['title']) ?></div>
          <div class="notif-message"><?= htmlspecialchars($notif['message']) ?></div>
          <div class="notif-time"><?= uiIcon('clock') ?> <?= $timeAgo ?></div>
        </div>
        <div class="notif-actions-item">
          <?php if ($isUnread): ?>
            <a href="?mark_read=<?= $notif['id'] ?>&token=<?= urlencode(getCsrfToken()) ?>" class="btn btn-success btn-sm">Mark Read</a>
          <?php endif; ?>
          <?php if ($notif['link']): ?>
            <a href="<?= htmlspecialchars($notif['link']) ?>" class="btn btn-ghost btn-sm">View</a>
          <?php endif; ?>
          <a href="?delete=<?= $notif['id'] ?>&token=<?= urlencode(getCsrfToken()) ?>" class="btn btn-danger btn-sm" onclick="return confirm('Delete?')">Delete</a>
        </div>
      </div>
      <?php endwhile; ?>
    <?php else: ?>
      <div class="empty-state">
        <span class="empty-icon"><?= uiIcon('mail') ?></span>
        <h3>No Notifications</h3>
        <p>You're all caught up! New notifications will appear here.</p>
      </div>
    <?php endif; ?>
  </div>
</div>

</body>
</html>
