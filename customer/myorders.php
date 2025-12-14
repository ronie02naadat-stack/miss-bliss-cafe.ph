<?php
include('../config.php');
require_customer();

$error = '';
$success = '';

// Handle customer cancel request
if (isset($_POST['cancel_order']) && isset($_POST['order_id'])) {
  if (!verify_csrf()) {
    $error = 'Invalid CSRF token.';
  } else {
    $order_id = intval($_POST['order_id']);
    $check = safe_query("SELECT id, status, delivery_status FROM orders WHERE id = " . $order_id . " AND user_id = " . intval($_SESSION['userid']) . " LIMIT 1");
    if ($check && $check->num_rows > 0) {
      $ord = $check->fetch_assoc();
      $status = strtolower($ord['status'] ?? 'pending');
      $delivery_status = strtolower($ord['delivery_status'] ?? 'pending');
      // Allow cancel only if not yet out for delivery or delivered/completed
      if (!in_array($delivery_status, ['out_for_delivery', 'delivered']) && in_array($status, ['pending', 'preparing'])) {
        $stmt = safe_prepare("UPDATE orders SET status = 'cancelled' WHERE id = ?");
        if ($stmt) {
          $stmt->bind_param('i', $order_id);
          if ($stmt->execute()) {
            log_action($_SESSION['userid'], 'CANCEL_ORDER', "Order #$order_id cancelled by customer");
            $success = "Order #$order_id has been cancelled.";
          } else {
            $error = 'Failed to cancel order.';
          }
          $stmt->close();
        }
      } else {
        $error = 'This order cannot be cancelled at this stage.';
      }
    } else {
      $error = 'Order not found.';
    }
  }
}

$orders = safe_query("SELECT * FROM orders WHERE user_id=" . intval($_SESSION['userid']) . " ORDER BY order_time DESC");
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Orders - Mist & Bliss Cafe</title>
  <link rel="stylesheet" href="../assets/style.css">
  <script src="../assets/app.js"></script>
  <style>
    .order-card {
      background: white;
      border-radius: 12px;
      padding: 2rem;
      margin: 1.5rem 0;
      box-shadow: var(--shadow-md);
      border: 1px solid var(--border-light);
      border-left: 5px solid var(--cafe-tan);
      transition: all 0.3s ease;
    }

    .order-card:hover {
      box-shadow: var(--shadow-lg);
      transform: translateX(4px);
    }

    .order-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 2rem;
      margin-bottom: 1.5rem;
      padding-bottom: 1.5rem;
      border-bottom: 2px solid var(--border-light);
    }
    .order-id {
      font-size: 1.3rem;
      font-weight: 700;
      color: var(--cafe-brown);
    }
    .order-header > div:nth-child(2) {
      flex: 1;
      text-align: center;
    }
    .order-header > div:nth-child(3) {
      text-align: right;
      min-width: 150px;
    }
    .status-timeline {
      display: flex;
      gap: 0.5rem;
      margin: 1.5rem 0;
      flex-wrap: wrap;
    }
    .timeline-step {
      flex: 1;
      min-width: 100px;
      text-align: center;
      padding: 0.8rem 0.5rem;
      background: var(--border-light);
      border-radius: 8px;
      font-size: 0.85rem;
      font-weight: 600;
      transition: all 0.3s ease;
      color: var(--text-secondary);
    }
    .timeline-step.active {
      background: linear-gradient(135deg, var(--cafe-tan) 0%, var(--cafe-tan-dark) 100%);
      color: white;
      font-weight: 700;
      box-shadow: 0 4px 12px rgba(212, 165, 116, 0.3);
    }
    .order-items {
      background: linear-gradient(135deg, #FFFCF7 0%, #FBF8F2 100%);
      padding: 1.5rem;
      border-radius: 8px;
      margin: 1.5rem 0;
      border: 1px solid var(--border-light);
    }
    .order-item {
      display: flex;
      justify-content: space-between;
      padding: 0.75rem 0;
      border-bottom: 1px solid rgba(212, 165, 116, 0.2);
      font-size: 0.95rem;
    }
    .order-item-img {
      width: 48px;
      height: 48px;
      border-radius: 8px;
      object-fit: cover;
      margin-right: 0.75rem;
      flex-shrink: 0;
      background: #fff;
      border: 1px solid var(--border-light);
    }
    .order-item:last-child {
      border-bottom: none;
    }
    .order-item-name {
      color: var(--cafe-brown);
      font-weight: 600;
    }
    .order-item-price {
      color: var(--accent-warm);
      font-weight: 700;
    }
    .order-total {
      display: flex;
      justify-content: space-between;
      font-size: 1.2rem;
      font-weight: 700;
      color: white;
      margin-top: 1rem;
      padding: 1rem 1.5rem;
      border-radius: 8px;
      background: linear-gradient(135deg, var(--cafe-brown) 0%, var(--cafe-brown-light) 100%);
    }
    .order-meta {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
      gap: 1rem;
      margin-top: 1.5rem;
      font-size: 0.9rem;
    }
    .meta-item {
      background: linear-gradient(135deg, #FFFCF7 0%, #FBF8F2 100%);
      padding: 1rem;
      border-radius: 8px;
      border: 1px solid var(--border-light);
    }

    .meta-item strong {
      display: block;
      color: var(--cafe-brown);
      margin-bottom: 0.3rem;
      font-size: 0.85rem;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .meta-item span {
      color: var(--text-secondary);
    }

    /* Alerts are centralized in assets/style.css; per-page success-banner removed */

    .no-orders {
      text-align: center;
      padding: 3rem 2rem;
    }

    .no-orders p {
      font-size: 1.1rem;
      color: var(--text-secondary);
      margin-bottom: 1.5rem;
    }

    @media (max-width: 768px) {
      .order-header {
        flex-direction: column;
        align-items: flex-start;
      }
      .status-timeline {
        flex-direction: column;
      }
      .order-meta {
        grid-template-columns: 1fr;
      }
    }
  </style>
</head>
<body>
  <?php include __DIR__ . '/../includes/customer_nav.php'; ?>

  <div class="container">
    <h1>📦 My Orders</h1>

    <?php include __DIR__ . '/../includes/alert.php'; ?>

    <?php if(!$orders || $orders->num_rows === 0): ?>
      <div class="card card-center">
        <h2>No Orders Yet</h2>
        <p>You haven't placed any orders yet. <a href="order.php">Start ordering now! →</a></p>
      </div>
    <?php else: ?>
      <?php while($order = $orders->fetch_assoc()): ?>
      <div class="order-card">
        <div class="order-header">
          <div>
            <span class="order-id">Order #<?= $order['id'] ?></span>
          </div>
          <div class="text-center">
            <?php
              $status_colors = [
                'pending' => '#FFA500',
                'preparing' => '#FF6B6B',
                'ready' => '#4ECDC4',
                'completed' => '#10B981',
                'failed' => '#DC2626',
                'cancelled' => '#999'
              ];
              // Raw status from orders table
              $status = strtolower($order['status'] ?? 'pending');
              // Delivery status may affect what we show to the customer
              $delivery_status_for_badge = strtolower(trim($order['delivery_status'] ?? 'pending'));
              // If delivery is completed, show overall display status as completed
              // If delivery failed, show overall display status as failed
              $display_status = $status;
              if ($delivery_status_for_badge === 'delivered') {
                $display_status = 'completed';
              } elseif ($delivery_status_for_badge === 'failed') {
                $display_status = 'failed';
              }
              // Fallback color: prefer display_status color, else raw status
              $bg_color = $status_colors[$display_status] ?? ($status_colors[$status] ?? '#666');
            ?>
            <span class="badge" style="background: <?= $bg_color ?>;">
              <?php
                $status_icons = [
                  'pending' => '⏳',
                  'preparing' => '👨‍🍳',
                  'ready' => '✓',
                  'completed' => '✓✓',
                  'failed' => '❌',
                  'cancelled' => '✗'
                ];
                echo ($status_icons[$display_status] ?? '•') . ' ' . ucfirst($display_status);
              ?>
            </span>
          </div>
          <div class="text-right">
            <div class="order-total">
              <?= format_price($order['total_amount'] ?? 0) ?>
            </div>
          </div>
        </div>

        <!-- Status Timeline (kitchen status + delivery step) -->
        <div class="status-timeline">
          <?php 
            $status_lower = strtolower(trim($order['status']));
            $delivery_status = strtolower(trim($order['delivery_status'] ?? 'pending'));
          ?>
          <div class="timeline-step <?= in_array($status_lower, ['pending', 'preparing', 'ready', 'completed']) ? 'active' : '' ?>">
            ⏳ Pending
          </div>
          <div class="timeline-step <?= in_array($status_lower, ['preparing', 'ready', 'completed']) ? 'active' : '' ?>">
            👨‍🍳 Preparing
          </div>
          <div class="timeline-step <?= in_array($status_lower, ['ready', 'completed']) || $delivery_status === 'delivered' ? 'active' : '' ?>">
            <?php echo ($delivery_status === 'delivered' || $status_lower === 'completed') ? '✓ Completed' : '✓ Ready'; ?>
          </div>
          <div class="timeline-step <?= in_array($delivery_status, ['out_for_delivery', 'delivered']) ? 'active' : '' ?>">
            🚚 Out for Delivery
          </div>
          <div class="timeline-step <?= $delivery_status === 'failed' ? 'active' : '' ?>">
            ❌ Failed Delivery
          </div>
          <div class="timeline-step <?= $delivery_status === 'delivered' ? 'active' : '' ?>">
            ✅ Delivered
          </div>
        </div>

        <!-- Order Items -->
        <div class="order-items">
          <h4>Items:</h4>
          <?php
          $items = safe_query("SELECT oi.*, m.name, m.image_url, m.image_thumb_url FROM order_items oi JOIN menu_items m ON oi.menu_item_id = m.id WHERE oi.order_id = " . intval($order['id']));
          if ($items) while($item = $items->fetch_assoc()):
            // Use relative path so assets are resolved correctly when the site is hosted in a subdirectory
            $img = !empty($item['image_thumb_url']) ? '../' . ltrim($item['image_thumb_url'], '/') : (!empty($item['image_url']) ? '../' . ltrim($item['image_url'], '/') : '');
          ?>
          <div class="order-item">
            <div style="display:flex; align-items:center; gap:0.5rem;">
              <?php if ($img): ?>
                <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($item['name']) ?>" class="order-item-img">
              <?php endif; ?>
              <span class="order-item-name"><?= htmlspecialchars($item['name']) ?> × <?= (int)$item['quantity'] ?></span>
            </div>
            <span class="order-item-price"><?= format_price($item['subtotal'] ?? 0) ?></span>
          </div>
          <?php endwhile; ?>
        </div>

        <!-- Order Meta -->
        <div class="order-meta">
          <div class="meta-item">
            <strong>Ordered:</strong> <?= date('M d, Y H:i', strtotime($order['order_time'])) ?>
          </div>
          <div class="meta-item">
            <strong>Status:</strong> <?= ucfirst(htmlspecialchars($display_status)) ?>
          </div>
          <div class="meta-item">
            <strong>Delivery:</strong>
            <span>
              <?php
                $delivery_labels = [
                  'pending' => 'Awaiting Pickup',
                  'out_for_delivery' => '🚚 Out for Delivery',
                  'delivered' => '✅ Delivered',
                  'failed' => '❌ Delivery Failed'
                ];
                echo htmlspecialchars($delivery_labels[$delivery_status] ?? ucfirst(str_replace('_', ' ', $delivery_status)));
              ?>
            </span>
          </div>
        </div>

        <?php
          // Show cancel button when eligible
          $can_cancel = in_array($status_lower, ['pending', 'preparing']) && !in_array($delivery_status, ['out_for_delivery', 'delivered']);
        ?>
        <?php if ($can_cancel): ?>
          <form method="post" class="mt-3">
            <?= csrf_input() ?>
            <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
            <button type="submit" name="cancel_order" class="btn-danger btn-small">✖ Cancel Order</button>
          </form>
        <?php endif; ?>
      </div>
      <?php endwhile; ?>
    <?php endif; ?>

    <p class="mt-3"><a href="dashboard2.php">← Back to Dashboard</a></p>
  </div>
</body>
</html>