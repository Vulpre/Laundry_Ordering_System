<?php
require '../db_connect.php';
/** @var mysqli $conn Connection initialized by db_connect.php. */
$conn = $GLOBALS['conn'];

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
  echo json_encode(['error' => 'Unauthorized']);
  exit;
}

$search = $_GET['q'] ?? '';

// Prepared statement - no string interpolation, and LIKE wildcards are escaped
$like = '%' . addcslashes($search, '%_\\') . '%';
$stmt = $conn->prepare("
  SELECT id, name, email, created_at,
  (SELECT COUNT(*) FROM orders WHERE user_id = users.id) as order_count
  FROM users 
  WHERE role = 'user' 
  AND (name LIKE ? OR email LIKE ?)
  ORDER BY name ASC
  LIMIT 50
");

if ($stmt) {
    $stmt->bind_param('ss', $like, $like);
    $stmt->execute();
    $customers = $stmt->get_result();
} else {
    echo json_encode(['error' => 'Search unavailable']);
    exit;
}

$results = [];
while ($customer = $customers->fetch_assoc()) {
  $results[] = $customer;
}

echo json_encode($results);
?>