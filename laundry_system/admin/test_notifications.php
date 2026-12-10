<?php
require '../db_connect.php';
/** @var mysqli $conn Connection initialized by db_connect.php. */
$conn = $GLOBALS['conn'];
require '../includes/security.php'; // CSRF helpers + session hardening
require '../includes/notification_helper.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
  header('Location: ../index.php');
  exit;
}

$result = '';

if (isset($_POST['test'])) {
  verifyCsrfToken();
  try {
    if (sendNotification($conn, $_SESSION['user_id'], 'info', 'Test Notification', 'This is a test notification. If you see this, notifications are working!', 'notifications.php')) {
      $result = "Test notification sent successfully! Check your notifications page.";
    } else {
      $result = "Failed to send notification. Check error logs.";
    }
  } catch (Exception $e) {
    $result = "Error: " . $e->getMessage();
  }
}

if (isset($_POST['test_order'])) {
  verifyCsrfToken();
  try {
    notifyNewOrder($conn, 9999, "Test Customer", 500);
      $result = "Test order notification sent! Check notifications and email.";
  } catch (Exception $e) {
    $result = "Error: " . $e->getMessage();
  }
}

if (isset($_POST['test_email'])) {
  verifyCsrfToken();
  $test_email = $_POST['email'] ?? '';
  
  $stmt = $conn->prepare("SELECT name FROM users WHERE id = ?");
  $stmt->bind_param('i', $_SESSION['user_id']);
  $stmt->execute();
  $user_name = $stmt->get_result()->fetch_assoc()['name'];
  $stmt->close();
  
  try {
    if (testEmailSending($test_email, $user_name)) {
      $result = "Test email sent to $test_email! Check your inbox.";
    } else {
      $result = "Failed to send email. Check SMTP configuration.";
    }
  } catch (Exception $e) {
    $result = "Email Error: " . $e->getMessage();
  }
}

try {
  $stmt = $conn->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ?");
  $stmt->bind_param('i', $_SESSION['user_id']);
  $stmt->execute();
  $notifCount = $stmt->get_result()->fetch_assoc()['count'];
  $stmt->close();
} catch (Exception $e) {
  $notifCount = 0;
  $result = "Notifications table may not exist. Error: " . $e->getMessage();
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#08243c">
<title>Test Notifications & Email</title>
<link rel="stylesheet" href="../css/admin-theme.css">
<style>
/* Panels, info/warning boxes, alerts and buttons all come from the shared
   design system — only the section heading rule below is page-specific. */
.panel h3 {
  margin-bottom: var(--sp-4);
  padding-bottom: var(--sp-2);
  border-bottom: 1.5px solid var(--line);
}
</style>
</head>
<body>
<?php include '../includes/header.php'; ?>

<div class="card">
  <h2><?= uiIcon('bell') ?> Test Notification &amp; Email System</h2>
  <p style="color: #6b7280; margin-bottom: 20px;">Test your notification and email configuration</p>
  
  <?php if ($result): ?>
    <div class="<?= stripos($result, 'success') !== false ? 'success' : 'error' ?>">
      <?= $result ?>
    </div>
  <?php endif; ?>

  <div class="info-box">
    <p><strong><?= uiIcon('user') ?> Your User ID:</strong> <?= $_SESSION['user_id'] ?></p>
    <p><strong><?= uiIcon('mail') ?> Your Email:</strong> <?php
    $stmt = $conn->prepare("SELECT email FROM users WHERE id = ?");
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $email = $stmt->get_result()->fetch_assoc()['email'];
    $stmt->close();
    echo $email ?? 'Not set';
    ?></p>
    <p><strong><?= uiIcon('bell') ?> Your Notifications:</strong> <?= $notifCount ?> total</p>
  </div>

  <div class="test-section">
    <h3><?= uiIcon('bell') ?> Test System Notifications</h3>
    <p style="color: #6b7280; margin-bottom: 15px;">These notifications appear in the notifications page</p>
    
    <form method="post" style="display: inline-block; margin: 10px;">
      <input type="hidden" name="csrf_token" value="<?= esc(getCsrfToken()) ?>">
      <button type="submit" name="test" style="background: #2563eb; color: white; padding: 15px 30px; border: none; border-radius: 8px; font-weight: 600; cursor: pointer;">
        <?= uiIcon('bell') ?> Send Test Notification
      </button>
    </form>

    <form method="post" style="display: inline-block; margin: 10px;">
      <input type="hidden" name="csrf_token" value="<?= esc(getCsrfToken()) ?>">
      <button type="submit" name="test_order" style="background: #10b981; color: white; padding: 15px 30px; border: none; border-radius: 8px; font-weight: 600; cursor: pointer;">
        <?= uiIcon('box') ?> Test Order Notification
      </button>
    </form>
  </div>

  <div class="test-section">
    <h3><?= uiIcon('mail') ?> Test Email Sending</h3>
    <p style="color: #6b7280; margin-bottom: 15px;">Send a test email to verify SMTP configuration</p>
    
    <form method="post" style="max-width: 500px;">
      <input type="hidden" name="csrf_token" value="<?= esc(getCsrfToken()) ?>">
      <div style="margin-bottom: 15px;">
        <label style="display: block; font-weight: 600; margin-bottom: 8px;">Email Address</label>
        <input type="email" name="email" placeholder="your-email@gmail.com" required
          style="width: 100%; padding: 12px; border: 2px solid #e5e7eb; border-radius: 8px;">
      </div>
      <button type="submit" name="test_email" style="background: #f59e0b; color: white; padding: 15px 30px; border: none; border-radius: 8px; font-weight: 600; cursor: pointer;">
        <?= uiIcon('send') ?> Send Test Email
      </button>
    </form>

    <div class="warning-box">
      <p style="margin: 0;"><strong><?= uiIcon('info') ?> Important:</strong> Configure SMTP on the <a href="email_settings.php">Email Settings</a> page — emails are sent through PHPMailer when SMTP is configured, otherwise through PHP's mail().</p>
      <ul style="margin: 10px 0 0 20px;">
        <li>Update SMTP settings for Gmail</li>
        <li>Or use PHP's built-in mail() function</li>
        <li>Test with a real email address</li>
      </ul>
    </div>
  </div>

  <div style="margin-top: 20px; text-align: center;">
    <a href="notifications.php" style="color: #2563eb; text-decoration: underline; font-weight: 600; font-size: 16px;">
      <?= uiIcon('arrow-right') ?> Go to Notifications Page
    </a>
  </div>

  <hr style="margin: 30px 0;">

  <h3><?= uiIcon('orders') ?> Recent Notifications</h3>
  <?php
  try {
    $stmt = $conn->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $recentNotifs = $stmt->get_result();
    $stmt->close();
    
    if ($recentNotifs && $recentNotifs->num_rows > 0):
    ?>
      <table class="table">
        <tr>
          <th>ID</th>
          <th>Type</th>
          <th>Title</th>
          <th>Message</th>
          <th>Read</th>
          <th>Created</th>
        </tr>
        <?php while ($n = $recentNotifs->fetch_assoc()): ?>
        <tr>
          <td><?= $n['id'] ?></td>
          <td><span style="background: #dbeafe; padding: 4px 8px; border-radius: 4px; font-size: 12px;"><?= htmlspecialchars($n['type']) ?></span></td>
          <td><strong><?= htmlspecialchars($n['title']) ?></strong></td>
          <td><?= htmlspecialchars(substr($n['message'], 0, 50)) ?>...</td>
          <td style="text-align: center;"><?= $n['is_read'] ? uiIcon('check') : uiIcon('info') ?></td>
          <td><?= date('M d, Y h:i A', strtotime($n['created_at'])) ?></td>
        </tr>
        <?php endwhile; ?>
      </table>
    <?php else: ?>
      <p style="text-align: center; padding: 40px; color: #6b7280;">
        <span class="empty-icon" style="display: block; margin-bottom: 10px;"><?= uiIcon('bell') ?></span>
        No notifications yet. Click "Send Test Notification" above to create one.
      </p>
    <?php endif; ?>
  <?php
  } catch (Exception $e) {
    echo "<div class='error'>Database Error: " . htmlspecialchars($e->getMessage()) . "</div>";
  }
  ?>
</div>

</body>
</html>
