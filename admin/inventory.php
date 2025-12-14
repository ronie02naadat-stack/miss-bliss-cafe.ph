<?php
include __DIR__ . '/../config.php';
require_admin();
include __DIR__ . '/../includes/admin_nav.php';

// Handle stock update
if (isset($_POST['update_stock'])) {
  if (!verify_csrf()) { $_SESSION['error'] = 'Invalid CSRF token.'; header('Location: inventory.php'); exit(); }
  $item_id = intval($_POST['item_id'] ?? 0);
  $quantity = intval($_POST['quantity'] ?? 0);
  $alert_level = intval($_POST['alert_level'] ?? 5);

  if ($item_id > 0) {
    $stmt = safe_prepare("UPDATE menu_items SET stock_quantity = ?, low_stock_alert = ? WHERE id = ?");
    if ($stmt) $stmt->bind_param('iii', $quantity, $alert_level, $item_id);

    if ($stmt && $stmt->execute()) {
      // Toggle availability based on quantity
      $avail = $quantity > 0 ? 1 : 0;
      $u = safe_prepare("UPDATE menu_items SET is_available = ? WHERE id = ?");
      if ($u) { $u->bind_param('ii', $avail, $item_id); $u->execute(); $u->close(); }

      log_action($_SESSION['userid'], 'UPDATE_INVENTORY', "Item #$item_id stock updated to $quantity");
      $_SESSION['message'] = "✅ Stock updated successfully!";
    } else {
      $_SESSION['error'] = "Failed to update stock.";
    }
    if ($stmt) $stmt->close();
  } else {
    $_SESSION['error'] = 'Invalid item id.';
  }

  header('Location: inventory.php');
  exit();
}

// Handle adjust quantity
if (isset($_POST['adjust_qty'])) {
  if (!verify_csrf()) { $_SESSION['error'] = 'Invalid CSRF token.'; header('Location: inventory.php'); exit(); }
  $item_id = intval($_POST['item_id'] ?? 0);
  $adjustment = intval($_POST['adjustment'] ?? 0);

  if ($item_id > 0 && $adjustment != 0) {
    safe_query("UPDATE menu_items SET stock_quantity = GREATEST(0, COALESCE(stock_quantity,0) + " . intval($adjustment) . ") WHERE id = " . intval($item_id));
    // Ensure availability flag reflects new stock level
    safe_query("UPDATE menu_items SET is_available = (CASE WHEN COALESCE(stock_quantity,0) > 0 THEN 1 ELSE 0 END) WHERE id = " . intval($item_id));
    log_action($_SESSION['userid'], 'ADJUST_INVENTORY', "Item #$item_id adjusted by $adjustment");
    $_SESSION['message'] = "✅ Inventory adjusted!";
  } else {
    $_SESSION['error'] = 'Invalid adjustment parameters.';
  }

  header('Location: inventory.php');
  exit();
}

// Handle toggle availability
if (isset($_POST['toggle_avail'])) {
  if (!verify_csrf()) { $_SESSION['error'] = 'Invalid CSRF token.'; header('Location: inventory.php'); exit(); }
  $item_id = intval($_POST['item_id'] ?? 0);
  if ($item_id > 0) {
    safe_query("UPDATE menu_items SET is_available = NOT COALESCE(is_available,1) WHERE id = " . intval($item_id));
    log_action($_SESSION['userid'], 'TOGGLE_AVAILABILITY', "Item #$item_id availability toggled");
    $_SESSION['message'] = "✅ Item availability updated.";
  } else {
    $_SESSION['error'] = 'Invalid item id.';
  }

  header('Location: inventory.php');
  exit();
}

// Export low-stock items as CSV
if (isset($_POST['export_low_stock'])) {
  if (!verify_csrf()) { $_SESSION['error'] = 'Invalid CSRF token.'; header('Location: inventory.php'); exit(); }
  else {
    $rows = safe_query("SELECT id, name, COALESCE(stock_quantity,0) as stock_quantity, COALESCE(low_stock_alert,5) as low_stock_alert, is_available FROM menu_items WHERE COALESCE(stock_quantity,0) <= COALESCE(low_stock_alert,5) ORDER BY stock_quantity ASC");
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="low_stock_export.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['id','name','stock_quantity','low_stock_alert','is_available']);
    if ($rows) {
      while ($r = $rows->fetch_assoc()) {
        fputcsv($out, [$r['id'], $r['name'], $r['stock_quantity'], $r['low_stock_alert'], $r['is_available'] ? '1' : '0']);
      }
    }
    fclose($out);
    exit();
  }
}

// Get all items with stock info (use defaults when NULL)
$q = trim($_GET['q'] ?? '');
$show_unavailable = isset($_GET['show_unavailable']) && $_GET['show_unavailable'] == '1';
$where_clauses = [];
if (!$show_unavailable) { $where_clauses[] = "COALESCE(is_available,1) = 1"; }
if ($q !== '') {
  // safe-ish escaping for LIKE (handle null DB connection gracefully)
  if (!empty($q)) {
    if ($conn) {
      $q_esc = $conn->real_escape_string('%' . $q . '%');
    } else {
      $q_esc = addslashes('%' . $q . '%');
    }
    $where_clauses[] = "name LIKE '" . $q_esc . "'";
  }
}
$where = count($where_clauses) ? ('WHERE ' . implode(' AND ', $where_clauses)) : '';
$items = safe_query("SELECT id, name, price, COALESCE(stock_quantity,0) as stock_quantity, COALESCE(low_stock_alert,5) as low_stock_alert, is_available, category FROM menu_items $where ORDER BY category, name");
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Inventory Management - Mist & Bliss Cafe</title>
  <link rel="stylesheet" href="../assets/style.css">
  <script src="../assets/app.js"></script>
  <style>
    .inventory-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 2rem;
      flex-wrap: wrap;
      gap: 1rem;
    }

    .inventory-stats {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 1rem;
      margin-bottom: 2rem;
    }

    .stat-box {
      background: linear-gradient(135deg, #FFFCF7 0%, #FBF8F2 100%);
      padding: 1.5rem;
      border-radius: 12px;
      border: 2px solid var(--border-light);
      text-align: center;
      transition: all 0.3s ease;
    }

    .stat-box:hover {
      box-shadow: var(--shadow-md);
      border-color: var(--cafe-tan);
    }

    .stat-box strong {
      display: block;
      font-size: 1.8rem;
      color: var(--cafe-brown);
      margin-bottom: 0.5rem;
    }

    .stat-box span {
      font-size: 0.9rem;
      color: var(--text-secondary);
    }

    .inventory-table {
      background: white;
      border-radius: 12px;
      overflow: hidden;
      box-shadow: var(--shadow-md);
      border: 1px solid var(--border-light);
    }

    .inventory-table table {
      width: 100%;
      border-collapse: collapse;
    }

    .inventory-table th {
      background: linear-gradient(135deg, var(--cafe-brown) 0%, var(--cafe-brown-light) 100%);
      color: white;
      padding: 1rem;
      text-align: left;
      font-weight: 700;
    }

    .inventory-table td {
      padding: 1rem;
      border-bottom: 1px solid var(--border-light);
    }

    .inventory-table tr:last-child td {
      border-bottom: none;
    }

    .inventory-table tr:hover {
      background: #FFFCF7;
    }

    .item-name {
      font-weight: 600;
      color: var(--cafe-brown);
    }

    .stock-badge {
      display: inline-block;
      padding: 0.4rem 0.8rem;
      border-radius: 20px;
      font-size: 0.85rem;
      font-weight: 600;
    }

    .stock-good {
      background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%);
      color: #065F46;
    }

    .stock-low {
      background: linear-gradient(135deg, #FEF08A 0%, #FDE047 100%);
      color: #854D0E;
    }

    .stock-critical {
      background: linear-gradient(135deg, #FEE2E2 0%, #FECACA 100%);
      color: #991B1B;
    }

    .stock-zero {
      background: linear-gradient(135deg, #E5E7EB 0%, #D1D5DB 100%);
      color: #374151;
    }

    .action-form {
      display: flex;
      gap: 0.5rem;
      align-items: center;
      flex-wrap: wrap;
    }

    .action-form input {
      width: 70px;
      padding: 0.4rem;
      border: 1px solid var(--border-light);
      border-radius: 6px;
      font-size: 0.85rem;
    }

    .action-form button {
      padding: 0.4rem 0.8rem;
      background: linear-gradient(135deg, var(--cafe-brown) 0%, var(--cafe-brown-light) 100%);
      color: white;
      border: none;
      border-radius: 6px;
      cursor: pointer;
      font-size: 0.8rem;
      font-weight: 600;
      transition: all 0.3s ease;
    }

    .action-form button:hover {
      transform: translateY(-2px);
      box-shadow: 0 4px 8px rgba(93, 62, 31, 0.15);
    }

    .message {
      background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%);
      color: #065F46;
      padding: 1rem;
      border-radius: 8px;
      margin-bottom: 1.5rem;
      border-left: 4px solid #10B981;
    }

    .error {
      background: linear-gradient(135deg, #FEE2E2 0%, #FECACA 100%);
      color: #991B1B;
      padding: 1rem;
      border-radius: 8px;
      margin-bottom: 1.5rem;
      border-left: 4px solid #EF4444;
    }

    @media (max-width: 768px) {
      .inventory-stats {
        grid-template-columns: 1fr;
      }
      .action-form {
        flex-direction: column;
      }
      .action-form input {
        width: 100%;
      }
      .action-form button {
        width: 100%;
      }
    }
  </style>
</head>
<body class="has-sidebar">
  <?php include __DIR__ . '/../includes/admin_nav.php'; ?>

  <div class="container">
    <h1>📦 Inventory Management</h1>

    <?php include __DIR__ . '/../includes/alert.php'; ?>

      <?php if (!empty($_SESSION['message'])): $message = $_SESSION['message']; unset($_SESSION['message']); endif; ?>
      <?php if (!empty($_SESSION['error'])): $error = $_SESSION['error']; unset($_SESSION['error']); endif; ?>

      <?php if (!empty($error)): ?>
        <div class="error"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

    <!-- Statistics -->
    <div class="inventory-stats">
      <?php
      $stats = safe_query("SELECT COUNT(*) as total_items, SUM(stock_quantity) as total_stock, COUNT(CASE WHEN stock_quantity <= low_stock_alert AND stock_quantity > 0 THEN 1 END) as low_items, COUNT(CASE WHEN stock_quantity = 0 THEN 1 END) as out_of_stock FROM menu_items");
      $stat_data = $stats ? $stats->fetch_assoc() : [];
      ?>
      <div class="stat-box">
        <strong><?= $stat_data['total_items'] ?? 0 ?></strong>
        <span>Total Items</span>
      </div>
      <div class="stat-box">
        <strong><?= $stat_data['total_stock'] ?? 0 ?></strong>
        <span>Total Units</span>
      </div>
      <div class="stat-box">
        <strong><?= $stat_data['low_items'] ?? 0 ?></strong>
        <span>Low Stock</span>
      </div>
      <div class="stat-box">
        <strong style="color: #EF4444;"><?= $stat_data['out_of_stock'] ?? 0 ?></strong>
        <span>Out of Stock</span>
      </div>
    </div>

    <!-- Inventory Table -->
    <div class="inventory-table">
      <div style="padding:1rem; display:flex; justify-content:space-between; align-items:center; gap:0.5rem; flex-wrap:wrap;">
        <div style="display:flex; gap:0.5rem; align-items:center;">
          <form method="GET" style="margin:0; display:flex; gap:0.5rem; align-items:center;">
            <input type="text" name="q" placeholder="Search items..." value="<?= htmlspecialchars($q ?? '') ?>" style="padding:0.4rem; border:1px solid var(--border-light); border-radius:6px;">
            <label style="display:flex; align-items:center; gap:0.3rem; font-size:0.9rem;"><input type="checkbox" name="show_unavailable" value="1" <?= ($show_unavailable ? 'checked' : '') ?>> Show unavailable</label>
            <button type="submit" class="btn" style="background:#6B4423; color:white;">🔎 Filter</button>
          </form>
        </div>

        <div style="display:flex; gap:0.5rem; align-items:center;">
          <form method="POST" style="margin:0;">
            <?= csrf_input() ?>
            <button type="submit" name="export_low_stock" class="btn" style="background:#6B4423; color:white;">⬇️ Export Low-Stock CSV</button>
          </form>
          <div style="font-size:0.9rem; color:var(--text-secondary);">Tip: Use the +5 button for quick restocks.</div>
        </div>
      </div>
      <table>
        <tr>
          <th>Item Name</th>
          <th>Category</th>
          <th>Price</th>
          <th>Stock</th>
          <th>Alert Level</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
        <?php
        $rows = [];
        if (is_array($items)) {
          $rows = $items;
        } elseif ($items && method_exists($items, 'fetch_assoc')) {
          while ($r = $items->fetch_assoc()) { $rows[] = $r; }
        }
        if (count($rows) === 0) {
          echo '<tr><td colspan="7" class="text-center">No items found.</td></tr>';
        } else {
          foreach ($rows as $item):
        ?>
        <tr>
          <?php if (!is_array($item)) { continue; } ?>
          <td class="item-name"><?= htmlspecialchars($item['name'] ?? '') ?></td>
          <td><?= htmlspecialchars($item['category'] ?? 'General') ?></td>
          <td><?= format_price($item['price'] ?? 0) ?></td>
          <td>
            <strong style="color: var(--cafe-brown); font-size: 1.1rem;">
              <?= $item['stock_quantity'] ?? 0 ?>
            </strong>
          </td>
          <td><?= ($item['low_stock_alert'] ?? 5) ?> units</td>
          <td>
            <?php
              $stock = $item['stock_quantity'];
              $alert = $item['low_stock_alert'];
              
              if ($stock == 0) {
                echo '<span class="stock-badge stock-zero">🚫 Out of Stock</span>';
              } elseif ($stock <= $alert) {
                echo '<span class="stock-badge stock-critical">⚠️ Critical</span>';
              } elseif ($stock <= $alert * 2) {
                echo '<span class="stock-badge stock-low">⚡ Low</span>';
              } else {
                echo '<span class="stock-badge stock-good">✅ Good</span>';
              }
              
              if (!$item['is_available']) {
                echo ' <span class="stock-badge" style="background: #E5E7EB; color: #374151;">◯ Unavailable</span>';
              }
            ?>
          </td>
          <td>
            <div style="display:flex; gap:0.5rem; align-items:center;">
              <form method="POST" class="action-form" style="margin:0;">
                <?= csrf_input() ?>
                <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                <input type="number" name="adjustment" placeholder="Add/Remove" value="">
                <button type="submit" name="adjust_qty">⬆️ Adjust</button>
              </form>

              <form method="POST" style="margin:0;">
                <?= csrf_input() ?>
                <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                <input type="hidden" name="adjustment" value="5">
                <button type="submit" name="adjust_qty" title="Quick restock +5" style="background:#0EA5A4; color:white; border:none; padding:0.4rem 0.6rem; border-radius:6px;">➕ +5</button>
              </form>

              <form method="POST" style="margin:0;">
                <?= csrf_input() ?>
                <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                <button type="submit" name="toggle_avail" title="Toggle availability" style="background:#F59E0B; color:white; border:none; padding:0.4rem 0.6rem; border-radius:6px;">🔁 Toggle</button>
              </form>
            </div>
          </td>
        </tr>
        <?php
          endforeach;
        }
        ?>
      </table>
    </div>

    <div style="margin-top: 2rem; padding: 1.5rem; background: linear-gradient(135deg, #FFFCF7 0%, #FBF8F2 100%); border-radius: 8px; border-left: 4px solid var(--cafe-tan);">
      <strong style="color: var(--cafe-brown);">📋 Inventory Tips:</strong>
      <ul style="margin: 1rem 0 0 0; padding-left: 1.5rem; color: var(--text-secondary); font-size: 0.9rem;">
        <li>Set appropriate alert levels to avoid stockouts</li>
        <li>Use the Adjust feature to quickly update stock</li>
        <li>Items with 0 stock will be unavailable to customers</li>
        <li>Check low stock items regularly for reordering</li>
      </ul>
    </div>

    <p style="margin-top: 2rem;"><a href="dashboard.php">← Back to Dashboard</a></p>
  </div>
</body>
</html>
