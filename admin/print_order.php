<?php
include('../config.php');
require_admin();

$order_id = intval($_GET['order_id'] ?? 0);
if ($order_id <= 0) {
  echo "<p>Invalid order id.</p>";
  exit;
}

// Fetch order
$order_res = safe_query("SELECT o.id, o.user_id, u.username, o.status, COALESCE(o.total_amount, 0) as total_amount, o.order_time, o.completed_time FROM orders o JOIN users u ON o.user_id = u.id WHERE o.id = $order_id LIMIT 1");
if (!$order_res || $order_res->num_rows !== 1) {
  echo "<p>Order not found.</p>";
  exit;
}
$order = $order_res->fetch_assoc();

// Fetch order notes if column exists
$order['notes'] = '';
$notes_col_check = safe_query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'notes'");
if ($notes_col_check && $notes_col_check->num_rows > 0) {
  $notes_res = safe_query("SELECT notes FROM orders WHERE id = $order_id LIMIT 1");
  if ($notes_res && $notes_res->num_rows > 0) {
    $notes_row = $notes_res->fetch_assoc();
    $order['notes'] = $notes_row['notes'] ?? '';
  }
}

// Fetch items
$items_res = safe_query("SELECT oi.*, m.name, m.image_thumb_url FROM order_items oi JOIN menu_items m ON oi.menu_item_id = m.id WHERE oi.order_id = $order_id");
$items = [];
if ($items_res) {
  while ($r = $items_res->fetch_assoc()) $items[] = $r;
}

function print_price($v) { return htmlspecialchars(number_format((float)$v, 2)); }
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Print Receipt - Order #<?= (int)$order['id'] ?></title>
  <style>
    body { font-family: Arial, Helvetica, sans-serif; color:#111; padding:20px; max-width:800px; margin:auto; }
    .receipt { border:1px solid #ddd; padding:16px; }
    h1 { margin:0 0 8px 0; font-size:20px; }
    .meta { margin-bottom:12px; color:#444; }
    table { width:100%; border-collapse: collapse; margin-top:8px; }
    th, td { padding:8px 6px; border-bottom:1px dashed #ddd; text-align:left; }
    .right { text-align:right; }
    .total { font-weight:700; font-size:18px; }
    @media print {
      .no-print { display:none; }
      body { margin:0; }
    }
  </style>
</head>
<body>
  <div class="no-print" style="text-align:right; margin-bottom:8px;">
    <button onclick="window.print()">Print</button>
    <button onclick="window.close()">Close</button>
  </div>
  <div class="receipt">
    <h1>Mist & Bliss Cafe</h1>
    <div class="meta">
      <div>Order #: <strong>#<?= (int)$order['id'] ?></strong></div>
      <div>Customer: <?= htmlspecialchars($order['username']) ?></div>
      <div>Time: <?= htmlspecialchars($order['order_time']) ?></div>
      <div>Status: <?= htmlspecialchars($order['status']) ?></div>
    </div>

    <table>
      <thead>
        <tr><th>Item</th><th></th><th class="right">Qty</th><th class="right">Unit</th><th class="right">Subtotal</th></tr>
      </thead>
      <tbody>
        <?php foreach ($items as $it):
          $thumb = !empty($it['image_thumb_url']) ? '../' . ltrim($it['image_thumb_url'], '/') : '';
        ?>
        <tr>
          <td><?= htmlspecialchars($it['name'] ?? 'Item') ?></td>
          <td><?php if ($thumb): ?><img src="<?= htmlspecialchars($thumb) ?>" alt="<?= htmlspecialchars($it['name']) ?>" style="width:48px;height:48px;object-fit:cover;border-radius:6px;border:1px solid #eee;"><?php endif; ?></td>
          <td class="right"><?= (int)$it['quantity'] ?></td>
          <td class="right"><?= print_price($it['unit_price'] ?? $it['price'] ?? 0) ?></td>
          <td class="right"><?= print_price($it['subtotal'] ?? 0) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr><td colspan="3" class="right total">Total</td><td class="right total"><?= print_price($order['total_amount'] ?? 0) ?></td></tr>
      </tfoot>
    </table>

    <?php if (!empty($order['notes'])): ?>
      <div style="margin-top:12px; border-top:1px solid #eee; padding-top:8px; color:#333;">
        <strong>Internal Notes:</strong>
        <div><?= nl2br(htmlspecialchars($order['notes'])) ?></div>
      </div>
    <?php endif; ?>

    <div style="margin-top:18px; font-size:12px; color:#666;">Thank you for ordering at Mist & Bliss Cafe.</div>
  </div>
</body>
</html>
