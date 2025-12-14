<?php
include('../config.php');
require_admin();

header('Content-Type: application/json');

$action = $_GET['action'] ?? '';

switch($action) {
  case 'daily_revenue':
    $period = $_GET['period'] ?? 7; // Default to 7 days
      $result = safe_query("SELECT DATE(order_time) as date, SUM(total_amount) as revenue, COUNT(*) as orders FROM orders WHERE order_time >= DATE_SUB(NOW(), INTERVAL $period DAY) GROUP BY DATE(order_time) ORDER BY order_time ASC");
    
    $data = [];
      if ($result) while($row = $result->fetch_assoc()) {
      $data[] = [
        'date' => $row['date'],
        'revenue' => (float)$row['revenue'],
        'orders' => (int)$row['orders']
      ];
    }
    echo json_encode($data);
    break;

  case 'hourly_orders':
    $today = date('Y-m-d');
      $result = safe_query("SELECT HOUR(order_time) as hour, COUNT(*) as count FROM orders WHERE DATE(order_time) = '$today' GROUP BY HOUR(order_time) ORDER BY hour ASC");
    
    $data = array_fill(0, 24, 0);
      if ($result) while($row = $result->fetch_assoc()) {
      $data[(int)$row['hour']] = (int)$row['count'];
    }
    echo json_encode($data);
    break;

  case 'top_items':
    $limit = $_GET['limit'] ?? 10;
      $result = safe_query("SELECT m.name, SUM(oi.quantity) as qty, SUM(oi.subtotal) as revenue FROM order_items oi JOIN menu_items m ON oi.menu_item_id = m.id GROUP BY m.id, m.name ORDER BY qty DESC LIMIT $limit");
    
    $data = [];
      if ($result) while($row = $result->fetch_assoc()) {
      $data[] = [
        'name' => $row['name'],
        'qty' => (int)$row['qty'],
        'revenue' => (float)$row['revenue']
      ];
    }
    echo json_encode($data);
    break;

  case 'status_distribution':
    $date = $_GET['date'] ?? date('Y-m-d');
      $result = safe_query("SELECT status, COUNT(*) as count FROM orders WHERE DATE(order_time) = '$date' GROUP BY status");
    
    $data = [
      'pending' => 0,
      'preparing' => 0,
      'ready' => 0,
      'completed' => 0,
      'cancelled' => 0
    ];
    
      if ($result) while($row = $result->fetch_assoc()) {
      $data[$row['status']] = (int)$row['count'];
    }
    echo json_encode($data);
    break;

  case 'customer_stats':
    $total_res = safe_query("SELECT COUNT(*) as c FROM users WHERE role='customer'");
    $this_month_res = safe_query("SELECT COUNT(*) as c FROM users WHERE role='customer' AND created_at >= DATE_FORMAT(NOW(), '%Y-%m-01')");

    $total = $total_res ? ($total_res->fetch_assoc()['c'] ?? 0) : 0;
    $this_month = $this_month_res ? ($this_month_res->fetch_assoc()['c'] ?? 0) : 0;
    
    echo json_encode([
      'total' => (int)$total,
      'this_month' => (int)$this_month
    ]);
    break;

  case 'revenue_summary':
    $today = date('Y-m-d');
    $month = date('Y-m-01');
    $year = date('Y-01-01');
    
      $today_res = safe_query("SELECT SUM(total_amount) as revenue FROM orders WHERE DATE(order_time) = '$today'");
      $month_res = safe_query("SELECT SUM(total_amount) as revenue FROM orders WHERE DATE(order_time) >= '$month'");
      $year_res = safe_query("SELECT SUM(total_amount) as revenue FROM orders WHERE DATE(order_time) >= '$year'");

      $today_data = $today_res ? $today_res->fetch_assoc() : [];
      $month_data = $month_res ? $month_res->fetch_assoc() : [];
      $year_data = $year_res ? $year_res->fetch_assoc() : [];
    
    echo json_encode([
      'today' => (float)($today_data['revenue'] ?? 0),
      'this_month' => (float)($month_data['revenue'] ?? 0),
      'this_year' => (float)($year_data['revenue'] ?? 0)
    ]);
    break;

  default:
    echo json_encode(['error' => 'Invalid action']);
}
?>
