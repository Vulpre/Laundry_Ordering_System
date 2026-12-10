<?php
require '../includes/security.php'; // CSRF helpers + session hardening
require '../db_connect.php';
/** @var mysqli $conn Connection initialized by db_connect.php. */
$conn = $GLOBALS['conn'];

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
  header('Location: ../index.php');
  exit;
}

$err = '';
$success = '';

// ✅ Clear sales report when button is clicked
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['clear_sales'])) {
  verifyCsrfToken();
  $delete = $conn->query("DELETE FROM orders");
  if ($delete) {
    $success = "All sales data has been cleared successfully!";
  } else {
    $err = "Failed to clear sales report: " . $conn->error;
  }
}

$from = $_GET['from'] ?? date('Y-m-d', strtotime('-7 days'));
$to = $_GET['to'] ?? date('Y-m-d');

$stmt = $conn->prepare('
  SELECT DATE(created_at) as d, COUNT(*) as orders, IFNULL(SUM(total_cost),0) as revenue
  FROM orders
  WHERE DATE(created_at) BETWEEN ? AND ?
  GROUP BY DATE(created_at)
  ORDER BY DATE(created_at) ASC
');
$stmt->bind_param('ss', $from, $to);
$stmt->execute();
$res = $stmt->get_result();
$data = $res->fetch_all(MYSQLI_ASSOC);
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#08243c">
<title>Sales Report</title>
<link rel="stylesheet" href="../css/admin-theme.css">
<style>
.card { max-width: 800px; }
</style>
</head>
<body>
<?php include '../includes/header.php'; ?>

<div class="card">
  <h2><?= uiIcon('chart') ?> Sales Report</h2>

  <?php if($err): ?><div class="error"><?=esc($err)?></div><?php endif; ?>
  <?php if($success): ?><div class="success"><?=esc($success)?></div><?php endif; ?>

  <form method="get">
    <div>
      <label for="from">From</label>
      <input type="date" id="from" name="from" value="<?=esc($from)?>" required>
    </div>
    <div>
      <label for="to">To</label>
      <input type="date" id="to" name="to" value="<?=esc($to)?>" required>
    </div>
    <button type="submit" class="btn"><?= uiIcon('search') ?> Filter</button>
  </form>

  <form method="post" onsubmit="return confirm('Are you sure you want to clear all sales data? This action cannot be undone.');">
    <input type="hidden" name="csrf_token" value="<?= esc(getCsrfToken()) ?>">
    <button type="submit" name="clear_sales" class="btn btn-danger" style="margin-top: 15px;"><?= uiIcon('trash') ?> Clear Sales Report</button>
  </form>

  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th scope="col">Date</th>
          <th scope="col">Orders</th>
          <th scope="col">Revenue</th>
        </tr>
      </thead>
      <tbody>
    <?php if (count($data) > 0): ?>
      <?php foreach($data as $r): ?>
        <tr>
          <td><?=esc($r['d'])?></td>
          <td><?=esc($r['orders'])?></td>
          <td>₱<?=number_format($r['revenue'],2)?></td>
        </tr>
      <?php endforeach; ?>
    <?php else: ?>
      <tr><td colspan="3">No sales data for the selected period.</td></tr>
    <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

</body>
</html>
