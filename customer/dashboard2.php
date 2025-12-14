<?php
include('../config.php');
require_customer();

// Get customer stats
$uid = intval($_SESSION['userid'] ?? 0);
$pending_res = safe_query("SELECT COUNT(*) as c FROM orders WHERE user_id={$uid} AND status NOT IN ('completed', 'cancelled')");
$pending_orders = $pending_res ? (int)($pending_res->fetch_assoc()['c'] ?? 0) : 0;
$completed_res = safe_query("SELECT COUNT(*) as c FROM orders WHERE user_id={$uid} AND status = 'completed'");
$completed_orders = $completed_res ? (int)($completed_res->fetch_assoc()['c'] ?? 0) : 0;
$total_spent_result = safe_query("SELECT COALESCE(SUM(total_amount), 0) as total FROM orders WHERE user_id={$uid} AND status = 'completed'");
$total_spent = $total_spent_result ? ($total_spent_result->fetch_assoc()['total'] ?? 0) : 0;

// Get active orders (kitchen OR delivery in progress, but not completed/cancelled, and not failed deliveries)
$active_res = safe_query("SELECT * FROM orders WHERE user_id={$uid} AND status IN ('pending', 'preparing', 'ready') AND delivery_status NOT IN ('delivered', 'failed') ORDER BY order_time DESC LIMIT 3");
$active_orders_rows = [];
if ($active_res) { while ($r = $active_res->fetch_assoc()) $active_orders_rows[] = $r; }
// Also fetch failed deliveries to show in active orders
$failed_res = safe_query("SELECT * FROM orders WHERE user_id={$uid} AND delivery_status = 'failed' ORDER BY order_time DESC LIMIT 3");
if ($failed_res) { while ($r = $failed_res->fetch_assoc()) $active_orders_rows[] = $r; }
// Sort all active orders by time
usort($active_orders_rows, function($a, $b) { return strtotime($b['order_time']) - strtotime($a['order_time']); });
$active_orders_rows = array_slice($active_orders_rows, 0, 3);
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Customer Dashboard - Mist & Bliss Cafe</title>
  <link rel="stylesheet" href="../assets/style.css">
  <script src="../assets/app.js"></script>
  <style>
    .stats-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 1.5rem;
      margin: 2.5rem 0;
    }
    .stat-card {
      background: linear-gradient(135deg, var(--cafe-brown) 0%, var(--cafe-brown-light) 100%);
      color: white;
      padding: 2rem 1.5rem;
      border-radius: 12px;
      box-shadow: var(--shadow-md);
      text-align: center;
      border: 1px solid rgba(255,255,255,0.1);
      transition: all 0.3s ease;
      position: relative;
      overflow: hidden;
    }

    .stat-card::before {
      content: '';
      position: absolute;
      top: -50%;
      right: -50%;
      width: 200px;
      height: 200px;
      background: radial-gradient(circle, rgba(255,255,255,0.1), transparent);
      border-radius: 50%;
    }

    .stat-card:hover {
      transform: translateY(-6px);
      box-shadow: var(--shadow-lg);
    }

    .stat-card h3 {
      color: rgba(255,255,255,0.9);
      margin: 0 0 0.75rem 0;
      font-size: 0.85rem;
      text-transform: uppercase;
      letter-spacing: 1px;
      font-weight: 600;
      position: relative;
      z-index: 1;
    }
    .stat-card .value {
      font-size: 2.5rem;
      font-weight: 700;
      position: relative;
      z-index: 1;
    }
    .action-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
      gap: 1.5rem;
      margin: 2.5rem 0;
    }
    .action-card {
      background: white;
      border-radius: 12px;
      padding: 2rem 1.5rem;
      box-shadow: var(--shadow-md);
      border: 1px solid var(--border-light);
      border-top: 5px solid var(--cafe-tan);
      text-align: center;
      transition: all 0.3s ease;
      text-decoration: none;
      color: inherit;
      cursor: pointer;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
    }
    .action-card:hover {
      transform: translateY(-8px);
      box-shadow: var(--shadow-lg);
      border-top-color: var(--accent-warm);
    }
    .action-card .icon {
      font-size: 3.5rem;
      margin-bottom: 1rem;
    }
    .action-card h3 {
      margin: 0.5rem 0;
      color: var(--cafe-brown);
    }
    .action-card p {
      color: var(--text-secondary);
      margin: 0;
      font-size: 0.9rem;
    }
    .active-orders {
      background: white;
      border-radius: 12px;
      padding: 2rem;
      box-shadow: var(--shadow-md);
      border: 1px solid var(--border-light);
      border-top: 5px solid var(--cafe-tan);
    }
    .order-item {
      background: var(--border-light);
      padding: 1rem;
      border-radius: 6px;
      margin: 0.75rem 0;
      display: flex;
      justify-content: space-between;
      align-items: center;
    }
    .order-status {
      display: inline-block;
      padding: 0.3rem 0.8rem;
      border-radius: 20px;
      font-size: 0.85rem;
      font-weight: bold;
    }
  </style>
</head>
<body>
  <?php include __DIR__ . '/../includes/customer_nav.php'; ?>

  <div class="container">
    <h1>☕ Welcome, <?= htmlspecialchars($_SESSION['username'] ?? 'Customer') ?>!</h1>
    <p class="muted lead">Welcome to Mist & Bliss Cafe - Your perfect brew awaits!</p>

    <!-- Stats Cards -->
    <div class="stats-grid">
      <div class="stat-card">
        <h3>Pending Orders</h3>
        <div class="value"><?= $pending_orders ?></div>
      </div>
      <div class="stat-card">
        <h3>Completed Orders</h3>
        <div class="value"><?= $completed_orders ?></div>
      </div>
        <div class="stat-card">
        <h3>Total Spent</h3>
        <div class="value"><?= format_price($total_spent) ?></div>
      </div>
    </div>

    <!-- Action Cards -->
    <h2>Quick Actions</h2>
    <div class="action-grid">
      <a href="order.php" class="action-card">
        <div class="icon">🛒</div>
        <h3>Place Order</h3>
        <p>Browse our menu and place a new order</p>
      </a>
      <a href="myorders.php" class="action-card">
        <div class="icon">📦</div>
        <h3>My Orders</h3>
        <p>Track your order status in real-time</p>
      </a>
    </div>

    <!-- Active Orders -->
    <?php if(count($active_orders_rows) > 0): ?>
    <div class="active-orders">
      <h2>⏳ Your Active Orders</h2>
      <?php foreach($active_orders_rows as $order): ?>
      <div class="order-item">
        <div>
          <strong>Order #<?= $order['id'] ?></strong>
          <br>
          <small class="muted">
            <?= date('M d, H:i', strtotime($order['order_time'])) ?>
          </small>
        </div>
        <div class="text-right">
          <div class="mb-1"><strong><?= format_price($order['total_amount']) ?></strong></div>
          <span class="order-status" style="background: <?php
            $delivery_status = strtolower(trim($order['delivery_status'] ?? ''));
            $kitchen_status = $order['status'] ?? 'pending';
            if ($delivery_status === 'failed') {
              $color = '#DC2626';
              $label = 'Failed Delivery';
            } else {
              $colors = ['pending' => '#FFA500', 'preparing' => '#FF6B6B', 'ready' => '#4ECDC4'];
              $color = $colors[$kitchen_status] ?? '#999';
              $label = ucfirst($kitchen_status);
            }
            echo $color;
          ?>; color: white;">
            <?= $label ?>
          </span>
        </div>
      </div>
      <?php endforeach; ?>
      <p class="text-center mt-3">
        <a href="myorders.php">View all orders →</a>
      </p>
    </div>
    <?php endif; ?>
  </div>
</body>
</html>