<?php
require 'config.php';

// Check if there are orders
$orders = safe_query('SELECT id, user_id, status FROM orders LIMIT 1');
if ($orders && $orders->num_rows > 0) {
  $o = $orders->fetch_assoc();
  echo "Order found: ID=" . $o['id'] . ", User=" . $o['user_id'] . ", Status=" . $o['status'] . "\n";
  
  // Check items in this order
  $items = safe_query('SELECT id, menu_item_id, quantity FROM order_items WHERE order_id = ' . intval($o['id']));
  if ($items && $items->num_rows > 0) {
    echo "Items in order: " . $items->num_rows . "\n";
  } else {
    echo "No items in this order.\n";
  }
} else {
  echo "No orders in database.\n";
}
?>
