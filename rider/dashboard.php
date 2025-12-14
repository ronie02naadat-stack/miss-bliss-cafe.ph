<?php
include('../config.php');

// Check if user is logged in as rider
if (!isset($_SESSION['userid']) || !isset($_SESSION['is_rider']) || !$_SESSION['is_rider']) {
  header('Location: login.php');
  exit;
}

$user_id = intval($_SESSION['userid']);
$success = '';
$error = '';

// Handle delivery status update
if (isset($_POST['update_delivery_status']) && isset($_POST['order_id'])) {
  if (!verify_csrf()) { $error = 'Invalid CSRF token.'; }
  else {
    $order_id = intval($_POST['order_id']);
    $delivery_status = trim($_POST['delivery_status'] ?? '');
    $allowed_statuses = ['pending', 'out_for_delivery', 'delivered', 'failed'];

    if ($order_id > 0 && in_array($delivery_status, $allowed_statuses)) {
      $stmt = safe_prepare("UPDATE orders SET delivery_status = ? WHERE id = ?");
      if ($stmt) {
        $stmt->bind_param('si', $delivery_status, $order_id);
        if ($stmt->execute()) {
          log_action($user_id, 'UPDATE_DELIVERY_STATUS', "Order #$order_id - Delivery: $delivery_status");
          $success = "Order #$order_id status updated.";
          
            // If delivery completed, also mark order status as completed for consistency
            if ($delivery_status === 'delivered') {
              $stmt2 = safe_prepare("UPDATE orders SET status = 'completed' WHERE id = ?");
              if ($stmt2) {
                $stmt2->bind_param('i', $order_id);
                if ($stmt2->execute()) {
                  log_action($user_id, 'MARK_ORDER_COMPLETED', "Order #$order_id marked completed after delivery");
                }
                $stmt2->close();
              }
            }
        }
        $stmt->close();
      }
    }
  }
}

// Fetch orders for delivery
$query = "SELECT o.id, o.user_id, u.username, u.address, o.status, o.total_amount, o.order_time, COALESCE(COUNT(oi.id),0) as items_count, COALESCE(o.delivery_status,'pending') as delivery_status
  FROM orders o
  JOIN users u ON o.user_id = u.id
  LEFT JOIN order_items oi ON o.id = oi.order_id
  WHERE (
    -- Ready orders that still need pickup (delivery not started or pending)
    (o.status = 'ready' AND (o.delivery_status IS NULL OR o.delivery_status = 'pending'))
    OR
    -- Orders that are already out for delivery
    o.delivery_status = 'out_for_delivery'
  )
  GROUP BY o.id
  ORDER BY o.order_time DESC";

$orders = [];
$res = safe_query($query);
if ($res) {
  while ($r = $res->fetch_assoc()) {
    $orders[] = $r;
  }
}

// Get delivery statistics
$stats_query = "SELECT 
  -- Pending pickups: kitchen marked ready but delivery not yet started/failed
  COUNT(CASE WHEN status = 'ready' AND (delivery_status IS NULL OR delivery_status = 'pending') THEN 1 END) as pending_count,
  COUNT(CASE WHEN delivery_status = 'out_for_delivery' THEN 1 END) as in_transit_count,
  COUNT(CASE WHEN delivery_status = 'delivered' THEN 1 END) as delivered_count
  FROM orders
  WHERE DATE(order_time) = CURDATE()";

$stats = ['pending_count' => 0, 'in_transit_count' => 0, 'delivered_count' => 0];
$stats_res = safe_query($stats_query);
if ($stats_res) {
  $stats = $stats_res->fetch_assoc();
}

// Helper function
function get_delivery_status($order_id) {
  $col_check = safe_query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'delivery_status'");
  if ($col_check && $col_check->num_rows > 0) {
    $res = safe_query("SELECT delivery_status FROM orders WHERE id = " . intval($order_id) . " LIMIT 1");
    if ($res && $res->num_rows > 0) {
      $row = $res->fetch_assoc();
      return $row['delivery_status'] ?? 'pending';
    }
  }
  return 'pending';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Rider Dashboard - Mist & Bliss Cafe</title>
  <link rel="stylesheet" href="../assets/style.css">
  <style>
    body { background: #f8f9fa; }

    .rider-header {
      background: linear-gradient(135deg, #8B6F47 0%, #A0826D 100%);
      color: white;
      padding: 2rem 0;
      box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
      margin-bottom: 2rem;
    }

    .rider-header h1 { margin: 0; font-size: 28px; text-align: center; }
    .rider-header p { margin: 0.5rem 0 0 0; text-align: center; opacity: 0.95; font-size: 14px; }

    /* page-specific navigation is replaced by the global <nav> rules
       so we don't duplicate top navigation styles here. Keep page
       header and content styles only. */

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

    .stat-card h3 { margin: 0 0 0.5rem 0; font-size: 14px; color: #666; font-weight: 600; }
    .stat-card .number { font-size: 32px; font-weight: bold; color: #8B6F47; margin: 0; }

    .orders-section h2 { color: #333; margin-bottom: 1.5rem; border-bottom: 2px solid #8B6F47; padding-bottom: 0.5rem; }

    .order-card {
      background: white;
      border-radius: 10px;
      padding: 1.5rem;
      margin-bottom: 1.5rem;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
      border-left: 4px solid #8B6F47;
      transition: all 0.3s;
    }

    .order-card:hover { box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15); }

    .order-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 1rem;
      flex-wrap: wrap;
      gap: 1rem;
    }

    .order-id { font-size: 18px; font-weight: bold; color: #333; }

    .order-status-badge {
      padding: 0.5rem 1rem;
      border-radius: 20px;
      font-size: 12px;
      font-weight: 600;
      text-transform: uppercase;
    }

    .status-pending { background: #FFE5CC; color: #C67C4E; }
    .status-out_for_delivery { background: #CCE5FF; color: #4B6BA8; }
    .status-delivered { background: #D4EDDA; color: #155724; }
    .status-failed { background: #F8D7DA; color: #721C24; }

    .order-details {
      background: #f9f9f9;
      padding: 1rem;
      border-radius: 6px;
      margin: 1rem 0;
      font-size: 14px;
    }

    .order-thumbs {
      display:flex;
      gap:0.5rem;
      margin-top:0.5rem;
      align-items:center;
      flex-wrap:wrap;
    }
    .order-thumb {
      width:48px;
      height:48px;
      border-radius:6px;
      object-fit:cover;
      border: 1px solid #eee;
      background:#fff;
    }

    .order-details strong { display: block; margin-bottom: 0.25rem; color: #333; }
    .order-details p { margin: 0.25rem 0; color: #666; line-height: 1.4; }

    .customer-info {
      background: #f0f0f0;
      padding: 1rem;
      border-radius: 6px;
      margin: 1rem 0;
      border-left: 3px solid #8B6F47;
      font-size: 14px;
    }

    .customer-info strong { display: block; margin-bottom: 0.25rem; color: #333; }
    .customer-info p { margin: 0.25rem 0; color: #666; }

    .delivery-form {
      margin-top: 1rem;
      display: flex;
      gap: 0.75rem;
      align-items: center;
      flex-wrap: wrap;
    }

    .delivery-form select { padding: 0.6rem; border: 1px solid #ddd; border-radius: 6px; font-size: 14px; }
    .delivery-form button { padding: 0.6rem 1.2rem; background: #8B6F47; color: white; border: none; border-radius: 6px; cursor: pointer; font-weight: 600; transition: all 0.3s; }
    .delivery-form button:hover { background: #6B5437; transform: translateY(-2px); }

    .empty-state { text-align: center; padding: 3rem 2rem; background: white; border-radius: 10px; color: #999; }
    .empty-state h3 { margin: 0 0 0.5rem 0; color: #666; }
    .empty-state p { margin: 0; font-size: 14px; }

    /* Alerts are centralized in assets/style.css; per-page alert styles removed */
  </style>
</head>
<body>
  <div class="rider-header">
    <h1>🚴 Rider Dashboard</h1>
    <p>Manage deliveries and track orders</p>
  </div>

  <nav>
    <a href="dashboard.php">Dashboard</a>
    <a href="../logout.php">Logout</a>
  </nav>

  <div class="container">
    <?php include __DIR__ . '/../includes/alert.php'; ?>

    <div class="stats-grid">
      <div class="stat-card">
        <h3>📋 Pending Pickups</h3>
        <p class="number"><?= $stats['pending_count'] ?? 0 ?></p>
      </div>
      <div class="stat-card">
        <h3>🚗 In Transit</h3>
        <p class="number"><?= $stats['in_transit_count'] ?? 0 ?></p>
      </div>
      <div class="stat-card">
        <h3>✅ Delivered Today</h3>
        <p class="number"><?= $stats['delivered_count'] ?? 0 ?></p>
      </div>
    </div>

    <div class="orders-section">
      <h2>📦 Current Deliveries</h2>

      <?php if(!empty($_GET['debug_orders']) && $_GET['debug_orders'] == '1'): ?>
      <div style="background:#fff;border:1px solid #eee;padding:1rem;margin-bottom:1rem;border-radius:6px;">
        <strong>Debug: Orders contributing to pending pickups</strong>
        <?php
          $dbg = safe_query("SELECT id, status, COALESCE(delivery_status,'pending') as delivery_status, total_amount, order_time FROM orders WHERE DATE(order_time)=CURDATE() AND ((status='ready' AND (delivery_status IS NULL OR delivery_status='pending')) OR delivery_status='out_for_delivery') ORDER BY order_time DESC");
          if ($dbg && $dbg->num_rows > 0) {
            echo '<ul style="margin:0.5rem 0;padding-left:1.25rem;">';
            while($d = $dbg->fetch_assoc()) {
              echo '<li>Order #' . (int)$d['id'] . ' — status=' . htmlspecialchars($d['status']) . ' delivery=' . htmlspecialchars($d['delivery_status']) . ' — ' . format_price($d['total_amount']) . ' (' . date('H:i', strtotime($d['order_time'])) . ')</li>';
            }
            echo '</ul>';
          } else {
            echo '<div style="color:#666;margin-top:0.5rem;">No debug orders found.</div>';
          }
        ?>
      </div>
      <?php endif; ?>

      <?php if (empty($orders)): ?>
        <div class="empty-state">
          <h3>No pending deliveries</h3>
          <p>All orders completed! Great work! 🎉</p>
        </div>
      <?php else: ?>
        <?php foreach ($orders as $order):
          $delivery_status = get_delivery_status($order['id']);
        ?>
        <div class="order-card">
          <div class="order-header">
            <div>
              <span class="order-id">Order #<?= (int)$order['id'] ?></span>
            </div>
            <div>
              <span class="order-status-badge status-<?= str_replace('_', '', $delivery_status) ?>">
                <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $delivery_status))) ?>
              </span>
            </div>
          </div>

          <div class="order-details">
            <strong>💰 Total Amount:</strong>
            <p><?= format_price($order['total_amount'] ?? 0) ?></p>
            <strong>📦 Items:</strong>
            <p><?= (int)$order['items_count'] ?> item(s)</p>
            <?php
              // fetch a few item thumbnails for quick glance (prefer thumb)
              $thumbs_res = safe_query("SELECT COALESCE(m.image_thumb_url, m.image_url) as image_src, m.name FROM order_items oi JOIN menu_items m ON oi.menu_item_id = m.id WHERE oi.order_id = " . intval($order['id']) . " LIMIT 6");
              if ($thumbs_res && $thumbs_res->num_rows > 0):
            ?>
            <div class="order-thumbs">
              <?php while($t = $thumbs_res->fetch_assoc()):
                $timg = !empty($t['image_src']) ? '../' . ltrim($t['image_src'], '/') : '';
                if (!$timg) continue;
              ?>
                <img src="<?= htmlspecialchars($timg) ?>" alt="<?= htmlspecialchars($t['name']) ?>" class="order-thumb">
              <?php endwhile; ?>
            </div>
            <?php endif; ?>
            <strong>🕐 Order Time:</strong>
            <p><?= date('M d, g:i A', strtotime($order['order_time'])) ?></p>
          </div>

          <div class="customer-info">
            <strong>👤 Customer:</strong>
            <p><?= htmlspecialchars($order['username']) ?></p>
            <strong>📍 Delivery Address:</strong>
            <p><?= nl2br(htmlspecialchars($order['address'] ?? 'No address provided')) ?></p>
          </div>

          <form method="post" class="delivery-form">
            <?= csrf_input() ?>
            <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
            <select name="delivery_status" required>
              <option value="pending" <?= $delivery_status === 'pending' ? 'selected' : '' ?>>⏳ Pending Pickup</option>
              <option value="out_for_delivery" <?= $delivery_status === 'out_for_delivery' ? 'selected' : '' ?>>🚗 Out for Delivery</option>
              <option value="delivered" <?= $delivery_status === 'delivered' ? 'selected' : '' ?>>✅ Delivered</option>
              <option value="failed" <?= $delivery_status === 'failed' ? 'selected' : '' ?>>❌ Failed Delivery</option>
            </select>
            <button type="submit" name="update_delivery_status">Update Status</button>
          </form>
        </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

  <script src="../assets/app.js"></script>
  <script>
    // Auto-refresh the rider orders every 5 seconds via polling
    document.addEventListener('DOMContentLoaded', function() {
      // Start polling for rider orders
      startOrderPolling('rider', 'rider-orders-list', 5000);

      // Listen for updates
      document.addEventListener('ordersUpdated', function(e) {
        if (e.detail.role === 'rider') {
          console.log('Rider orders updated. Count:', e.detail.orders.length);
        }
      });
    });
  </script>
</body>
</html>

