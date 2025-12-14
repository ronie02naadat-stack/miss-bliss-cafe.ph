<?php
/**
 * API endpoint for AJAX polling of pending/preparing orders (for kitchen display)
 * Returns JSON with order tickets for real-time kitchen dashboard updates.
 * Usage: GET /api/poll_orders.php?role=kitchen&since=<timestamp>
 */
include('../config.php');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

// Basic auth check: require session
if (empty($_SESSION['userid'])) {
  http_response_code(401);
  echo json_encode(['error' => 'Unauthorized']);
  exit();
}

$role = trim($_GET['role'] ?? '');
$since = intval($_GET['since'] ?? 0);

// Validate role: only kitchen or rider can poll
if (!in_array($role, ['kitchen', 'rider'])) {
  http_response_code(400);
  echo json_encode(['error' => 'Invalid role']);
  exit();
}

try {
  $result = [];

  if ($role === 'kitchen') {
    // Kitchen sees pending/preparing orders
    $sql = "SELECT o.id, o.order_time, u.username, o.status, COUNT(oi.id) as item_count
            FROM orders o
            JOIN users u ON o.user_id = u.id
            LEFT JOIN order_items oi ON o.id = oi.order_id
            WHERE o.status IN ('pending', 'preparing')
            GROUP BY o.id
            ORDER BY o.order_time ASC
            LIMIT 20";
    
    $res = safe_query($sql);
    $orders = [];
    if ($res) {
      while ($row = $res->fetch_assoc()) {
        $row['order_time_formatted'] = date('H:i', strtotime($row['order_time']));
        $orders[] = $row;
      }
    }
    $result = ['orders' => $orders, 'timestamp' => time()];
  }
  else if ($role === 'rider') {
    // Rider sees ready/out-for-delivery orders (if available)
        $sql = "SELECT o.id, o.order_time, u.username, u.phone, u.address, o.status, 
          COALESCE(o.delivery_status, 'pending') as delivery_status, COUNT(oi.id) as item_count
          FROM orders o
          JOIN users u ON o.user_id = u.id
          LEFT JOIN order_items oi ON o.id = oi.order_id
          WHERE (
            (o.status = 'ready' AND (o.delivery_status IS NULL OR o.delivery_status = 'pending'))
            OR
            o.delivery_status = 'out_for_delivery'
          )
          GROUP BY o.id
          ORDER BY o.order_time ASC
          LIMIT 20";
    
    $res = safe_query($sql);
    $orders = [];
    if ($res) {
      while ($row = $res->fetch_assoc()) {
        $row['order_time_formatted'] = date('H:i', strtotime($row['order_time']));
        $orders[] = $row;
      }
    }
    $result = ['orders' => $orders, 'timestamp' => time()];
  }

  http_response_code(200);
  echo json_encode($result);
} catch (Exception $e) {
  http_response_code(500);
  echo json_encode(['error' => $e->getMessage()]);
}
?>
