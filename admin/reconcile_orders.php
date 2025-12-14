<?php
include('../config.php');
require_admin();

$message = '';
$error = '';

// Handle admin fixes
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && isset($_POST['order_id'])) {
  if (!verify_csrf()) { $error = 'Invalid CSRF token.'; }
  else {
    $order_id = intval($_POST['order_id']);
    $action = $_POST['action'];

    if ($order_id > 0) {
      if ($action === 'set_delivery') {
        $new = $_POST['delivery_status'] ?? 'pending';
        $stmt = safe_prepare("UPDATE orders SET delivery_status = ? WHERE id = ?");
        if ($stmt) {
          $stmt->bind_param('si', $new, $order_id);
          if ($stmt->execute()) {
            log_action($_SESSION['userid'], 'ADMIN_SET_DELIVERY', "Order #$order_id delivery_status=$new");
            $message = "Updated delivery_status for order #$order_id to $new.";
          } else {
            $error = "Failed to update delivery_status.";
          }
          $stmt->close();
        }
      } elseif ($action === 'set_status') {
        $new = $_POST['status'] ?? 'pending';
        $stmt = safe_prepare("UPDATE orders SET status = ? WHERE id = ?");
        if ($stmt) {
          $stmt->bind_param('si', $new, $order_id);
          if ($stmt->execute()) {
            log_action($_SESSION['userid'], 'ADMIN_SET_STATUS', "Order #$order_id status=$new");
            $message = "Updated status for order #$order_id to $new.";
          } else {
            $error = "Failed to update status.";
          }
          $stmt->close();
        }
      }
    }
  }
}

// Find suspicious orders
$suspicious_sql = "SELECT id, user_id, status, COALESCE(delivery_status,'pending') as delivery_status, total_amount, order_time
  FROM orders
  WHERE (
    (delivery_status = 'pending' AND status NOT IN ('ready'))
    OR (delivery_status = 'out_for_delivery' AND status NOT IN ('completed'))
    OR (status = 'ready' AND (delivery_status IS NOT NULL AND delivery_status NOT IN ('pending','out_for_delivery')))
  )
  ORDER BY order_time DESC
  LIMIT 200";

$res = safe_query($suspicious_sql);

?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Reconcile Orders - Admin</title>
  <link rel="stylesheet" href="../assets/style.css">
  <style>
    .fix-table { width:100%; border-collapse:collapse; }
    .fix-table th, .fix-table td { padding:0.5rem; border:1px solid var(--border-light); }
    .fix-actions { display:flex; gap:0.5rem; }
  </style>
</head>
<body class="has-sidebar">
  <?php include __DIR__ . '/../includes/admin_nav.php'; ?>
  <div class="container">
    <h1>Order Reconciliation</h1>
    <?php if (!empty($message)) { echo '<div class="message">' . htmlspecialchars($message) . '</div>'; } ?>
    <?php if (!empty($error)) { echo '<div class="error">' . htmlspecialchars($error) . '</div>'; } ?>

    <p>These orders have mismatched kitchen vs delivery states. Use the controls to correct status or delivery status.</p>

    <?php if ($res && $res->num_rows > 0): ?>
    <table class="fix-table">
      <tr><th>Order</th><th>User</th><th>Order Time</th><th>Total</th><th>Kitchen Status</th><th>Delivery Status</th><th>Actions</th></tr>
      <?php while ($r = $res->fetch_assoc()):
        $user = get_user_by_id($r['user_id']);
      ?>
      <tr>
        <td>#<?= (int)$r['id'] ?></td>
        <td><?= htmlspecialchars($user['username'] ?? 'user'.$r['user_id']) ?></td>
        <td><?= date('M d H:i', strtotime($r['order_time'])) ?></td>
        <td><?= format_price($r['total_amount'] ?? 0) ?></td>
        <td><?= htmlspecialchars($r['status']) ?></td>
        <td><?= htmlspecialchars($r['delivery_status']) ?></td>
        <td>
          <div class="fix-actions">
            <form method="post" style="display:inline">
              <?= csrf_input() ?>
              <input type="hidden" name="order_id" value="<?= (int)$r['id'] ?>">
              <input type="hidden" name="action" value="set_delivery">
              <select name="delivery_status">
                <option value="pending" <?= $r['delivery_status']==='pending' ? 'selected' : '' ?>>pending</option>
                <option value="out_for_delivery" <?= $r['delivery_status']==='out_for_delivery' ? 'selected' : '' ?>>out_for_delivery</option>
                <option value="delivered" <?= $r['delivery_status']==='delivered' ? 'selected' : '' ?>>delivered</option>
                <option value="failed" <?= $r['delivery_status']==='failed' ? 'selected' : '' ?>>failed</option>
              </select>
              <button type="submit">Set Delivery</button>
            </form>

            <form method="post" style="display:inline">
              <?= csrf_input() ?>
              <input type="hidden" name="order_id" value="<?= (int)$r['id'] ?>">
              <input type="hidden" name="action" value="set_status">
              <select name="status">
                <option value="pending" <?= $r['status']==='pending' ? 'selected' : '' ?>>pending</option>
                <option value="preparing" <?= $r['status']==='preparing' ? 'selected' : '' ?>>preparing</option>
                <option value="ready" <?= $r['status']==='ready' ? 'selected' : '' ?>>ready</option>
                <option value="completed" <?= $r['status']==='completed' ? 'selected' : '' ?>>completed</option>
                <option value="cancelled" <?= $r['status']==='cancelled' ? 'selected' : '' ?>>cancelled</option>
              </select>
              <button type="submit">Set Status</button>
            </form>
          </div>
        </td>
      </tr>
      <?php endwhile; ?>
    </table>
    <?php else: ?>
      <div class="card"><h3>No suspicious orders found.</h3></div>
    <?php endif; ?>
  </div>
</body>
</html>
