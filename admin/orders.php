<?php
include('../config.php');
require_admin();

function safe_escape_raw($v) {
  $c = db();
  if ($c) return $c->real_escape_string($v);
  return addslashes($v);
}

// Handle delete item from order
if (isset($_POST['delete_item']) && isset($_POST['item_id'])) {
  if (!verify_csrf()) { $error = 'Invalid CSRF token.'; }
  else {
    $item_id = intval($_POST['item_id']);
    $order_id = intval($_POST['order_id'] ?? 0);
    // Get item details before deletion
    $item_res = safe_query("SELECT subtotal, menu_item_id FROM order_items WHERE id = $item_id AND order_id = $order_id");
    if ($item_res && $item_res->num_rows > 0) {
      $item_data = $item_res->fetch_assoc();
      $subtotal = (float)$item_data['subtotal'];
      // Delete the item
      safe_query("DELETE FROM order_items WHERE id = $item_id");
      // Reduce order total
      safe_query("UPDATE orders SET total_amount = COALESCE(total_amount, 0) - $subtotal WHERE id = $order_id");
      log_action($_SESSION['userid'] ?? 0, 'DELETE_ORDER_ITEM', "Order #$order_id - Removed item");
      $success = "Item removed from order.";
    } else {
      $error = "Item not found.";
    }
  }
}

// Handle status update
if (isset($_POST['update_status']) && isset($_POST['status'])) {
  if (!verify_csrf()) { $error = 'Invalid CSRF token.'; }
  else {
    $order_id = intval($_POST['order_id'] ?? 0);
    $new_status = trim($_POST['status']);
    $allowed_statuses = ['pending', 'preparing', 'ready', 'completed', 'cancelled'];

    if ($order_id > 0 && in_array($new_status, $allowed_statuses)) {
      // Restrict certain status changes to kitchen staff only
      if (in_array($new_status, ['preparing', 'ready'])) {
        $is_kitchen = (isset($_SESSION['is_kitchen']) && $_SESSION['is_kitchen']) || (($_SESSION['role'] ?? '') === 'kitchen');
        if (!$is_kitchen) {
          $error = 'Only kitchen staff can set the order to preparing/ready.';
        }
      }

      if (empty($error)) {
        $c = db();
        if (!$c) { $error = 'Database unavailable.'; }
        else {
          // Fetch current status to avoid double-decrementing stock
          $cur_res = safe_query("SELECT status FROM orders WHERE id = " . intval($order_id) . " LIMIT 1");
          $current_status = $cur_res && $cur_res->num_rows ? $cur_res->fetch_assoc()['status'] : '';
          $should_decrement = ($current_status !== 'completed' && $new_status === 'completed');

          $c->begin_transaction();
          try {
            $completed_time = ($new_status === 'completed') ? date('Y-m-d H:i:s') : NULL;
            $stmt = safe_prepare("UPDATE orders SET status = ?, completed_time = ? WHERE id = ?");
            if (!$stmt) throw new Exception('Prepare failed');
            $stmt->bind_param('ssi', $new_status, $completed_time, $order_id);
            if (!$stmt->execute()) throw new Exception('Execute failed: ' . $stmt->error);
            $stmt->close();

            if ($should_decrement) {
              // Ensure stock column exists
              ensure_column('menu_items', 'stock_quantity', 'stock_quantity INT DEFAULT 0');
              $items_res = safe_query("SELECT menu_item_id, quantity FROM order_items WHERE order_id = " . intval($order_id));
              if ($items_res) {
                $up_stmt = safe_prepare("UPDATE menu_items SET stock_quantity = GREATEST(stock_quantity - ?, 0) WHERE id = ?");
                if (!$up_stmt) throw new Exception('Prepare failed for stock update');
                while ($it = $items_res->fetch_assoc()) {
                  $mid = intval($it['menu_item_id']);
                  $qty = intval($it['quantity']);
                  $up_stmt->bind_param('ii', $qty, $mid);
                  if (!$up_stmt->execute()) throw new Exception('Stock update failed: ' . $up_stmt->error);
                }
                $up_stmt->close();
              }
            }

            $c->commit();
            log_action($_SESSION['userid'] ?? 0, 'UPDATE_ORDER_STATUS', "Order #$order_id - Status: $new_status");
            if ($should_decrement) log_action($_SESSION['userid'] ?? 0, 'DECREMENT_STOCK_ON_COMPLETE', "Order #$order_id - decremented stock for items");
            $success = "Order #$order_id status updated.";
          } catch (Exception $e) {
            $c->rollback();
            $error = 'Failed to update order status: ' . htmlspecialchars($e->getMessage());
          }
        }
      }
    }
  }
}

// Handle update item quantity
if (isset($_POST['update_item_qty']) && isset($_POST['item_id'])) {
  if (!verify_csrf()) { $error = 'Invalid CSRF token.'; }
  else {
    $item_id = intval($_POST['item_id']);
    $order_id = intval($_POST['order_id'] ?? 0);
    $new_qty = max(1, intval($_POST['new_qty'] ?? 1));

    // Fetch existing item
    $it_res = safe_query("SELECT quantity, unit_price, subtotal FROM order_items WHERE id = $item_id AND order_id = $order_id LIMIT 1");
    if (!$it_res || $it_res->num_rows !== 1) {
      $error = 'Order item not found.';
    } else {
      $it = $it_res->fetch_assoc();
      $old_qty = intval($it['quantity']);
      $unit_price = (float)$it['unit_price'];
      $old_sub = (float)$it['subtotal'];
      $new_sub = $unit_price * $new_qty;

      $c = db();
      if (!$c) { $error = 'Database unavailable.'; }
      else {
        $c->begin_transaction();
        try {
          $stmt = safe_prepare("UPDATE order_items SET quantity = ?, subtotal = ? WHERE id = ?");
          if (!$stmt) throw new Exception('Prepare failed');
          $stmt->bind_param('idi', $new_qty, $new_sub, $item_id);
          if (!$stmt->execute()) throw new Exception('Execute failed: ' . $stmt->error);
          $stmt->close();

          // Adjust order total
          $diff = $new_sub - $old_sub;
          $stmt2 = safe_prepare("UPDATE orders SET total_amount = COALESCE(total_amount,0) + ? WHERE id = ?");
          if (!$stmt2) throw new Exception('Prepare failed');
          $stmt2->bind_param('di', $diff, $order_id);
          if (!$stmt2->execute()) throw new Exception('Execute failed: ' . $stmt2->error);
          $stmt2->close();

          $c->commit();
          log_action($_SESSION['userid'] ?? 0, 'UPDATE_ORDER_ITEM_QTY', "Order #$order_id - Item $item_id qty $old_qty -> $new_qty");
          $success = 'Item quantity updated.';
        } catch (Exception $e) {
          $c->rollback();
          $error = 'Failed to update item: ' . htmlspecialchars($e->getMessage());
        }
      }
    }
  }
}

// Handle update order notes (internal admin-only)
if (isset($_POST['update_notes']) && isset($_POST['order_id'])) {
  if (!verify_csrf()) { $error = 'Invalid CSRF token.'; }
  else {
    $order_id = intval($_POST['order_id']);
    $notes = trim($_POST['notes'] ?? '');
    // Check if notes column exists before attempting update
    $col_check = safe_query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'notes'");
    if ($col_check && $col_check->num_rows > 0) {
      $stmt = safe_prepare("UPDATE orders SET notes = ? WHERE id = ?");
      if ($stmt) {
        $stmt->bind_param('si', $notes, $order_id);
        if ($stmt->execute()) {
          log_action($_SESSION['userid'] ?? 0, 'UPDATE_ORDER_NOTES', "Order #$order_id notes updated");
          $success = 'Order notes updated.';
        }
        $stmt->close();
      } else {
        $error = 'Failed to prepare notes update.';
      }
    } else {
      $error = 'Notes feature not yet available. Please run the database migration.';
    }
  }
}

$filter = $_GET['filter'] ?? 'all';
$search = trim($_GET['search'] ?? '');
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$min_amount = floatval($_GET['min_amount'] ?? 0);
$max_amount = floatval($_GET['max_amount'] ?? 0);

$where = [];
if ($filter !== 'all') {
  $where[] = " o.status = '" . safe_escape_raw($filter) . "'";
}
if (!empty($search)) {
  $s = safe_escape_raw($search);
  $where[] = " (o.id LIKE '%$s%' OR u.username LIKE '%$s%')";
}
if (!empty($date_from)) {
  $where[] = " DATE(o.order_time) >= '" . safe_escape_raw($date_from) . "'";
}
if (!empty($date_to)) {
  $where[] = " DATE(o.order_time) <= '" . safe_escape_raw($date_to) . "'";
}
if ($min_amount > 0) {
  $where[] = " o.total_amount >= " . floatval($min_amount);
}
if ($max_amount > 0) {
  $where[] = " o.total_amount <= " . floatval($max_amount);
}

$where_clause = !empty($where) ? ' WHERE ' . implode(' AND ', $where) : '';

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$allowedPer = [10,20,50,100];
$perPage = isset($_GET['per_page']) && in_array(intval($_GET['per_page']), $allowedPer) ? intval($_GET['per_page']) : 20;
$offset = ($page - 1) * $perPage;

$orders_rows = [];
$totalOrders = 0;

// Count total matching orders for pagination
$count_sql = "SELECT COUNT(DISTINCT o.id) as cnt FROM orders o JOIN users u ON o.user_id = u.id LEFT JOIN order_items oi ON o.id = oi.order_id $where_clause";
$count_res = safe_query($count_sql);
if ($count_res && $count_res->num_rows > 0) {
  $totalOrders = intval($count_res->fetch_assoc()['cnt']);
}

if ($totalOrders > 0) {
  $orders_sql = "SELECT o.id, o.user_id, u.username, o.status, o.total_amount, o.order_time, o.completed_time, COUNT(oi.id) as items
    FROM orders o
    JOIN users u ON o.user_id = u.id
    LEFT JOIN order_items oi ON o.id = oi.order_id
    $where_clause
    GROUP BY o.id
    ORDER BY o.order_time DESC
    LIMIT $offset, $perPage";

  $orders_res = safe_query($orders_sql);
  if ($orders_res) {
    while ($r = $orders_res->fetch_assoc()) {
      $r['notes'] = '';
      $r['display_status'] = $r['status'];
      $col_check = safe_query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'delivery_status'");
      if ($col_check && $col_check->num_rows > 0) {
        $ds_res = safe_query("SELECT delivery_status FROM orders WHERE id = " . intval($r['id']) . " LIMIT 1");
        if ($ds_res && $ds_res->num_rows > 0) {
          $ds_row = $ds_res->fetch_assoc();
          $ds = $ds_row['delivery_status'] ?? '';
          if (in_array($ds, ['delivered', 'failed'])) {
            $r['display_status'] = $ds;
          }
        }
      }
      $orders_rows[] = $r;
    }
  }
}

$totalPages = $totalOrders > 0 ? (int)ceil($totalOrders / $perPage) : 1;

// Prepare numeric page range (show up to 7 pages centered on current)
$range = 3;
$startPage = max(1, $page - $range);
$endPage = min($totalPages, $page + $range);
// Adjust range if near edges to try to show 7 pages
if ($endPage - $startPage < $range * 2) {
  $startPage = max(1, min($startPage, max(1, $totalPages - $range * 2)));
  $endPage = min($totalPages, max($endPage, min($totalPages, $range * 2 + 1)));
}

$success = $success ?? '';
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manage Orders - Mist & Bliss Cafe</title>
  <link rel="stylesheet" href="../assets/style.css">
  <script src="../assets/app.js"></script>
  <style>
    .filter-buttons { display:flex; gap:0.75rem; margin:2rem 0; flex-wrap:wrap; }
    .filter-btn { padding:0.7rem 1.2rem; background:var(--border-light); border:none; border-radius:8px; cursor:pointer; font-weight:600; }
    .order-row-detail { display:none; background:#f9f9f9; }
    .order-row-detail.active { display:table-row !important; }
    .order-item { box-shadow: var(--shadow-sm); padding:1rem; border-radius:6px; margin-bottom:0.5rem; background:white; }
    .order-detail-content { padding: 1rem 2rem; }
  </style>
</head>
<body class="has-sidebar">
  <?php include __DIR__ . '/../includes/admin_nav.php'; ?>

  <div class="container">
    <h1>📦 Manage Orders</h1>

    <?php include __DIR__ . '/../includes/alert.php'; ?>

    <div class="search-filters">
      <form method="GET" style="display:grid;">
        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:1rem;">
          <div>
            <label>🔍 Search Order/Customer</label>
            <input type="text" name="search" placeholder="Order ID or customer name" value="<?= htmlspecialchars($search) ?>">
          </div>
          <div>
            <label>📅 From Date</label>
            <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>">
          </div>
          <div>
            <label>📅 To Date</label>
            <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>">
          </div>
          <div>
            <label>💰 Min Amount</label>
            <input type="number" name="min_amount" placeholder="0" value="<?= $min_amount > 0 ? $min_amount : '' ?>" step="0.01">
          </div>
          <div>
            <label>💰 Max Amount</label>
            <input type="number" name="max_amount" placeholder="0" value="<?= $max_amount > 0 ? $max_amount : '' ?>" step="0.01">
          </div>
          <div>
            <label>📊 Status</label>
            <select name="filter">
              <option value="all" <?= $filter === 'all' ? 'selected' : '' ?>>All</option>
              <option value="pending" <?= $filter === 'pending' ? 'selected' : '' ?>>⏳ Pending</option>
              <option value="preparing" <?= $filter === 'preparing' ? 'selected' : '' ?>>👨‍🍳 Preparing</option>
              <option value="ready" <?= $filter === 'ready' ? 'selected' : '' ?>>✓ Ready</option>
              <option value="completed" <?= $filter === 'completed' ? 'selected' : '' ?>>✓✓ Completed</option>
              <option value="cancelled" <?= $filter === 'cancelled' ? 'selected' : '' ?>>✗ Cancelled</option>
            </select>
          </div>
        </div>
        <div style="margin-top:1rem; display:flex; gap:12px; align-items:center; flex-wrap:wrap;">
          <button type="submit" class="search-btn">🔎 Search</button>
          <a href="orders.php" class="clear-filters">🔄 Clear</a>

          <div style="margin-left:auto; display:flex; gap:8px; align-items:center;">
            <label style="font-weight:600;">Per Page</label>
            <select name="per_page" onchange="this.form.submit()">
              <?php foreach([10,20,50,100] as $pp): ?>
                <option value="<?= $pp ?>" <?= $perPage == $pp ? 'selected' : '' ?>><?= $pp ?> / page</option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
      </form>
    </div>

    <table>
      <tr>
        <th>Order ID</th>
        <th>Customer</th>
        <th>Items</th>
        <th>Total</th>
        <th>Status</th>
        <th>Time</th>
        <th>Action</th>
      </tr>
      <?php foreach ($orders_rows as $order): ?>
      <tr>
        <td><strong>#<?= (int)$order['id'] ?></strong></td>
        <td><?= htmlspecialchars($order['username']) ?></td>
        <td><?= (int)$order['items'] ?></td>
        <td><?= format_price($order['total_amount'] ?? 0) ?></td>
        <td><?= htmlspecialchars($order['display_status'] ?? $order['status']) ?></td>
        <td><?= htmlspecialchars($order['order_time']) ?></td>
        <td>
          <button onclick="document.getElementById('detail-<?= (int)$order['id'] ?>').classList.toggle('active')">Details</button>
        </td>
      </tr>
      <tr id="detail-<?= (int)$order['id'] ?>" class="order-row-detail">
        <td colspan="7">
          <div class="order-detail-content">
            <div class="order-items">
            <?php
            $items_res = safe_query("SELECT oi.*, m.name, m.image_thumb_url FROM order_items oi JOIN menu_items m ON oi.menu_item_id = m.id WHERE oi.order_id = " . intval($order['id']));
            $items_rows = [];
            if ($items_res) { while ($it = $items_res->fetch_assoc()) $items_rows[] = $it; }
            foreach ($items_rows as $item): ?>
              <div class="order-item" style="display:flex; justify-content:space-between; align-items:center;">
                <div style="display:flex; align-items:center; gap:0.5rem;">
                  <?php $thumb = !empty($item['image_thumb_url']) ? '../' . ltrim($item['image_thumb_url'], '/') : ''; ?>
                  <?php if ($thumb): ?><img src="<?= htmlspecialchars($thumb) ?>" alt="<?= htmlspecialchars($item['name']) ?>" style="width:48px;height:48px;object-fit:cover;border-radius:6px;border:1px solid #eee;"><?php endif; ?>
                  <div>
                    <strong><?= htmlspecialchars($item['name']) ?></strong> × <?= (int)$item['quantity'] ?> — <?= format_price($item['subtotal'] ?? 0) ?>
                                <form method="post" style="display:inline; margin-right:0.5rem;">
                                  <?= csrf_input() ?>
                                  <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
                                  <input type="hidden" name="item_id" value="<?= (int)$item['id'] ?>">
                                  <input type="number" name="new_qty" min="1" value="<?= (int)$item['quantity'] ?>" style="width:50px;">
                                  <button type="submit" name="update_item_qty" class="btn-small" style="background:#FF9800; color:white; padding:0.3rem 0.6rem; border-radius:4px; border:none; cursor:pointer; font-size:0.8rem;">Update</button>
                                </form>
                  </div>
                </div>
                <form method="post" style="display:inline;">
                  <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
                  <input type="hidden" name="item_id" value="<?= (int)$item['id'] ?>">
                                    <?= csrf_input() ?>
                  <button type="submit" name="delete_item" class="btn-small" style="background:#DC2626; color:white; padding:0.3rem 0.6rem; border-radius:4px; border:none; cursor:pointer; font-size:0.8rem;" onclick="return confirm('Remove this item?');">Remove</button>
                </form>
              </div>
            <?php endforeach; ?>

            <div style="margin-top:1rem;">
              <h3>Internal Notes (admin only)</h3>
              <form method="post" style="display:flex; flex-direction:column; gap:0.5rem; margin-bottom:1rem;">
                <?= csrf_input() ?>
                <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
                <textarea name="notes" rows="3" style="width:100%;"><?= htmlspecialchars($order['notes'] ?? '') ?></textarea>
                <div>
                  <button type="submit" name="update_notes" class="btn-small" style="background:#6B7280; color:white;">Save Notes</button>
                </div>
              </form>

              <form method="post" style="display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap;">
                <?= csrf_input() ?>
                <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
                <select name="menu_item_id" required style="min-width:220px;">
                  <option value="">Select product...</option>
                  <?php
                  $menu_q_res = safe_query("SELECT id, name, price FROM menu_items WHERE is_available = 1 ORDER BY category, name");
                  $menu_rows = [];
                  if ($menu_q_res) { while ($mm = $menu_q_res->fetch_assoc()) $menu_rows[] = $mm; }
                  foreach ($menu_rows as $m):
                  ?>
                  <option value="<?= (int)$m['id'] ?>"><?= htmlspecialchars($m['name']) ?> — <?= format_price($m['price']) ?></option>
                  <?php endforeach; ?>
                </select>
                <input type="number" name="qty" min="1" value="1" style="width:80px;">
                <button type="submit" name="add_item" class="btn-small">Add</button>
              </form>
            </div>
          </div>
          <div style="margin-top:1rem;">
            <form method="post">
                            <?= csrf_input() ?>
              <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
              <?php
                // Check if order has a final delivery status
                $is_delivery_final = false;
                $delivery_status_display = '';
                $col_check = safe_query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'delivery_status'");
                if ($col_check && $col_check->num_rows > 0) {
                  $ds_res = safe_query("SELECT delivery_status FROM orders WHERE id = " . intval($order['id']) . " LIMIT 1");
                  if ($ds_res && $ds_res->num_rows > 0) {
                    $ds_row = $ds_res->fetch_assoc();
                    $ds = $ds_row['delivery_status'] ?? '';
                    if (in_array($ds, ['delivered', 'failed'])) {
                      $is_delivery_final = true;
                      $delivery_status_display = $ds;
                    }
                  }
                }
              ?>
              <div style="display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap; margin-bottom:0.5rem;">
                <strong style="font-size:0.9rem;">Kitchen Status:</strong>
                <span style="background:#E5DDD0; padding:0.25rem 0.5rem; border-radius:4px; font-size:0.85rem;"><?= htmlspecialchars(ucfirst($order['status'])) ?></span>
                <?php if ($is_delivery_final && $delivery_status_display): ?>
                  <strong style="font-size:0.9rem; margin-left:1rem;">Delivery Status:</strong>
                  <span style="background:#<?= $delivery_status_display === 'delivered' ? '10B981' : 'E11D48' ?>; color:white; padding:0.25rem 0.5rem; border-radius:4px; font-size:0.85rem;"><?= htmlspecialchars(ucfirst($delivery_status_display)) ?></span>
                <?php endif; ?>
              </div>
              <select name="status" <?= $is_delivery_final ? 'disabled' : '' ?> style="<?= $is_delivery_final ? 'opacity:0.6; cursor:not-allowed;' : '' ?>">
                <option value="pending" <?= $order['status'] === 'pending' ? 'selected' : '' ?>>pending</option>
                <option value="preparing" <?= $order['status'] === 'preparing' ? 'selected' : '' ?>>preparing</option>
                <option value="ready" <?= $order['status'] === 'ready' ? 'selected' : '' ?>>ready</option>
                <option value="completed" <?= $order['status'] === 'completed' ? 'selected' : '' ?>>completed</option>
                <option value="cancelled" <?= $order['status'] === 'cancelled' ? 'selected' : '' ?>>cancelled</option>
              </select>
              <button type="submit" name="update_status" <?= $is_delivery_final ? 'disabled' : '' ?> style="<?= $is_delivery_final ? 'opacity:0.6; cursor:not-allowed;' : '' ?>">Update Status</button>
              <?php if ($is_delivery_final): ?>
                <span style="font-size:0.8rem; color:#666; margin-left:0.5rem;">⚠️ Locked: Rider has set final delivery status</span>
              <?php endif; ?>
              <a class="btn-small" href="print_order.php?order_id=<?= (int)$order['id'] ?>" target="_blank" style="margin-left:0.5rem; background:#111827; color:#fff; padding:0.35rem 0.6rem; border-radius:4px; text-decoration:none;">Print Receipt</a>
            </form>
            </div>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
    </table>

    <!-- Pagination controls -->
    <?php if (!empty($totalPages) && $totalPages > 1): ?>
      <div style="display:flex; gap:8px; align-items:center; margin-top:16px; flex-wrap:wrap;">
        <?php if ($page > 1): ?>
          <a class="btn" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">&laquo; Prev</a>
        <?php else: ?>
          <button class="btn" disabled>&laquo; Prev</button>
        <?php endif; ?>

        <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
          <?php if ($p == $page): ?>
            <button class="btn" disabled style="font-weight:700; background:var(--cafe-tan); color:white;"><?= $p ?></button>
          <?php else: ?>
            <a class="btn" href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>"><?= $p ?></a>
          <?php endif; ?>
        <?php endfor; ?>

        <?php if ($page < $totalPages): ?>
          <a class="btn" href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">Next &raquo;</a>
        <?php else: ?>
          <button class="btn" disabled>Next &raquo;</button>
        <?php endif; ?>

        <span style="margin-left:8px;">Page <?= $page ?> of <?= $totalPages ?> (<?= $totalOrders ?> orders)</span>
      </div>
    <?php endif; ?>
  </div>

  <script>
    // progressive enhancement only
  </script>
</body>
</html>