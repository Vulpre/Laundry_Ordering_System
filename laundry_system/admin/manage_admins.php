<?php
require '../db_connect.php';
/** @var mysqli $conn Connection initialized by db_connect.php. */
$conn = $GLOBALS['conn'];
require '../includes/security.php'; // CSRF helpers + session hardening

// ✅ Only admins can access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../index.php');
    exit;
}

$current_admin = $_SESSION['user_id'];
$err = '';
$success = '';

// ✅ Handle deletion
if (isset($_POST['delete_admin'])) {
    verifyCsrfToken();
    $aid = intval($_POST['admin_id']);
    if ($aid !== $current_admin) { // prevent self-delete
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ? AND role = 'admin'");
        $stmt->bind_param('i', $aid);
        if ($stmt->execute()) $success = "Admin deleted successfully.";
        else $err = "Failed to delete admin.";
    } else {
        $err = "You cannot delete your own account.";
    }
}

// ✅ Handle new admin creation
if (isset($_POST['create_admin'])) {
    verifyCsrfToken();
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $password = trim($_POST['password']);

    if ($name && $email && $password) {
        $hash = hashPassword($password);
        $stmt = $conn->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'admin')");
        $stmt->bind_param('sss', $name, $email, $hash);
        if ($stmt->execute()) $success = "New admin created successfully.";
        else $err = "Failed to create admin (email may already exist).";
    } else {
        $err = "Please fill in all fields.";
    }
}

// ✅ Fetch all admin accounts (excluding current admin)
$admins = $conn->query("
    SELECT id, name, email, created_at 
    FROM users 
    WHERE role = 'admin' AND id != $current_admin 
    ORDER BY created_at DESC
");
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#08243c">
<title>Manage Admins</title>
<link rel="stylesheet" href="../css/admin-theme.css">
<style>
/* Presentation only — buttons, table, alerts and the modal are all provided
   by the shared design system. */
#adminModal { display: none; }
.modal form input { margin-bottom: var(--sp-3); }
</style>
</head>
<body>
<?php include '../includes/header.php'; ?>

<div class="card">
  <h2><?= uiIcon('users') ?> Manage Admin Accounts</h2>

  <?php if($success): ?><div class="success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if($err): ?><div class="error"><?= htmlspecialchars($err) ?></div><?php endif; ?>

  <button class="btn" id="openModal" style="float: right; margin-bottom: var(--sp-4);"><?= uiIcon('plus') ?> Create New Admin</button>

  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th scope="col">ID</th>
          <th scope="col">Name</th>
          <th scope="col">Email</th>
          <th scope="col">Created At</th>
          <th scope="col">Action</th>
        </tr>
      </thead>
      <tbody>
      <?php if ($admins->num_rows > 0): ?>
        <?php while ($a = $admins->fetch_assoc()): ?>
          <tr class="hover-lift">
            <td><?= htmlspecialchars($a['id']) ?></td>
            <td><?= htmlspecialchars($a['name']) ?></td>
            <td><?= htmlspecialchars($a['email']) ?></td>
            <td><?= htmlspecialchars($a['created_at']) ?></td>
            <td>
              <form method="post" class="inline" onsubmit="return confirm('Delete this admin?');">
                <input type="hidden" name="csrf_token" value="<?= esc(getCsrfToken()) ?>">
                <input type="hidden" name="admin_id" value="<?= $a['id'] ?>">
                <button type="submit" name="delete_admin" class="btn btn-danger btn-sm"><?= uiIcon('trash') ?> Delete</button>
              </form>
            </td>
          </tr>
        <?php endwhile; ?>
      <?php else: ?>
        <tr><td colspan="5">No other admin accounts found.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ✅ Modal for creating admin -->
<div class="modal-overlay" id="adminModal">
  <div class="modal">
    <h3><?= uiIcon('plus') ?> Create New Admin</h3>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= esc(getCsrfToken()) ?>">
      <input type="text" name="name" placeholder="Full Name" required>
      <input type="email" name="email" placeholder="Email Address" required>
      <input type="password" name="password" placeholder="Password" required>
      <div class="modal-actions">
        <button type="submit" name="create_admin" class="btn btn-accent btn-block">Create Admin</button>
      </div>
    </form>
  </div>
</div>

<script>
const modal = document.getElementById('adminModal');
document.getElementById('openModal').addEventListener('click', ()=> modal.style.display = 'flex');
modal.addEventListener('click', e => { if(e.target === modal) modal.style.display = 'none'; });
</script>
</body>
</html>
