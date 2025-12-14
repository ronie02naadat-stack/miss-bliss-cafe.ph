<?php
include('../config.php');
require_admin();
// Handle restock requests from dashboard
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['restock_item'])) {
  if (!verify_csrf()) { $error = 'Invalid CSRF token.'; }
  else {
    $menu_id = intval($_POST['menu_id'] ?? 0);
    $add_qty = max(0, intval($_POST['add_qty'] ?? 0));
    if ($menu_id > 0 && $add_qty > 0) {
      $stmt = safe_prepare("UPDATE menu_items SET stock_quantity = COALESCE(stock_quantity,0) + ? WHERE id = ?");
      if ($stmt) {
        $stmt->bind_param('ii', $add_qty, $menu_id);
        if ($stmt->execute()) {
          log_action($_SESSION['userid'] ?? 0, 'RESTOCK_ITEM', "Menu #$menu_id +$add_qty");
          $_SESSION['message'] = 'Stock updated.';
          header('Location: dashboard.php');
          exit();
        } else {
          $error = 'Failed to update stock.';
        }
        $stmt->close();
      }
    } else {
      $error = 'Invalid restock parameters.';
    }
  }
}
// Get analytics data
// Dates
$today = date('Y-m-d');
$this_month = date('Y-m-01');

// Today's stats
$today_orders = safe_query("SELECT COUNT(*) as count, SUM(total_amount) as revenue FROM orders WHERE DATE(order_time) = '$today'");
$today_data = $today_orders ? $today_orders->fetch_assoc() : ['count' => 0, 'revenue' => 0];

// This month stats
$month_orders = safe_query("SELECT COUNT(*) as count, SUM(total_amount) as revenue FROM orders WHERE DATE(order_time) >= '$this_month'");
$month_data = $month_orders ? $month_orders->fetch_assoc() : ['count' => 0, 'revenue' => 0];

// Top selling items (safe)
$top_items_res = safe_query("SELECT m.name, SUM(oi.quantity) as total_qty, SUM(oi.subtotal) as revenue FROM order_items oi JOIN menu_items m ON oi.menu_item_id = m.id GROUP BY m.id, m.name ORDER BY total_qty DESC LIMIT 5");
$top_items_rows = [];
if ($top_items_res) { while ($r = $top_items_res->fetch_assoc()) $top_items_rows[] = $r; }

// Order status breakdown (safe)
  $status_counts_res = safe_query(
      "SELECT status, COUNT(*) as count
       FROM orders
       WHERE DATE(order_time) = '$today'
       GROUP BY status"
    );
    $status_counts_map = ['pending'=>0,'preparing'=>0,'ready'=>0,'completed'=>0,'cancelled'=>0];
    if ($status_counts_res) { while ($r = $status_counts_res->fetch_assoc()) { $status_counts_map[$r['status']] = (int)$r['count']; } }

    // Weekly revenue (safe)
    $weekly_revenue_res = safe_query(
      "SELECT DATE(order_time) as date, SUM(total_amount) as revenue
       FROM orders
       WHERE order_time >= DATE_SUB(NOW(), INTERVAL 7 DAY)
       GROUP BY DATE(order_time)
       ORDER BY order_time ASC"
    );
    $weekly_revenue_rows = [];
    if ($weekly_revenue_res) { while ($r = $weekly_revenue_res->fetch_assoc()) $weekly_revenue_rows[] = $r; }
    ?>
    <!DOCTYPE html>
    <html>
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <title>Admin Dashboard - Mist & Bliss Cafe</title>
      <link rel="stylesheet" href="../assets/style.css">
      <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
      <script src="../assets/app.js"></script>
      <style>
        .stats-grid {
          display: grid;
          grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
          gap: 1.5rem;
          margin: 2.5rem 0;
        }
        .stat-card {
          background: linear-gradient(135deg, var(--cafe-brown) 0%, var(--cafe-brown-light) 100%);
          color: white;
          padding: 2rem 1.5rem;
          border-radius: 12px;
          box-shadow: var(--shadow-md);
          border: 1px solid rgba(255,255,255,0.1);
          text-align: center;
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
          transform: translateY(-8px);
          box-shadow: var(--shadow-lg);
        }

        .stat-card h3 {
          color: rgba(255,255,255,0.9);
          margin: 0 0 0.75rem 0;
          font-size: 0.9rem;
          text-transform: uppercase;
          letter-spacing: 1px;
          font-weight: 600;
        }
        .stat-card .value {
          font-size: 2.8rem;
          font-weight: 700;
          margin: 0.5rem 0;
          position: relative;
          z-index: 1;
        }
        .stat-card .label {
          font-size: 0.9rem;
          opacity: 0.95;
          margin-top: 0.75rem;
          position: relative;
          z-index: 1;
        }
        .charts-grid {
          display: grid;
          grid-template-columns: repeat(auto-fit, minmax(380px, 1fr));
          gap: 2rem;
          margin: 2.5rem 0;
        }
        .chart-container {
          background: white;
          padding: 2rem;
          border-radius: 12px;
          box-shadow: var(--shadow-md);
          border: 1px solid var(--border-light);
          border-top: 5px solid var(--cafe-tan);
          transition: all 0.3s ease;
        }

        .chart-container:hover {
          box-shadow: var(--shadow-lg);
        }

        .chart-container h3 {
          margin: 0 0 1.5rem 0;
          color: var(--cafe-brown);
          font-size: 1.3rem;
        }
        .top-items table {
          width: 100%;
          margin-top: 1rem;
        }
        .top-items td, .top-items th {
          padding: 1rem 0.75rem;
        }
        @media (max-width: 768px) {
          .charts-grid {
            grid-template-columns: 1fr;
          }
        }
      </style>
    </head>
    <body class="has-sidebar">
      <?php include __DIR__ . '/../includes/admin_nav.php'; ?>

      <div class="container">
        <h1>☕ Admin Dashboard - Mist & Bliss Cafe</h1>

        <?php include __DIR__ . '/../includes/alert.php'; ?>

        <!-- Stats Cards -->
        <div class="stats-grid">
          <div class="stat-card">
            <h3>Today's Orders</h3>
            <div class="value"><?= $today_data['count'] ?? 0 ?></div>
            <div class="label">Revenue: <?= format_price($today_data['revenue'] ?? 0) ?></div>
          </div>

          <div class="stat-card">
            <h3>This Month</h3>
            <div class="value"><?= $month_data['count'] ?? 0 ?></div>
            <div class="label">Revenue: <?= format_price($month_data['revenue'] ?? 0) ?></div>
          </div>

          <div class="stat-card">
            <h3>Total Menu Items</h3>
            <div class="value"><?php $mi_cnt = safe_query("SELECT COUNT(*) as c FROM menu_items"); echo $mi_cnt ? ($mi_cnt->fetch_assoc()['c'] ?? 0) : 0; ?></div>
            <div class="label">Available items</div>
          </div>

          <div class="stat-card">
            <h3>Total Customers</h3>
            <div class="value"><?php $cust_cnt = safe_query("SELECT COUNT(*) as c FROM users WHERE role='customer'"); echo $cust_cnt ? ($cust_cnt->fetch_assoc()['c'] ?? 0) : 0; ?></div>
            <div class="label">Registered customers</div>
          </div>
        </div>
        
        <!-- Recent Reviews (inline summary) -->
        <div class="card mt-1">
          <h2>⭐ Recent Reviews</h2>
          <?php
            $rev_stats_res = safe_query("SELECT COUNT(*) as total_reviews, SUM(CASE WHEN is_approved = FALSE THEN 1 ELSE 0 END) as pending_reviews, AVG(rating) as avg_rating FROM reviews");
            $rev_stats = $rev_stats_res ? $rev_stats_res->fetch_assoc() : ['total_reviews'=>0,'pending_reviews'=>0,'avg_rating'=>0];
            $recent_reviews_res = safe_query("SELECT r.*, u.username, m.name as menu_item_name FROM reviews r JOIN users u ON r.user_id = u.id JOIN menu_items m ON r.menu_item_id = m.id ORDER BY r.created_at DESC LIMIT 5");
            $recent_reviews = [];
            if ($recent_reviews_res) { while ($rr = $recent_reviews_res->fetch_assoc()) $recent_reviews[] = $rr; }
          ?>
          <div class="flex-row gap-1 mb-1 wrap">
            <div class="border-left-warning stat-card-sm">
              <strong>Total</strong>
              <div class="stat-value"><?= (int)$rev_stats['total_reviews'] ?></div>
            </div>
            <div class="border-left-danger stat-card-sm">
              <strong>Pending</strong>
              <div class="stat-value text-danger"><?= (int)$rev_stats['pending_reviews'] ?></div>
            </div>
            <div class="border-left-gold stat-card-sm">
              <strong>Avg Rating</strong>
              <div class="stat-value text-gold"><?= number_format($rev_stats['avg_rating'] ?? 0, 1) ?> ⭐</div>
            </div>
          </div>
          <?php if (empty($recent_reviews)): ?>
            <p class="text-muted">No reviews yet.</p>
          <?php else: ?>
            <ul class="list-reset">
              <?php foreach ($recent_reviews as $rv): ?>
                <li class="li-divider">
                  <strong><?= htmlspecialchars($rv['username']) ?></strong> on <em><?= htmlspecialchars($rv['menu_item_name']) ?></em>
                  <div class="small-muted">"<?= htmlspecialchars(substr($rv['review_text'] ?? '',0,120)) ?>" — <?= (int)$rv['rating'] ?>★ <?= $rv['is_approved'] ? '<span class="text-success">(Approved)</span>' : '<span class="text-danger">(Pending)</span>' ?></div>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
          <p class="mt-1"><a href="reviews.php" class="font-bold text-cafe-brown">Manage Reviews</a></p>
        </div>

        <!-- Charts -->
        <div class="charts-grid">
          <!-- Weekly Revenue Chart -->
          <div class="chart-container">
            <h3>📈 Weekly Revenue</h3>
            <canvas id="weeklyRevenueChart"></canvas>
          </div>

          <!-- Order Status Chart -->
          <div class="chart-container">
            <h3>📊 Today's Order Status</h3>
            <canvas id="statusChart"></canvas>
          </div>

          <!-- Top Selling Items -->
          <div class="chart-container top-items">
            <h3>🏆 Top Selling Items</h3>
            <table>
              <tr class="row-divider">
                <th class="text-left">Item</th>
                <th>Qty</th>
                <th>Revenue</th>
              </tr>
              <?php foreach($top_items_rows as $item): ?>
              <tr>
                <td><?= htmlspecialchars($item['name']) ?></td>
                <td><?= (int)$item['total_qty'] ?></td>
                <td><?= format_price($item['revenue']) ?></td>
              </tr>
              <?php endforeach; ?>
              </table>
          </div>
        </div>

        <!-- Recent Orders -->
        <div class="card">
          <h2>📦 Recent Orders</h2>
          <table>
            <tr>
              <th>Order ID</th>
              <th>Customer</th>
              <th>Items</th>
              <th>Total</th>
              <th>Status</th>
              <th>Time</th>
            </tr>
            <?php
            $recent_res = safe_query(
              "SELECT o.id, u.username, o.total_amount, o.status, o.delivery_status, o.order_time, COUNT(oi.id) as items
               FROM orders o
               JOIN users u ON o.user_id = u.id
               LEFT JOIN order_items oi ON o.id = oi.order_id
               GROUP BY o.id
               ORDER BY o.order_time DESC
               LIMIT 10"
            );
            $recent_rows = [];
            if ($recent_res) { while ($r = $recent_res->fetch_assoc()) $recent_rows[] = $r; }
            foreach($recent_rows as $order):
            ?>
            <tr>
              <td>#<?= $order['id'] ?></td>
              <td><?= htmlspecialchars($order['username']) ?></td>
              <td><?= (int)$order['items'] ?> items</td>
              <td><?= format_price($order['total_amount']) ?></td>
              <td><span class="badge" style="background: <?php 
                $display_status = $order['status'];
                $delivery_status = $order['delivery_status'] ?? 'pending';
                if ($delivery_status === 'delivered') {
                  $display_status = 'completed';
                  echo '#10B981';
                } elseif ($delivery_status === 'failed') {
                  $display_status = 'failed';
                  echo '#EF4444';
                } elseif ($display_status === 'completed') {
                  echo '#10B981';
                } else {
                  echo 'var(--cafe-tan)';
                }
              ?>"><?= htmlspecialchars(ucfirst($display_status)) ?></span></td>
              <td><?= date('M d, H:i', strtotime($order['order_time'])) ?></td>
            </tr>
            <?php endforeach; ?>
          </table>
        </div>
      </div>
      
      <!-- Low-stock alerts -->
      <?php
        // Ensure column exists
        ensure_column('menu_items', 'stock_quantity', 'stock_quantity INT DEFAULT 0');
        $low_stock_res = safe_query("SELECT id, name, stock_quantity, low_stock_alert FROM menu_items WHERE stock_quantity <= low_stock_alert ORDER BY stock_quantity ASC LIMIT 10");
        if ($low_stock_res && $low_stock_res->num_rows > 0):
      ?>
      <div class="card border-left-danger mt-2">
        <h2>⚠️ Low Stock Items</h2>
        <p class="text-muted">The following items are at or below their low-stock threshold. Restock to avoid stockouts.</p>
        <table class="w-full mt-1">
          <tr><th>Item</th><th>Stock</th><th>Threshold</th><th>Action</th></tr>
          <?php while($ls = $low_stock_res->fetch_assoc()): ?>
            <tr>
              <td><?= htmlspecialchars($ls['name']) ?></td>
              <td><?= (int)$ls['stock_quantity'] ?></td>
              <td><?= (int)$ls['low_stock_alert'] ?></td>
              <td>
                <form method="post" class="restock-form">
                  <?= csrf_input() ?>
                  <input type="hidden" name="menu_id" value="<?= (int)$ls['id'] ?>">
                  <input type="number" name="add_qty" min="1" value="5" class="input-number-small">
                  <button type="submit" name="restock_item" class="btn-small btn-teal">Restock</button>
                </form>
              </td>
            </tr>
          <?php endwhile; ?>
        </table>
      </div>
      <?php endif; ?>

      <script>
        // Weekly Revenue Chart
        const weeklyData = <?php
          $data = [];
          $labels = [];
          foreach ($weekly_revenue_rows as $row) {
            $labels[] = date('M d', strtotime($row['date']));
            $data[] = (float)$row['revenue'];
          }
          echo json_encode(['labels' => $labels, 'data' => $data]);
        ?>;

        const weeklyCtx = document.getElementById('weeklyRevenueChart').getContext('2d');
        new Chart(weeklyCtx, {
          type: 'line',
          data: {
            labels: weeklyData.labels,
            datasets: [{
              label: 'Revenue (₱)',
              data: weeklyData.data,
              borderColor: '#6B4423',
              backgroundColor: 'rgba(107, 68, 35, 0.1)',
              borderWidth: 2,
              fill: true,
              tension: 0.4,
              pointBackgroundColor: '#D4A574',
              pointBorderColor: '#6B4423',
              pointRadius: 5,
              pointHoverRadius: 7
            }]
          },
          options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
              legend: { display: true }
            },
            scales: {
              y: {
                beginAtZero: true,
                title: { display: true, text: 'Revenue' }
              }
            }
          }
        });

        // Order Status Chart
        const statusData = <?php
          echo json_encode($status_counts_map);
        ?>;

        const statusCtx = document.getElementById('statusChart').getContext('2d');
        new Chart(statusCtx, {
          type: 'doughnut',
          data: {
            labels: ['Pending', 'Preparing', 'Ready', 'Completed', 'Cancelled'],
            datasets: [{
              data: [statusData.pending, statusData.preparing, statusData.ready, statusData.completed, statusData.cancelled],
              backgroundColor: ['#FFA500', '#FF6B6B', '#4ECDC4', '#10B981', '#999']
            }]
          },
          options: {
            responsive: true,
            plugins: { legend: { position: 'bottom' } }
          }
        });
      </script>
    </body>
    </html>