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

// Create email settings table if not exists
$conn->query("
  CREATE TABLE IF NOT EXISTS email_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) UNIQUE,
    setting_value TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
  )
");

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verifyCsrfToken();

  // Current stored values (so a blank password field keeps the saved one)
  $stored = [];
  $existingResult = $conn->query("SELECT setting_key, setting_value FROM email_settings");
  while ($row = $existingResult->fetch_assoc()) {
    $stored[$row['setting_key']] = $row['setting_value'];
  }

  $newPassword = $_POST['smtp_password'] ?? '';

  $settings = [
    'email_enabled' => $_POST['email_enabled'] ?? 'no',
    'smtp_host' => $_POST['smtp_host'] ?? '',
    'smtp_port' => $_POST['smtp_port'] ?? '',
    'smtp_username' => $_POST['smtp_username'] ?? '',
    'smtp_password' => $newPassword !== '' ? $newPassword : ($stored['smtp_password'] ?? ''),
    'from_email' => $_POST['from_email'] ?? '',
    'from_name' => $_POST['from_name'] ?? '',
    'notify_new_order' => $_POST['notify_new_order'] ?? 'no',
    'notify_status_change' => $_POST['notify_status_change'] ?? 'no',
    'notify_payment' => $_POST['notify_payment'] ?? 'no',
    'daily_summary' => $_POST['daily_summary'] ?? 'no'
  ];

  foreach ($settings as $key => $value) {
    $stmt = $conn->prepare("
      INSERT INTO email_settings (setting_key, setting_value) 
      VALUES (?, ?) 
      ON DUPLICATE KEY UPDATE setting_value = ?
    ");
    $stmt->bind_param('sss', $key, $value, $value);
    $stmt->execute();
  }

  $success = "Email settings saved successfully!";
}

// Fetch current settings
$currentSettings = [];
$result = $conn->query("SELECT setting_key, setting_value FROM email_settings");
while ($row = $result->fetch_assoc()) {
  $currentSettings[$row['setting_key']] = $row['setting_value'];
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#08243c">
<title>Email Settings</title>
<link rel="stylesheet" href="../css/admin-theme.css">
<style>
/* Layout only — panels, inputs, alerts, info boxes and buttons all come from
   the shared design system. */
.settings-container { max-width: 800px; margin: 0 auto; }
.form-group { margin-bottom: var(--sp-4); }
.checkbox-group { display: flex; align-items: center; gap: var(--sp-3); }
.checkbox-group label { margin: 0; font-weight: 500; cursor: pointer; }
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
  <div class="settings-container">
    <h2><?= uiIcon('settings') ?> Email &amp; Notification Settings</h2>
    <p class="muted" style="margin-bottom: var(--sp-5);">Configure email notifications and SMTP settings for automated communications.</p>

    <?php if ($success): ?>
      <div class="success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
      <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= esc(getCsrfToken()) ?>">
      <!-- Email Enable/Disable -->
      <div class="panel">
        <h3><?= uiIcon('mail') ?> Email Notifications</h3>
        <div class="checkbox-group">
          <input type="checkbox" id="email_enabled" name="email_enabled" value="yes" 
            <?= ($currentSettings['email_enabled'] ?? 'no') === 'yes' ? 'checked' : '' ?>>
          <label for="email_enabled">Enable Email Notifications</label>
        </div>
        <div class="info-box">
          <p><?= uiIcon('info') ?> Email notifications require proper SMTP configuration below.</p>
          <p><?= uiIcon('lightbulb') ?> For testing, leave disabled and check error logs.</p>
        </div>
      </div>

      <!-- SMTP Settings -->
      <div class="panel">
        <h3><?= uiIcon('settings') ?> SMTP Configuration</h3>
        
        <div class="form-group">
          <label>SMTP Host</label>
          <input type="text" name="smtp_host" value="<?= htmlspecialchars($currentSettings['smtp_host'] ?? '') ?>" placeholder="smtp.gmail.com">
        </div>

        <div class="form-group">
          <label>SMTP Port</label>
          <input type="number" name="smtp_port" value="<?= htmlspecialchars($currentSettings['smtp_port'] ?? '587') ?>" placeholder="587">
        </div>

        <div class="form-group">
          <label>SMTP Username</label>
          <input type="text" name="smtp_username" value="<?= htmlspecialchars($currentSettings['smtp_username'] ?? '') ?>" placeholder="your-email@gmail.com">
        </div>

        <div class="form-group">
          <label>SMTP Password</label>
          <input type="password" name="smtp_password" value="" placeholder="<?= !empty($currentSettings['smtp_password']) ? '•••••• (saved — leave blank to keep)' : 'Your SMTP password or app password' ?>" autocomplete="new-password">
        </div>

        <div class="form-group">
          <label>From Email Address</label>
          <input type="email" name="from_email" value="<?= htmlspecialchars($currentSettings['from_email'] ?? '') ?>" placeholder="noreply@laundrysystem.com">
        </div>

        <div class="form-group">
          <label>From Name</label>
          <input type="text" name="from_name" value="<?= htmlspecialchars($currentSettings['from_name'] ?? 'Laundry Management System') ?>" placeholder="Laundry Management System">
        </div>

        <button type="button" class="btn btn-warning" onclick="testEmail()"><?= uiIcon('send') ?> Send Test Email</button>
      </div>

      <!-- Notification Preferences -->
      <div class="panel">
        <h3><?= uiIcon('bell') ?> Notification Preferences</h3>
        
        <div class="checkbox-group" style="margin-bottom: 15px;">
          <input type="checkbox" id="notify_new_order" name="notify_new_order" value="yes"
            <?= ($currentSettings['notify_new_order'] ?? 'yes') === 'yes' ? 'checked' : '' ?>>
          <label for="notify_new_order">Notify admins when new orders are created</label>
        </div>

        <div class="checkbox-group" style="margin-bottom: 15px;">
          <input type="checkbox" id="notify_status_change" name="notify_status_change" value="yes"
            <?= ($currentSettings['notify_status_change'] ?? 'yes') === 'yes' ? 'checked' : '' ?>>
          <label for="notify_status_change">Notify customers when order status changes</label>
        </div>

        <div class="checkbox-group" style="margin-bottom: 15px;">
          <input type="checkbox" id="notify_payment" name="notify_payment" value="yes"
            <?= ($currentSettings['notify_payment'] ?? 'yes') === 'yes' ? 'checked' : '' ?>>
          <label for="notify_payment">Notify customers when payment is received</label>
        </div>

        <div class="checkbox-group">
          <input type="checkbox" id="daily_summary" name="daily_summary" value="yes"
            <?= ($currentSettings['daily_summary'] ?? 'no') === 'yes' ? 'checked' : '' ?>>
          <label for="daily_summary">Send daily summary report to admins</label>
        </div>
      </div>

      <button type="submit" class="btn btn-success btn-block"><?= uiIcon('save') ?> Save Settings</button>
    </form>
  </div>
</div>

<script>
function testEmail() {
  if (confirm('Send a test email to your admin email address?')) {
    fetch('test_email.php?token=<?= urlencode(getCsrfToken()) ?>')
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          alert('Test email sent successfully! Check your inbox.');
        } else {
          alert('Failed to send test email: ' + data.message);
        }
      })
      .catch(error => {
        alert('Error: ' + error.message);
      });
  }
}
</script>

</body>
</html>
