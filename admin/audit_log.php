<?php
include('../config.php');
require_admin();
// admin nav is included in the HTML body below

// Initialize filter and pagination variables
$action_filter = $_GET['action_filter'] ?? '';
$user_id_filter = (int)($_GET['user_id_filter'] ?? 0);
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$page = (int)($_GET['page'] ?? 1);
$per_page = (int)($_GET['per_page'] ?? 20);
$offset = ($page - 1) * max(1, $per_page); // Prevent negative offset

$where = [];

if (!empty($action_filter)) {
  $db = db();
  if ($db) {
    $where[] = " action LIKE '%" . $db->real_escape_string($action_filter) . "%'";
  } else {
    // Handle DB connection error gracefully
    $where[] = " action LIKE '%" . addslashes($action_filter) . "%'";
  }
}
if ($user_id_filter > 0) {
  $where[] = " user_id = " . intval($user_id_filter);
}
if (!empty($date_from)) {
  $db = db();
  if ($db) {
    $where[] = " DATE(created_at) >= '" . $db->real_escape_string($date_from) . "'";
  } else {
    $where[] = " DATE(created_at) >= '" . addslashes($date_from) . "'";
  }
}
if (!empty($date_to)) {
  $db = db();
  if ($db) {
    $where[] = " DATE(created_at) <= '" . $db->real_escape_string($date_to) . "'";
  } else {
    $where[] = " DATE(created_at) <= '" . addslashes($date_to) . "'";
  }
}

$where_clause = !empty($where) ? ' WHERE ' . implode(' AND ', $where) : '';

// Get total count
$count_sql = "SELECT COUNT(*) as cnt FROM audit_log" . $where_clause;
$count_res = safe_query($count_sql);
$total_logs = ($count_res && method_exists($count_res, 'fetch_assoc')) ? intval($count_res->fetch_assoc()['cnt']) : 0;
$total_pages = $total_logs > 0 ? (int)ceil($total_logs / $per_page) : 1;

// Fetch paginated logs
$logs = [];
$sql = "SELECT al.*, u.username 
        FROM audit_log al 
        LEFT JOIN users u ON al.user_id = u.id
        $where_clause 
        ORDER BY al.created_at DESC 
        LIMIT $offset, $per_page";
$res = safe_query($sql);
if ($res) {
  while ($row = $res->fetch_assoc()) {
    $logs[] = $row;
  }
}

// Handle CSV export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="audit_log_' . date('Y-m-d_His') . '.csv"');
  
  $output = fopen('php://output', 'w');
  fputcsv($output, ['User', 'Action', 'Details', 'Timestamp']);
  
  // Fetch all matching records for export (limit to 10k for safety)
  $export_sql = "SELECT u.username, al.action, al.details, al.created_at 
                 FROM audit_log al 
                 LEFT JOIN users u ON al.user_id = u.id
                 $where_clause 
                 ORDER BY al.created_at DESC 
                 LIMIT 10000";
  $export_res = safe_query($export_sql);
  if ($export_res) {
    while ($row = $export_res->fetch_assoc()) {
      fputcsv($output, [
        $row['username'] ?? 'Unknown',
        $row['action'],
        $row['details'],
        $row['created_at']
      ]);
    }
  }
  fclose($output);
  exit();
}

// Get unique actions for filter dropdown
$actions_sql = "SELECT DISTINCT action FROM audit_log ORDER BY action";
$actions_res = safe_query($actions_sql);
$unique_actions = [];
if ($actions_res && method_exists($actions_res, 'fetch_assoc')) {
  while ($row = $actions_res->fetch_assoc()) {
    $unique_actions[] = $row['action'];
  }
}

// Get users for filter dropdown
$users_sql = "SELECT id, username FROM users ORDER BY username";
$users_res = safe_query($users_sql);
$users = [];
if ($users_res && method_exists($users_res, 'fetch_assoc')) {
  while ($row = $users_res->fetch_assoc()) {
    $users[] = $row;
  }
}
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Audit Log - Mist & Bliss Cafe</title>
  <link rel="stylesheet" href="../assets/style.css">
  <script src="../assets/app.js"></script>
  <style>
    .audit-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 1.5rem;
    }

    .audit-header h1 {
      margin: 0;
    }

    .audit-actions {
      display: flex;
      gap: 0.75rem;
    }

    .audit-actions a {
      padding: 0.6rem 1rem;
      background: #0EA5A4;
      color: white;
      border-radius: 6px;
      text-decoration: none;
      font-weight: 600;
      font-size: 0.9rem;
    }

    .audit-actions a:hover {
      background: #0d8c8a;
    }

    .filter-section {
      background: white;
      padding: 1.5rem;
      border-radius: 8px;
      margin-bottom: 1.5rem;
      box-shadow: 0 1px 3px rgba(0,0,0,0.1);
    }

    .filter-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 1rem;
      margin-bottom: 1rem;
    }

    .filter-group {
      display: flex;
      flex-direction: column;
    }

    .filter-group label {
      font-weight: 600;
      margin-bottom: 0.5rem;
      font-size: 0.95rem;
    }

    .filter-group input,
    .filter-group select {
      padding: 0.6rem;
      border: 1px solid #ddd;
      border-radius: 4px;
      font-size: 0.9rem;
    }

    .filter-actions {
      display: flex;
      gap: 0.5rem;
      flex-wrap: wrap;
    }

    .filter-actions button,
    .filter-actions a {
      padding: 0.6rem 1rem;
      border: none;
      border-radius: 4px;
      cursor: pointer;
      font-weight: 600;
      text-decoration: none;
      display: inline-block;
    }

    .btn-search {
      background: #8B6F47;
      color: white;
    }

    .btn-search:hover {
      background: #6B5436;
    }

    .btn-reset {
      background: #999;
      color: white;
    }

    .btn-reset:hover {
      background: #777;
    }

    .btn-export {
      background: #10B981;
      color: white;
    }

    .btn-export:hover {
      background: #0E9770;
    }

    .log-table {
      width: 100%;
      border-collapse: collapse;
      background: white;
      box-shadow: 0 1px 3px rgba(0,0,0,0.1);
      border-radius: 8px;
      overflow: hidden;
    }

    .log-table th {
      background: #8B6F47;
      color: white;
      padding: 1rem;
      text-align: left;
      font-weight: 700;
    }

    .log-table td {
      padding: 0.75rem 1rem;
      border-bottom: 1px solid #eee;
    }

    .log-table tr:hover {
      background: #f9f9f9;
    }

    .timestamp {
      font-size: 0.85rem;
      color: #666;
      white-space: nowrap;
    }

    .action-badge {
      display: inline-block;
      padding: 0.3rem 0.6rem;
      border-radius: 4px;
      font-size: 0.8rem;
      font-weight: 600;
      background: #E5DDD0;
      color: #333;
    }

    .pagination-info {
      margin-top: 1rem;
      padding-top: 1rem;
      border-top: 1px solid #eee;
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    .pagination-links {
      display: flex;
      gap: 0.5rem;
      flex-wrap: wrap;
    }

    .pagination-links a,
    .pagination-links span {
      padding: 0.4rem 0.75rem;
      border-radius: 4px;
      border: 1px solid #ddd;
      text-decoration: none;
      color: #333;
    }

    .pagination-links a:hover {
      background: #f0f0f0;
    }

    .pagination-links .current {
      background: #8B6F47;
      color: white;
      border-color: #8B6F47;
      font-weight: 600;
    }

    .empty-state {
      text-align: center;
      padding: 3rem 1rem;
      color: #666;
      background: white;
      border-radius: 8px;
    }
  </style>
</head>
<body class="has-sidebar">
  <?php include __DIR__ . '/../includes/admin_nav.php'; ?>
  <nav>
    <a href="dashboard.php">📊 Dashboard</a>
    <a href="menu.php">📋 Menu</a>
    <a href="orders.php">📦 Orders</a>
    <a href="inventory.php">📦 Inventory</a>
    <a href="reports.php">📈 Reports</a>
    <a href="audit_log.php" style="font-weight: bold; border-bottom: 2px solid var(--cafe-tan);">📋 Audit Log</a>
    <a href="coupons.php">🎟️ Coupons</a>
    <a href="users.php">👥 Users</a>
    <a href="reviews.php">⭐ Reviews</a>
    <a href="settings.php">⚙️ Settings</a>
    <a href="reconcile_orders.php">🔧 Reconcile</a>
    <a href="../logout.php">🚪 Logout</a>
  </nav>

  <div class="container">
    <div class="audit-header">
      <h1>📋 Audit Log</h1>
      <div class="audit-actions">
        <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv'])) ?>" class="btn-export">📥 Export CSV</a>
      </div>
    </div>

    <!-- Filters -->
    <div class="filter-section">
      <form method="GET" style="display: contents;">
        <div class="filter-grid">
          <div class="filter-group">
            <label>🔍 Action</label>
            <select name="action">
              <option value="">All Actions</option>
              <?php foreach ($unique_actions as $act): ?>
                <option value="<?= htmlspecialchars($act) ?>" <?= $action_filter === $act ? 'selected' : '' ?>>
                  <?= htmlspecialchars($act) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="filter-group">
            <label>👤 User</label>
            <select name="user_id">
              <option value="">All Users</option>
              <?php foreach ($users as $u): ?>
                <option value="<?= $u['id'] ?>" <?= $user_id_filter === $u['id'] ? 'selected' : '' ?>>
                  <?= htmlspecialchars($u['username']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="filter-group">
            <label>📅 From Date</label>
            <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>">
          </div>

          <div class="filter-group">
            <label>📅 To Date</label>
            <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>">
          </div>
        </div>

        <div class="filter-actions">
          <button type="submit" class="btn-search">🔎 Filter</button>
          <a href="audit_log.php" class="btn-reset">🔄 Reset</a>
        </div>
      </form>
    </div>

    <!-- Results -->
    <?php if (empty($logs)): ?>
      <div class="empty-state">
        <p>No audit log entries found matching your criteria.</p>
      </div>
    <?php else: ?>
      <table class="log-table">
        <tr>
          <th>User</th>
          <th>Action</th>
          <th>Details</th>
          <th>Timestamp</th>
        </tr>
        <?php foreach ($logs as $log): ?>
        <tr>
          <td><?= htmlspecialchars($log['username'] ?? 'System') ?></td>
          <td><span class="action-badge"><?= htmlspecialchars($log['action']) ?></span></td>
          <td style="font-size: 0.9rem; color: #555; max-width: 400px; word-break: break-word;">
            <?= htmlspecialchars(substr($log['details'] ?? '', 0, 200)) ?>
            <?= strlen($log['details'] ?? '') > 200 ? '...' : '' ?>
          </td>
          <td class="timestamp"><?= date('M d, Y H:i:s', strtotime($log['created_at'])) ?></td>
        </tr>
        <?php endforeach; ?>
      </table>

      <!-- Pagination -->
      <?php if ($total_pages > 1): ?>
        <div class="pagination-info">
          <span>Page <?= $page ?> of <?= $total_pages ?> (<?= $total_logs ?> total entries)</span>
          <div class="pagination-links">
            <?php if ($page > 1): ?>
              <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">&laquo; Prev</a>
            <?php endif; ?>

            <?php for ($p = max(1, $page - 2); $p <= min($total_pages, $page + 2); $p++): ?>
              <?php if ($p === $page): ?>
                <span class="current"><?= $p ?></span>
              <?php else: ?>
                <a href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>"><?= $p ?></a>
              <?php endif; ?>
            <?php endfor; ?>

            <?php if ($page < $total_pages): ?>
              <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">Next &raquo;</a>
            <?php endif; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>

    <p style="margin-top: 2rem;"><a href="dashboard.php">← Back to Dashboard</a></p>
  </div>

  <script src="../assets/app.js"></script>
</body>
</html>
