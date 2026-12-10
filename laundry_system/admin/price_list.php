<?php
require '../db_connect.php';
/** @var mysqli $conn Connection initialized by db_connect.php. */
$conn = $GLOBALS['conn'];
require '../includes/security.php'; // CSRF helpers + session hardening

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
  header('Location: ../index.php');
  exit;
}

$err = '';
$success = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verifyCsrfToken();
  $base_price = floatval($_POST['base_price']);
  $price_per_kg_excess = floatval($_POST['price_per_kg_excess']);
  $price_dry = floatval($_POST['price_dry']);
  $price_iron = floatval($_POST['price_iron']);

  if ($base_price <= 0) {
    $err = "Base price must be greater than 0.";
  } elseif ($price_per_kg_excess < 0) {
    $err = "Excess price per kg cannot be negative.";
  } else {
    $stmt = $conn->prepare("
      INSERT INTO price_list (base_price, price_per_kg_excess, price_dry, price_iron, updated_at)
      VALUES (?, ?, ?, ?, NOW())
    ");
    $stmt->bind_param('dddd', $base_price, $price_per_kg_excess, $price_dry, $price_iron);

    if ($stmt->execute()) {
      $success = "Price list updated successfully!";
    } else {
      $err = "Failed to update price list: " . $stmt->error;
    }
  }
}

// Fetch latest prices
$current = $conn->query("SELECT * FROM price_list ORDER BY id DESC LIMIT 1")->fetch_assoc();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#08243c">
<title>Manage Price List - Admin</title>
<link rel="stylesheet" href="../css/admin-theme.css">
<style>
.card { max-width: 720px; }
.card h2 { justify-content: center; }

.current-prices {
  background: var(--surface-tint);
  border: 1.5px solid var(--line);
  border-radius: var(--radius);
  padding: var(--sp-4);
  margin-top: var(--sp-5);
}
.current-prices h3 { margin-top: 0; color: var(--navy-900); }
.current-prices p { margin: 8px 0; font-weight: 600; color: var(--text); }

.pricing-example {
  background: var(--info-bg);
  border-left: 4px solid var(--aqua-dark);
  border-radius: 0 var(--radius-sm) var(--radius-sm) 0;
  padding: var(--sp-4);
  margin: var(--sp-4) 0;
  font-size: 13px;
}
.pricing-example h4 { margin: 0 0 10px 0; color: var(--navy-800); }

.price-field { margin-top: var(--sp-4); }
.price-field small { display: block; margin-top: 5px; }
</style>
</head>
<body>
<?php include '../includes/header.php'; ?>

<div class="card">
  <h2><?= uiIcon('receipt') ?> Manage Price List</h2>

  <?php if($err): ?><div class="error"><?= htmlspecialchars($err) ?></div><?php endif; ?>
  <?php if($success): ?><div class="success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

  <div class="info-box">
    <strong><?= uiIcon('info') ?> Pricing Model:</strong> Base price covers up to 6kg. Excess weight is charged per kg.
  </div>

  <form method="post">
    <input type="hidden" name="csrf_token" value="<?= esc(getCsrfToken()) ?>">
    <div class="price-field">
      <label for="base_price">Base Price (₱) - Covers up to 6kg</label>
      <input type="number" id="base_price" name="base_price" step="0.01" min="0" value="<?= htmlspecialchars($current['base_price'] ?? 180) ?>" required>
      <small>This is the flat rate for laundry up to 6kg</small>
    </div>

    <div class="price-field">
      <label for="price_per_kg_excess">Excess Price Per Kg (₱) - Over 6kg</label>
      <input type="number" id="price_per_kg_excess" name="price_per_kg_excess" step="0.01" min="0" value="<?= htmlspecialchars($current['price_per_kg_excess'] ?? 30) ?>" required>
      <small>Additional charge for each kg over the 6kg threshold</small>
    </div>

    <div class="price-field">
      <label for="price_dry">Dry Service Price (₱)</label>
      <input type="number" id="price_dry" name="price_dry" step="0.01" min="0" value="<?= htmlspecialchars($current['price_dry'] ?? 50) ?>" required>
      <small>Additional charge for drying service</small>
    </div>

    <div class="price-field">
      <label for="price_iron">Iron Service Price (₱)</label>
      <input type="number" id="price_iron" name="price_iron" step="0.01" min="0" value="<?= htmlspecialchars($current['price_iron'] ?? 30) ?>" required>
      <small>Additional charge for ironing service</small>
    </div>

    <button type="submit" class="btn btn-block"><?= uiIcon('save') ?> Update Prices</button>
  </form>

  <?php if ($current): ?>
  <div class="current-prices">
    <h3><?= uiIcon('chart') ?> Current Prices</h3>
    <p><strong>Base Price (up to 6kg):</strong> ₱<?= number_format($current['base_price'], 2) ?></p>
    <p><strong>Excess (per kg over 6kg):</strong> ₱<?= number_format($current['price_per_kg_excess'] ?? 30, 2) ?>/kg</p>
    <p><strong>Dry Service:</strong> ₱<?= number_format($current['price_dry'], 2) ?></p>
    <p><strong>Iron Service:</strong> ₱<?= number_format($current['price_iron'], 2) ?></p>
    <p><em>Last Updated: <?= htmlspecialchars($current['updated_at']) ?></em></p>
  </div>

  <div class="pricing-example">
    <h4><?= uiIcon('info') ?> Pricing Examples:</h4>
    <?php
    $base = $current['base_price'];
    $excess = $current['price_per_kg_excess'] ?? 30;
    $dry = $current['price_dry'];
    $iron = $current['price_iron'];
    ?>
    <p><strong>5kg (Wash only):</strong> ₱<?= number_format($base, 2) ?></p>
    <p><strong>6kg (Wash only):</strong> ₱<?= number_format($base, 2) ?></p>
    <p><strong>8kg (Wash only):</strong> ₱<?= number_format($base + (2 * $excess), 2) ?> (Base ₱<?= number_format($base, 2) ?> + 2kg excess @ ₱<?= number_format($excess, 2) ?>/kg)</p>
    <p><strong>10kg (Wash only):</strong> ₱<?= number_format($base + (4 * $excess), 2) ?> (Base ₱<?= number_format($base, 2) ?> + 4kg excess @ ₱<?= number_format($excess, 2) ?>/kg)</p>
    <p><strong>8kg (Wash + Dry + Iron):</strong> ₱<?= number_format($base + (2 * $excess) + $dry + $iron, 2) ?></p>
  </div>
  <?php endif; ?>
</div>

</body>
</html>
