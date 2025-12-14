<?php
include('../config.php');
require_admin();

// Initialize date filter variables
$date_from = $_GET['date_from'] ?? date('Y-m-01');
$date_to = $_GET['date_to'] ?? date('Y-m-d');

$db = db();
if (!$db) {
  die('Database connection error.');
}
$from_escaped = $db->real_escape_string($date_from);
$to_escaped = $db->real_escape_string($date_to);

// Handle CSV export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
  $export_type = $_GET['export_type'] ?? 'orders';
  
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="report_' . $export_type . '_' . date('Y-m-d_His') . '.csv"');
  
  $output = fopen('php://output', 'w');
  
  if ($export_type === 'orders') {
    fputcsv($output, ['Order ID', 'Customer', 'Total', 'Status', 'Delivery Status', 'Date']);
    $sql = "SELECT o.id, u.username, o.total_amount, o.status, 
            COALESCE(o.delivery_status, 'N/A') as delivery_status, o.order_time
            FROM orders o JOIN users u ON o.user_id = u.id
            WHERE DATE(o.order_time) BETWEEN '$from_escaped' AND '$to_escaped'
            ORDER BY o.order_time DESC
            LIMIT 5000";
    $res = safe_query($sql);
    if ($res) {
      while ($row = $res->fetch_assoc()) {
        fputcsv($output, [
          $row['id'],
          $row['username'],
          $row['total_amount'],
          $row['status'],
          $row['delivery_status'],
          $row['order_time']
        ]);
      }
    }
  } elseif ($export_type === 'customers') {
    fputcsv($output, ['Username', 'Email', 'Orders', 'Total Spent', 'Joined']);
    $sql = "SELECT u.username, u.email, COUNT(o.id) as order_count, 
            COALESCE(SUM(o.total_amount), 0) as total_spent, u.created_at
            FROM users u
            LEFT JOIN orders o ON u.id = o.user_id AND DATE(o.order_time) BETWEEN '$from_escaped' AND '$to_escaped'
            WHERE u.role = 'customer'
            GROUP BY u.id
            ORDER BY total_spent DESC
            LIMIT 5000";
    $res = safe_query($sql);
    if ($res) {
      while ($row = $res->fetch_assoc()) {
        fputcsv($output, [
          $row['username'],
          $row['email'],
          $row['order_count'],
          $row['total_spent'],
          $row['created_at']
        ]);
      }
    }
  } elseif ($export_type === 'products') {
    fputcsv($output, ['Product', 'Category', 'Orders', 'Revenue', 'Avg Rating']);
    $sql = "SELECT m.name, m.category, COUNT(oi.id) as order_count, 
            COALESCE(SUM(oi.subtotal), 0) as revenue,
            COALESCE(AVG(r.rating), 0) as avg_rating
            FROM menu_items m
            LEFT JOIN order_items oi ON m.id = oi.menu_item_id
            LEFT JOIN orders o ON oi.order_id = o.id AND DATE(o.order_time) BETWEEN '$from_escaped' AND '$to_escaped'
            LEFT JOIN reviews r ON m.id = r.menu_item_id AND r.is_approved = TRUE
            GROUP BY m.id
            ORDER BY revenue DESC
            LIMIT 5000";
    $res = safe_query($sql);
    if ($res) {
      while ($row = $res->fetch_assoc()) {
        fputcsv($output, [
          $row['name'],
          $row['category'],
          $row['order_count'],
          $row['revenue'],
          round($row['avg_rating'], 2)
        ]);
      }
    }
  } elseif ($export_type === 'daily') {
    fputcsv($output, ['Date', 'Orders', 'Revenue', 'Avg Order Value']);
    $sql = "SELECT DATE(o.order_time) as date, COUNT(o.id) as order_count, 
            SUM(o.total_amount) as revenue, AVG(o.total_amount) as avg_value
            FROM orders o
            WHERE o.status = 'completed' AND DATE(o.order_time) BETWEEN '$from_escaped' AND '$to_escaped'
            GROUP BY DATE(o.order_time)
            ORDER BY date DESC";
    $res = safe_query($sql);
    if ($res) {
      while ($row = $res->fetch_assoc()) {
        fputcsv($output, [
          $row['date'],
          $row['order_count'],
          $row['revenue'],
          round($row['avg_value'], 2)
        ]);
      }
    }
  }
  
  fclose($output);
  exit();
}

// Fetch reporting data
// Overall stats
$overall_sql = "SELECT 
  COUNT(DISTINCT o.id) as total_orders,
  COUNT(DISTINCT o.user_id) as total_customers,
  SUM(CASE WHEN o.status = 'completed' THEN o.total_amount ELSE 0 END) as total_revenue,
  AVG(CASE WHEN o.status = 'completed' THEN o.total_amount ELSE 0 END) as avg_order_value,
  COUNT(CASE WHEN o.status = 'completed' THEN 1 END) as completed_orders,
  COUNT(CASE WHEN o.status = 'cancelled' THEN 1 END) as cancelled_orders
  FROM orders o
  WHERE DATE(o.order_time) BETWEEN '$from_escaped' AND '$to_escaped'";
$overall_res = safe_query($overall_sql);
$overall = $overall_res ? $overall_res->fetch_assoc() : [];

// Daily revenue
$daily_sql = "SELECT DATE(o.order_time) as date, COUNT(o.id) as count, SUM(o.total_amount) as revenue
  FROM orders o
  WHERE o.status = 'completed' AND DATE(o.order_time) BETWEEN '$from_escaped' AND '$to_escaped'
  GROUP BY DATE(o.order_time)
  ORDER BY date ASC
  LIMIT 31";
$daily_res = safe_query($daily_sql);
$daily_data = [];
if ($daily_res) {
  while ($row = $daily_res->fetch_assoc()) {
    $daily_data[] = $row;
  }
}

// Top products
$top_products_sql = "SELECT m.name, COUNT(oi.id) as qty, SUM(oi.subtotal) as revenue
  FROM order_items oi
  JOIN menu_items m ON oi.menu_item_id = m.id
  JOIN orders o ON oi.order_id = o.id
  WHERE DATE(o.order_time) BETWEEN '$from_escaped' AND '$to_escaped'
  GROUP BY m.id
  ORDER BY qty DESC
  LIMIT 10";
$top_products_res = safe_query($top_products_sql);
$top_products = [];
if ($top_products_res) {
  while ($row = $top_products_res->fetch_assoc()) {
    $top_products[] = $row;
  }
}

// Top customers
$top_customers_sql = "SELECT u.username, COUNT(o.id) as orders, SUM(o.total_amount) as spent
  FROM orders o
  JOIN users u ON o.user_id = u.id
  WHERE DATE(o.order_time) BETWEEN '$from_escaped' AND '$to_escaped'
  GROUP BY u.id
  ORDER BY spent DESC
  LIMIT 10";
$top_customers_res = safe_query($top_customers_sql);
$top_customers = [];
if ($top_customers_res) {
  while ($row = $top_customers_res->fetch_assoc()) {
    $top_customers[] = $row;
  }
}

// Category breakdown
$category_sql = "SELECT m.category, COUNT(oi.id) as qty, SUM(oi.subtotal) as revenue
  FROM order_items oi
  JOIN menu_items m ON oi.menu_item_id = m.id
  JOIN orders o ON oi.order_id = o.id
  WHERE DATE(o.order_time) BETWEEN '$from_escaped' AND '$to_escaped'
  GROUP BY m.category
  ORDER BY revenue DESC";
$category_res = safe_query($category_sql);
$categories = [];
if ($category_res) {
  while ($row = $category_res->fetch_assoc()) {
    $categories[] = $row;
  }
}
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Reports - Mist & Bliss Cafe</title>
  <link rel="stylesheet" href="../assets/style.css">
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <script src="../assets/app.js"></script>
  <style>
    .reports-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 1.5rem;
      flex-wrap: wrap;
      gap: 1rem;
    }

    .filter-bar {
      background: white;
      padding: 1.5rem;
      border-radius: 8px;
      margin-bottom: 1.5rem;
      box-shadow: 0 1px 3px rgba(0,0,0,0.1);
      display: flex;
      gap: 1rem;
      flex-wrap: wrap;
      align-items: flex-end;
    }

    .filter-group {
      display: flex;
      flex-direction: column;
    }

    .filter-group label {
      font-weight: 600;
      margin-bottom: 0.4rem;
      font-size: 0.9rem;
    }

    .filter-group input {
      padding: 0.6rem;
      border: 1px solid #ddd;
      border-radius: 4px;
    }

    .btn-apply {
      background: #8B6F47;
      color: white;
      padding: 0.6rem 1.2rem;
      border: none;
      border-radius: 4px;
      cursor: pointer;
      font-weight: 600;
    }

    .btn-apply:hover {
      background: #6B5436;
    }

    .export-buttons {
      display: flex;
      gap: 0.5rem;
      flex-wrap: wrap;
    }

    .btn-export {
      padding: 0.5rem 0.8rem;
      background: #10B981;
      color: white;
      border: none;
      border-radius: 4px;
      cursor: pointer;
      font-size: 0.85rem;
      text-decoration: none;
      display: inline-block;
    }

    .btn-export:hover {
      background: #0E9770;
    }

    .stats-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 1.5rem;
      margin-bottom: 2rem;
    }

    .stat-box {
      background: linear-gradient(135deg, #8B6F47 0%, #A0826D 100%);
      color: white;
      padding: 1.5rem;
      border-radius: 8px;
      text-align: center;
    }

    .stat-box h3 {
      margin: 0 0 0.5rem 0;
      font-size: 0.9rem;
      opacity: 0.9;
    }

    .stat-box .value {
      font-size: 2rem;
      font-weight: 700;
    }

    .charts-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
      gap: 2rem;
      margin-bottom: 2rem;
    }

    .chart-container {
      background: white;
      padding: 1.5rem;
      border-radius: 8px;
      box-shadow: 0 1px 3px rgba(0,0,0,0.1);
      border-top: 4px solid #8B6F47;
    }

    .chart-container h3 {
      margin: 0 0 1rem 0;
      color: #333;
    }

    .table-container {
      background: white;
      border-radius: 8px;
      box-shadow: 0 1px 3px rgba(0,0,0,0.1);
      overflow: hidden;
    }

    .table-container h3 {
      padding: 1.5rem 1.5rem 0.5rem 1.5rem;
      margin: 0;
      color: #333;
    }

    table {
      width: 100%;
      border-collapse: collapse;
      padding: 1.5rem;
    }

    table th {
      background: #f5f5f5;
      padding: 0.75rem;
      text-align: left;
      font-weight: 600;
      border-bottom: 2px solid #ddd;
    }

    table td {
      padding: 0.75rem;
      border-bottom: 1px solid #eee;
    }

    table tr:hover {
      background: #f9f9f9;
    }
  </style>
</head>
<body class="has-sidebar">
  <?php include __DIR__ . '/../includes/admin_nav.php'; ?>

  <div class="container">
    <div class="reports-header">
      <h1>📈 Business Reports</h1>
    </div>

    <!-- Filters -->
    <div class="filter-bar">
      <form method="GET" class="filter-form" style="display: flex; gap: 1rem; flex-wrap: wrap; align-items: flex-end; flex: 1;">
        <div class="filter-group">
          <label>From Date</label>
          <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>">
        </div>
        <div class="filter-group">
          <label>To Date</label>
          <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>">
        </div>
        <button type="submit" class="btn-apply">🔄 Apply Filter</button>
      </form>

      <div class="export-buttons">
        <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv', 'export_type' => 'daily'])) ?>" class="btn-export">📊 Daily</a>
        <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv', 'export_type' => 'orders'])) ?>" class="btn-export">📦 Orders</a>
        <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv', 'export_type' => 'customers'])) ?>" class="btn-export">👥 Customers</a>
        <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv', 'export_type' => 'products'])) ?>" class="btn-export">🍕 Products</a>
      </div>
    </div>

    <!-- Key Stats -->
    <div class="stats-grid">
      <div class="stat-box">
        <h3>Total Orders</h3>
        <div class="value"><?= (int)($overall['total_orders'] ?? 0) ?></div>
      </div>
      <div class="stat-box">
        <h3>Total Revenue</h3>
        <div class="value"><?= format_price($overall['total_revenue'] ?? 0) ?></div>
      </div>
      <div class="stat-box">
        <h3>Customers</h3>
        <div class="value"><?= (int)($overall['total_customers'] ?? 0) ?></div>
      </div>
      <div class="stat-box">
        <h3>Avg Order Value</h3>
        <div class="value"><?= format_price($overall['avg_order_value'] ?? 0) ?></div>
      </div>
    </div>

    <!-- Charts -->
    <div class="charts-grid">
      <!-- Daily Revenue Chart -->
      <div class="chart-container">
        <h3>📈 Daily Revenue</h3>
        <canvas id="dailyRevenueChart"></canvas>
      </div>

      <!-- Category Breakdown -->
      <div class="chart-container">
        <h3>🍕 Category Breakdown</h3>
        <canvas id="categoryChart"></canvas>
      </div>
    </div>

    <!-- Tables -->
    <div class="table-container">
      <h3>🏆 Top Products</h3>
      <table>
        <tr>
          <th>Product</th>
          <th>Qty Sold</th>
          <th>Revenue</th>
        </tr>
        <?php foreach ($top_products as $p): ?>
        <tr>
          <td><?= htmlspecialchars($p['name']) ?></td>
          <td><?= (int)$p['qty'] ?></td>
          <td><?= format_price($p['revenue']) ?></td>
        </tr>
        <?php endforeach; ?>
      </table>
    </div>

    <div class="table-container" style="margin-top: 2rem;">
      <h3>👥 Top Customers</h3>
      <table>
        <tr>
          <th>Customer</th>
          <th>Orders</th>
          <th>Total Spent</th>
        </tr>
        <?php foreach ($top_customers as $c): ?>
        <tr>
          <td><?= htmlspecialchars($c['username']) ?></td>
          <td><?= (int)$c['orders'] ?></td>
          <td><?= format_price($c['spent']) ?></td>
        </tr>
        <?php endforeach; ?>
      </table>
    </div>

    <p style="margin-top: 2rem;"><a href="dashboard.php">← Back to Dashboard</a></p>
  </div>

  <script>
    // Daily Revenue Chart
    const dailyData = <?php
      $labels = [];
      $revenues = [];
      foreach ($daily_data as $d) {
        $labels[] = date('M d', strtotime($d['date']));
        $revenues[] = (float)$d['revenue'];
      }
      echo json_encode(['labels' => $labels, 'data' => $revenues]);
    ?>;

    const dailyCtx = document.getElementById('dailyRevenueChart').getContext('2d');
    new Chart(dailyCtx, {
      type: 'line',
      data: {
        labels: dailyData.labels,
        datasets: [{
          label: 'Revenue (₱)',
          data: dailyData.data,
          borderColor: '#8B6F47',
          backgroundColor: 'rgba(139, 111, 71, 0.1)',
          borderWidth: 2,
          fill: true,
          tension: 0.4,
          pointBackgroundColor: '#8B6F47',
          pointBorderColor: '#fff',
          pointRadius: 4
        }]
      },
      options: {
        responsive: true,
        plugins: {
          legend: { display: true }
        },
        scales: {
          y: { beginAtZero: true }
        }
      }
    });

    // Category Chart
    const categoryData = <?php
      $cat_labels = [];
      $cat_values = [];
      foreach ($categories as $c) {
        $cat_labels[] = $c['category'] ?? 'Uncategorized';
        $cat_values[] = (float)$c['revenue'];
      }
      echo json_encode(['labels' => $cat_labels, 'data' => $cat_values]);
    ?>;

    const colors = ['#8B6F47', '#A0826D', '#D4A574', '#C99965', '#B58856'];
    const categoryCtx = document.getElementById('categoryChart').getContext('2d');
    new Chart(categoryCtx, {
      type: 'doughnut',
      data: {
        labels: categoryData.labels,
        datasets: [{
          data: categoryData.data,
          backgroundColor: colors.slice(0, categoryData.labels.length),
          borderColor: '#fff',
          borderWidth: 2
        }]
      },
      options: {
        responsive: true,
        plugins: {
          legend: { position: 'bottom' }
        }
      }
    });
  </script>
</body>
</html>
