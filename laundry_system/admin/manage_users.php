<?php
require '../db_connect.php';
/** @var mysqli $conn Connection initialized by db_connect.php. */
$conn = $GLOBALS['conn'];
require '../includes/security.php'; // CSRF helpers + session hardening

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../index.php');
    exit;
}

// ✅ Handle user deletion
if (isset($_POST['delete_user'])) {
    verifyCsrfToken();
    $uid = intval($_POST['user_id']);
    $stmt = $conn->prepare("DELETE FROM users WHERE id = ? AND role != 'admin'");
    $stmt->bind_param('i', $uid);
    $stmt->execute();
}

// ✅ Handle new admin creation
$success = '';
$error = '';
if (isset($_POST['create_admin'])) {
    verifyCsrfToken();
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $password = trim($_POST['password']);

    if ($name && $email && $password) {
        $hash = hashPassword($password);
        $stmt = $conn->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'admin')");
        $stmt->bind_param('sss', $name, $email, $hash);
        if ($stmt->execute()) $success = "New admin account created successfully.";
        else $error = "Failed to create admin (email may already exist).";
    } else {
        $error = "Please fill in all fields.";
    }
}

// ✅ Fetch only regular users
$users = $conn->query("
    SELECT id, name, email, role, created_at 
    FROM users 
    WHERE role != 'admin' 
    ORDER BY created_at DESC
");
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#08243c">
<title>Manage Users</title>
<link rel="stylesheet" href="../css/admin-theme.css">
<style>
/* Everything here is presentation only: buttons, table, alerts and the modal
   are all styled by the shared design system. */
#adminModal { display: none; }
.modal form input { margin-bottom: var(--sp-3); }
</style>
</head>
<body>
<?php include '../includes/header.php'; ?>

<div class="card">
  <h2><?= uiIcon('users') ?> Manage Users</h2>
  
  <?php if($success): ?><div class="success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

  <button class="btn" id="openModal" style="float: right; margin-bottom: var(--sp-4);"><?= uiIcon('plus') ?> Create New Admin</button>

  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th scope="col">ID</th>
          <th scope="col">Name</th>
          <th scope="col">Email</th>
          <th scope="col">Role</th>
          <th scope="col">Created At</th>
          <th scope="col">Action</th>
        </tr>
      </thead>
      <tbody>
      <?php if ($users->num_rows > 0): ?>
        <?php while ($u = $users->fetch_assoc()): ?>
          <tr class="hover-lift">
            <td><?= htmlspecialchars($u['id']) ?></td>
            <td><?= htmlspecialchars($u['name']) ?></td>
            <td><?= htmlspecialchars($u['email']) ?></td>
            <td><?= htmlspecialchars($u['role']) ?></td>
            <td><?= htmlspecialchars($u['created_at']) ?></td>
            <td>
              <form method="post" class="inline" onsubmit="return confirm('Delete this user?');">
                <input type="hidden" name="csrf_token" value="<?= esc(getCsrfToken()) ?>">
                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                <button type="submit" class="btn btn-danger btn-sm" name="delete_user"><?= uiIcon('trash') ?> Delete</button>
              </form>
            </td>
          </tr>
        <?php endwhile; ?>
      <?php else: ?>
        <tr><td colspan="6">No users found.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ✅ Modal for new admin creation -->
<div class="modal-overlay" id="adminModal">
  <div class="modal">
    <h3><?= uiIcon('user') ?> Create New Admin</h3>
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
