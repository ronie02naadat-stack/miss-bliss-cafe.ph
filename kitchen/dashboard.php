<?php
require_once '../config.php';

// Check if user is logged in as kitchen staff
if (!isset($_SESSION['userid']) || !isset($_SESSION['is_kitchen']) || !$_SESSION['is_kitchen']) {
  header('Location: login.php');
  exit;
}

$user_id = intval($_SESSION['userid']);
$success = '';
$error = '';

// Handle order status update
if (isset($_POST['update_status']) && isset($_POST['order_id'])) {
  verify_csrf();
  
  $order_id = intval($_POST['order_id']);
  $status = trim($_POST['status'] ?? '');
  $allowed_statuses = ['pending', 'preparing', 'ready', 'out_for_delivery', 'delivered'];
  
  if ($order_id > 0 && in_array($status, $allowed_statuses)) {
    $stmt = safe_prepare("UPDATE orders SET status = ? WHERE id = ?");
    if ($stmt) {
      $stmt->bind_param('si', $status, $order_id);
      if ($stmt->execute()) {
        log_action('update_order_status', "Order #$order_id - Status: $status");
        $success = "Order #$order_id status updated to " . ucfirst(str_replace('_', ' ', $status));
      }
      $stmt->close();
    }
  }
}

// Fetch pending and preparing orders
// Check once whether `notes` column exists, so we can include it in the SELECT
$has_notes = false;
$col_check = safe_query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'notes'");
if ($col_check && $col_check->num_rows > 0) {
  $has_notes = true;
}

$select_notes = $has_notes ? ", o.notes" : "";

$query = "SELECT o.id, o.user_id, u.username, o.status, o.total_amount, o.order_time" . $select_notes . ",
  COUNT(DISTINCT oi.id) as items_count,
  GROUP_CONCAT(CONCAT(oi.quantity, 'x ', m.name) SEPARATOR ', ') as items_list
  FROM orders o
  JOIN users u ON o.user_id = u.id
  LEFT JOIN order_items oi ON o.id = oi.order_id
  LEFT JOIN menu_items m ON oi.menu_item_id = m.id
  WHERE o.status IN ('pending', 'preparing')
  GROUP BY o.id
  ORDER BY o.order_time ASC";

$orders = [];
$res = safe_query($query);
if ($res) {
  while ($row = $res->fetch_assoc()) {
    if ($has_notes) {
      $row['notes'] = $row['notes'] ?? '';
    } else {
      $row['notes'] = '';
    }
    $orders[] = $row;
  }
}

// Get statistics
$stats_query = "SELECT 
  COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
  COUNT(CASE WHEN status = 'preparing' THEN 1 END) as preparing_count,
  COUNT(CASE WHEN status = 'ready' THEN 1 END) as ready_count
  FROM orders
  WHERE DATE(order_time) = CURDATE()";

$stats = ['pending_count' => 0, 'preparing_count' => 0, 'ready_count' => 0];
$stats_res = safe_query($stats_query);
if ($stats_res) {
  $stats = $stats_res->fetch_assoc();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Kitchen Dashboard - Mist & Bliss Cafe</title>
  <link rel="stylesheet" href="../assets/style.css">
  <style>
    body {
      background: #f8f9fa;
    }

    .kitchen-header {
      background: linear-gradient(135deg, #8B6F47 0%, #A0826D 100%);
      color: white;
      padding: 2rem 0;
      box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
      margin-bottom: 2rem;
    }

    .kitchen-header h1 {
      margin: 0;
      font-size: 28px;
      text-align: center;
    }

    .kitchen-header p {
      margin: 0.5rem 0 0 0;
      text-align: center;
      opacity: 0.95;
      font-size: 14px;
    }

    /* Rely on global <nav> styles when page uses sidebar layout.
       Remove page-local .top-nav-kitchen and .container overrides. */

    .stats-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 1.5rem;
      margin-bottom: 2rem;
    }

    .stat-card {
      background: white;
      padding: 1.5rem;
      border-radius: 10px;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
      border-left: 4px solid #8B6F47;
      text-align: center;
    }

    .stat-card h3 {
      margin: 0 0 0.5rem 0;
      font-size: 14px;
      color: #666;
      font-weight: 600;
    }

    .stat-card .number {
      font-size: 32px;
      font-weight: bold;
      color: #8B6F47;
      margin: 0;
    }

    .orders-section h2 {
      color: #333;
      margin-bottom: 1.5rem;
      border-bottom: 2px solid #8B6F47;
      padding-bottom: 0.5rem;
    }

    .order-card {
      background: white;
      border-radius: 10px;
      padding: 1.5rem;
      margin-bottom: 1.5rem;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
      border-left: 4px solid #8B6F47;
      transition: all 0.3s;
    }

    .order-card:hover {
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    }

    .order-card.preparing {
      border-left-color: #8B6F47;
    }

    .order-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 1rem;
      flex-wrap: wrap;
      gap: 1rem;
    }

    .order-id {
      font-size: 18px;
      font-weight: bold;
      color: #333;
    }

    .order-status-badge {
      padding: 0.5rem 1rem;
      border-radius: 20px;
      font-size: 12px;
      font-weight: 600;
      text-transform: uppercase;
    }

    .status-pending {
      background: #FFE5E5;
      color: #C92A2A;
    }

    .status-preparing {
      background: #FFF3CC;
      color: #CC8000;
    }

    .status-ready {
      background: #D4EDDA;
      color: #155724;
    }

    .order-items {
      background: #f8f9fa;
      padding: 1rem;
      border-radius: 6px;
      margin: 1rem 0;
      font-size: 14px;
    }

    .order-items strong {
      display: block;
      margin-bottom: 0.5rem;
      color: #333;
    }

    .order-items p {
      margin: 0.25rem 0;
      color: #666;
      line-height: 1.4;
    }

    .order-notes {
      background: #FFF3CC;
      padding: 0.75rem;
      border-radius: 6px;
      border-left: 3px solid #FFA500;
      margin: 1rem 0;
      font-size: 14px;
    }

    .order-notes strong {
      display: block;
      margin-bottom: 0.25rem;
      color: #CC8000;
    }

    .order-actions {
      display: flex;
      gap: 0.75rem;
      margin-top: 1rem;
      flex-wrap: wrap;
    }

    .btn {
      padding: 0.6rem 1.2rem;
      border: none;
      border-radius: 6px;
      font-size: 14px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.3s;
    }

    .btn-preparing {
      background: #8B6F47;
      color: white;
    }

    .btn-preparing:hover {
      background: #6B5437;
    }

    .btn-ready {
      background: #28a745;
      color: white;
    }

    .btn-ready:hover {
      background: #218838;
    }

    /* Alerts are centralized in assets/style.css; per-page alert styles removed */

    .empty-state {
      text-align: center;
      padding: 3rem 2rem;
      background: white;
      border-radius: 10px;
      color: #999;
    }

    .empty-state h3 {
      margin: 0 0 0.5rem 0;
      color: #666;
    }

    .empty-state p {
      margin: 0;
      font-size: 14px;
    }
  </style>
</head>
<body>
  <div class="kitchen-header">
    <h1>🍳 Kitchen Dashboard</h1>
    <p>Manage incoming orders and prepare items</p>
  </div>

  <nav>
    <a href="dashboard.php">Dashboard</a>
    <a href="../logout.php">Logout</a>
  </nav>

  <div class="container">
    <?php include __DIR__ . '/../includes/alert.php'; ?>

    <div class="stats-grid">
      <div class="stat-card">
        <h3>📋 Pending Orders</h3>
        <p class="number"><?= $stats['pending_count'] ?? 0 ?></p>
      </div>
      <div class="stat-card">
        <h3>👨‍🍳 Preparing</h3>
        <p class="number"><?= $stats['preparing_count'] ?? 0 ?></p>
      </div>
      <div class="stat-card">
        <h3>✅ Ready</h3>
        <p class="number"><?= $stats['ready_count'] ?? 0 ?></p>
      </div>
    </div>

    <div class="orders-section" id="kds-grid">
      <h2>📦 Current Orders</h2>

      <?php if (empty($orders)): ?>
        <div class="empty-state">
          <h3>No orders to prepare</h3>
          <p>All current orders are ready or delivered!</p>
        </div>
      <?php else: ?>
        <?php foreach ($orders as $order): ?>
          <div class="order-card <?= $order['status'] === 'preparing' ? 'preparing' : '' ?>">
            <div class="order-header">
              <div>
                <span class="order-id">Order #<?= $order['id'] ?></span>
              </div>
              <div>
                <span class="order-status-badge status-<?= str_replace('_', '-', $order['status']) ?>">
                  <?= ucfirst(str_replace('_', ' ', $order['status'])) ?>
                </span>
              </div>
            </div>

            <div class="order-items">
              <strong>📋 Items (<?= $order['items_count'] ?>):</strong>
              <p><?= htmlspecialchars($order['items_list'] ?? 'No items') ?></p>
            </div>

            <?php if (!empty($order['notes'])): ?>
              <div class="order-notes">
                <strong>📝 Special Instructions:</strong>
                <?= htmlspecialchars($order['notes']) ?>
              </div>
            <?php endif; ?>

            <div style="font-size: 13px; color: #999;">
              <strong>Customer:</strong> <?= htmlspecialchars($order['username']) ?> | 
              <strong>Time:</strong> <?= date('g:i A', strtotime($order['order_time'])) ?>
            </div>

            <div class="order-actions">
              <?php if ($order['status'] === 'pending'): ?>
                <form method="POST" style="display: inline;">
                  <?= csrf_input() ?>
                  <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                  <input type="hidden" name="status" value="preparing">
                  <button type="submit" name="update_status" class="btn btn-preparing">
                    👨‍🍳 Start Preparing
                  </button>
                </form>
              <?php endif; ?>

              <?php if ($order['status'] === 'pending' || $order['status'] === 'preparing'): ?>
                <form method="POST" style="display: inline;">
                  <?= csrf_input() ?>
                  <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                  <input type="hidden" name="status" value="ready">
                  <button type="submit" name="update_status" class="btn btn-ready">
                    ✅ Mark as Ready
                  </button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

  <script src="../assets/app.js"></script>
  <script>
    // Auto-refresh the KDS orders every 5 seconds via polling
    document.addEventListener('DOMContentLoaded', function() {
      // Start polling for kitchen orders
      startOrderPolling('kitchen', 'kds-grid', 5000);

      // Listen for updates and reload just the orders section
      document.addEventListener('ordersUpdated', function(e) {
        if (e.detail.role === 'kitchen') {
          // Trigger a soft refresh of the orders grid
          // In a full implementation, we'd use fetch to get the HTML and replace it
          // For now, this can be enhanced to update the grid without reloading the page
          console.log('Kitchen orders updated. Count:', e.detail.orders.length);
        }
      });
    });
  </script>
</body>
</html>

