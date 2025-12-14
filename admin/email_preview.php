<?php
include('../config.php');
require_admin();

$order_id = intval($_GET['order_id'] ?? 0);
// If no order specified, grab the most recent order
if ($order_id <= 0) {
  $r = safe_query("SELECT id FROM orders ORDER BY created_at DESC LIMIT 1");
  if ($r && $r->num_rows > 0) {
    $row = $r->fetch_assoc();
    $order_id = intval($row['id']);
  }
}

if ($order_id <= 0) {
  $error = 'No orders found to preview.';
}

if (empty($error)) {
  $order_res = safe_query("SELECT * FROM orders WHERE id = " . intval($order_id) . " LIMIT 1");
  $order = $order_res ? $order_res->fetch_assoc() : null;
  if (!$order) $error = 'Order not found.';
}

if (empty($error)) {
  $user = get_user_by_id($order['user_id']);
  $subject = "Order Confirmation #" . $order_id . " - Mist & Bliss Café";

  // Build HTML similar to send_order_confirmation but inline images as data: URIs for preview
  $html = "<p>Dear " . htmlspecialchars($user['full_name'] ?? $user['username']) . ",</p>";
  $html .= "<p>Your order has been received and is being prepared!</p>";
  $html .= "<p><strong>Order Details:</strong></p>";
  $html .= "<ul>";
  $html .= "<li>Order ID: #" . $order_id . "</li>";
  $html .= "<li>Total Amount: " . format_price($order['total_amount']) . "</li>";
  $html .= "<li>Status: " . htmlspecialchars(ucfirst($order['status'])) . "</li>";
  $html .= "</ul>";

  $items_stmt = safe_prepare("SELECT oi.qty, oi.unit_price, mi.name, mi.image_thumb_url, mi.image_url FROM order_items oi JOIN menu_items mi ON oi.menu_item_id = mi.id WHERE oi.order_id = ?");
  $html_items = '';
  if ($items_stmt) {
    $items_stmt->bind_param('i', $order_id);
    $items_stmt->execute();
    $res = $items_stmt->get_result();
    while ($r = $res->fetch_assoc()) {
      $name = htmlspecialchars($r['name']);
      $qty = intval($r['qty']);
      $price = format_price($r['unit_price']);
      $html_items .= "<li>$qty × $name ($price)";
      $img = !empty($r['image_thumb_url']) ? $r['image_thumb_url'] : (!empty($r['image_url']) ? $r['image_url'] : '');
      if (!empty($img)) {
        $img_path = __DIR__ . '/../' . ltrim($img, '/');
        if (is_file($img_path)) {
          $data = @file_get_contents($img_path);
          if ($data !== false) {
            $ext = strtolower(pathinfo($img_path, PATHINFO_EXTENSION));
            $mime = ($ext === 'png') ? 'image/png' : (($ext === 'webp') ? 'image/webp' : 'image/jpeg');
            $b64 = base64_encode($data);
            $html_items .= "<br><img src=\"data:$mime;base64,$b64\" style=\"max-width:120px;display:block;margin-top:6px;\">";
          } else {
            $base = rtrim((isset($_SERVER['REQUEST_SCHEME']) ? $_SERVER['REQUEST_SCHEME'] : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost')), '/');
            $html_items .= "<br><a href=\"$base/" . ltrim($img, '/') . "\">View Image</a>";
          }
        } else {
          $base = rtrim((isset($_SERVER['REQUEST_SCHEME']) ? $_SERVER['REQUEST_SCHEME'] : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost')), '/');
          $html_items .= "<br><a href=\"$base/" . ltrim($img, '/') . "\">View Image</a>";
        }
      }
      $html_items .= "</li>";
    }
    $items_stmt->close();
  }

  if (!empty($html_items)) {
    $html .= "<p><strong>Items:</strong></p><ul>$html_items</ul>";
  } else {
    $html .= "<p><em>No items found for this order.</em></p>";
  }

  $html .= "<p>We'll notify you when your order is ready for pickup.</p>";
  $html .= "<p>Thank you!<br>Mist & Bliss Café Team</p>";
}

?><!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Email Preview - Order #<?= htmlspecialchars($order_id) ?></title>
  <link rel="stylesheet" href="../assets/style.css">
  <style> .preview { background:white; padding:1.5rem; border-radius:8px; box-shadow:var(--shadow-soft); max-width:800px; margin:2rem auto; } </style>
</head>
<body class="has-sidebar">
  <?php include __DIR__ . '/../includes/admin_nav.php'; ?>
  <div class="container">
    <h1>Email Preview</h1>
    <?php if (!empty($error)): ?>
      <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php else: ?>
      <p>Subject: <strong><?= htmlspecialchars($subject) ?></strong></p>
      <p><em>Note: Images are inlined as base64 data URIs in this preview to simulate embedded thumbnails.</em></p>
      <div class="preview">
        <?= $html ?>
      </div>

      <h3>HTML Source</h3>
      <textarea style="width:100%;height:200px;"><?= htmlspecialchars($html) ?></textarea>

      <p style="margin-top:1rem;"><a href="email_preview.php?order_id=<?= intval($order_id) ?>&download=1" class="btn">Download HTML</a></p>
    <?php endif; ?>
  </div>
</body>
</html>
