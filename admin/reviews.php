<?php
include('../config.php');
require_admin();
// Handle approve/delete actions (Approve or Delete a review)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
  if (!verify_csrf()) {
    $error = 'Invalid CSRF token.';
  } else {
    $action = $_POST['action'] ?? '';
    $review_id = intval($_POST['review_id'] ?? 0);

    if ($review_id > 0) {
      if ($action === 'approve') {
        if (approve_review($review_id)) {
          log_action($_SESSION['userid'], 'APPROVE_REVIEW', "Review #$review_id");
          $_SESSION['message'] = "✅ Review approved.";
        } else {
          $error = "Failed to approve review.";
        }
      } elseif ($action === 'delete') {
        if (delete_review($review_id)) {
          log_action($_SESSION['userid'], 'DELETE_REVIEW', "Review #$review_id");
          $_SESSION['message'] = "✅ Review deleted.";
        } else {
          $error = "Failed to delete review.";
        }
      }
    }
  }

  // Redirect to avoid re-submission and show session message
  header('Location: reviews.php');
  exit();
}

// Move any flash message from session into $message for alert include
if (!empty($_SESSION['message'])) { $message = $_SESSION['message']; unset($_SESSION['message']); }

// Get statistics
$stats_res = safe_query("SELECT COUNT(*) as total_reviews, SUM(CASE WHEN is_approved = FALSE THEN 1 ELSE 0 END) as pending_reviews, AVG(rating) as avg_rating FROM reviews");
$stats = $stats_res ? $stats_res->fetch_assoc() : ['total_reviews'=>0, 'pending_reviews'=>0, 'avg_rating'=>0];

// Get all reviews with pagination
$page = (int)($_GET['page'] ?? 1);
$limit = 20;
$offset = ($page - 1) * $limit;
$filter = $_GET['filter'] ?? 'all';

$where_clause = '';
if ($filter === 'pending') {
  $where_clause = "WHERE is_approved = FALSE";
} elseif ($filter === 'approved') {
  $where_clause = "WHERE is_approved = TRUE";
}

$total_res = safe_query("SELECT COUNT(*) as total FROM reviews $where_clause");
$total_count = $total_res ? ($total_res->fetch_assoc()['total'] ?? 0) : 0;
$total_pages = ceil($total_count / $limit);

$query = "SELECT r.*, u.username, u.full_name, m.name as menu_item_name FROM reviews r JOIN users u ON r.user_id = u.id JOIN menu_items m ON r.menu_item_id = m.id $where_clause ORDER BY r.created_at DESC LIMIT ? OFFSET ?";
$stmt = safe_prepare($query);
$reviews = [];
if ($stmt) {
  $stmt->bind_param("ii", $limit, $offset);
  if ($stmt->execute()) {
    $reviews = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
  }
  $stmt->close();
}

function star_rating($rating) {
  $stars = '';
  for ($i = 0; $i < 5; $i++) {
    $stars .= $i < $rating ? '★' : '☆';
  }
  return $stars;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Review Management - Admin</title>
  <link rel="stylesheet" href="../assets/style.css">
  <style>
    .reviews-container {
      display: grid;
      grid-template-columns: 1fr;
      gap: 20px;
    }

    .stats-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 15px;
      margin-bottom: 30px;
    }

    .stat-card {
      background: linear-gradient(135deg, #8B6F47 0%, #A0826D 100%);
      color: white;
      padding: 20px;
      border-radius: 10px;
      box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
      text-align: center;
    }

    .stat-card h3 {
      font-size: 14px;
      margin: 0 0 10px 0;
      opacity: 0.9;
    }

    .stat-card .number {
      font-size: 32px;
      font-weight: bold;
      margin: 0;
    }

    .filter-buttons {
      display: flex;
      gap: 10px;
      margin-bottom: 20px;
      flex-wrap: wrap;
    }

    .filter-btn {
      padding: 8px 15px;
      background: white;
      border: 2px solid #8B6F47;
      color: #8B6F47;
      border-radius: 5px;
      cursor: pointer;
      font-size: 14px;
      font-weight: 600;
      transition: all 0.3s;
    }

    .filter-btn:hover, .filter-btn.active {
      background: #8B6F47;
      color: white;
    }

    .review-card {
      background: white;
      border-left: 4px solid #8B6F47;
      padding: 20px;
      border-radius: 8px;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
      transition: all 0.3s;
    }

    .review-card:hover {
      box-shadow: 0 4px 15px rgba(0, 0, 0, 0.15);
    }

    .review-header {
      display: flex;
      justify-content: space-between;
      align-items: start;
      gap: 15px;
      margin-bottom: 10px;
      flex-wrap: wrap;
    }

    .review-meta {
      flex: 1;
    }

    .reviewer-name {
      font-weight: 600;
      color: #333;
      margin-bottom: 5px;
    }

    .menu-item {
      color: #8B6F47;
      font-size: 14px;
      font-weight: 500;
    }

    .rating-stars {
      font-size: 20px;
      color: #FFD700;
      letter-spacing: 2px;
      margin-bottom: 10px;
    }

    .review-text {
      color: #666;
      line-height: 1.5;
      margin: 12px 0;
      font-style: italic;
      padding: 10px;
      background: #f9f9f9;
      border-radius: 5px;
    }

    .review-date {
      font-size: 12px;
      color: #999;
      margin-top: 10px;
    }

    .status-badge {
      display: inline-block;
      padding: 5px 12px;
      border-radius: 20px;
      font-size: 12px;
      font-weight: 600;
      margin-bottom: 10px;
    }

    .status-pending {
      background: #FFE5CC;
      color: #C67C4E;
    }

    .status-approved {
      background: #D4EDDA;
      color: #155724;
    }

    .review-actions {
      display: flex;
      gap: 10px;
      margin-top: 15px;
      flex-wrap: wrap;
    }

    .btn-approve, .btn-delete {
      padding: 8px 15px;
      border: none;
      border-radius: 5px;
      cursor: pointer;
      font-size: 13px;
      font-weight: 600;
      transition: all 0.3s;
    }

    .btn-approve {
      background: #28a745;
      color: white;
    }

    .btn-approve:hover {
      background: #218838;
      transform: translateY(-2px);
    }

    .btn-delete {
      background: #dc3545;
      color: white;
    }

    .btn-delete:hover {
      background: #c82333;
      transform: translateY(-2px);
    }

    .pagination {
      display: flex;
      justify-content: center;
      gap: 8px;
      margin-top: 30px;
    }

    .page-link {
      padding: 8px 12px;
      border: 1px solid #8B6F47;
      color: #8B6F47;
      text-decoration: none;
      border-radius: 5px;
      transition: all 0.3s;
    }

    .page-link:hover {
      background: #8B6F47;
      color: white;
    }

    .page-link.active {
      background: #8B6F47;
      color: white;
    }

    .empty-state {
      text-align: center;
      padding: 40px 20px;
      color: #999;
    }

    .empty-state p {
      font-size: 16px;
      margin: 0;
    }
  </style>
</head>
<body class="has-sidebar">
  <nav>
    <a href="dashboard.php">📊 Dashboard</a>
    <a href="menu.php">📋 Menu</a>
    <a href="orders.php">📦 Orders</a>
    <a href="inventory.php">📦 Inventory</a>
    <a href="reports.php">📈 Reports</a>
    <a href="audit_log.php">📋 Audit Log</a>
    <a href="coupons.php">🎟️ Coupons</a>
    <a href="users.php">👥 Users</a>
    <a href="reviews.php" style="font-weight: bold;">⭐ Reviews</a>
    <a href="settings.php">⚙️ Settings</a>
    <a href="reconcile_orders.php">🔧 Reconcile</a>
    <a href="../logout.php">🚪 Logout</a>
  </nav>

  <div class="container">
    <h2>📋 Review Management</h2>

      <?php include __DIR__ . '/../includes/alert.php'; ?>

      <div class="stats-grid">
        <div class="stat-card">
          <h3>Total Reviews</h3>
          <p class="number"><?php echo $stats['total_reviews']; ?></p>
        </div>
        <div class="stat-card">
          <h3>Pending Approval</h3>
          <p class="number" style="color: #FFD700;"><?php echo $stats['pending_reviews']; ?></p>
        </div>
        <div class="stat-card">
          <h3>Average Rating</h3>
          <p class="number"><?php echo number_format($stats['avg_rating'] ?? 0, 1); ?> ⭐</p>
        </div>
      </div>

      <div class="filter-buttons">
        <a href="?filter=all" class="filter-btn <?php echo ($filter === 'all' ? 'active' : ''); ?>">All Reviews</a>
        <a href="?filter=pending" class="filter-btn <?php echo ($filter === 'pending' ? 'active' : ''); ?>">Pending</a>
        <a href="?filter=approved" class="filter-btn <?php echo ($filter === 'approved' ? 'active' : ''); ?>">Approved</a>
      </div>

      <div class="reviews-container">
        <?php if (empty($reviews)): ?>
          <div class="empty-state">
            <p>No reviews found.</p>
          </div>
        <?php else: ?>
          <?php foreach ($reviews as $review): ?>
            <div class="review-card">
              <div class="review-header">
                <div class="review-meta">
                  <div class="reviewer-name">
                    👤 <?php echo htmlspecialchars($review['full_name'] ?? $review['username']); ?>
                  </div>
                  <div class="menu-item">
                    📍 <?php echo htmlspecialchars($review['menu_item_name']); ?>
                  </div>
                </div>
                <div class="status-badge <?php echo $review['is_approved'] ? 'status-approved' : 'status-pending'; ?>">
                  <?php echo $review['is_approved'] ? '✓ Approved' : '⏳ Pending'; ?>
                </div>
              </div>

              <div class="rating-stars"><?php echo star_rating($review['rating']); ?></div>

              <?php if ($review['review_text']): ?>
                <div class="review-text">
                  "<?php echo htmlspecialchars($review['review_text']); ?>"
                </div>
              <?php endif; ?>

              <div class="review-date">
                📅 <?php echo !empty($review['created_at']) ? date('M d, Y at g:i A', strtotime($review['created_at'])) : 'Unknown'; ?>
              </div>

              <div class="review-actions">
                <?php if (!$review['is_approved']): ?>
                  <form method="POST" class="inline">
                    <input type="hidden" name="action" value="approve">
                    <input type="hidden" name="review_id" value="<?php echo $review['id']; ?>">
                    <?php echo csrf_input(); ?>
                    <button type="submit" class="btn-approve">✓ Approve</button>
                  </form>
                <?php endif; ?>

                <form method="POST" class="inline" onsubmit="return confirm('Delete this review?');">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="review_id" value="<?php echo $review['id']; ?>">
                  <?php echo csrf_input(); ?>
                  <button type="submit" class="btn-delete">🗑️ Delete</button>
                </form>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>

      <?php if ($total_pages > 1): ?>
        <div class="pagination">
          <?php for ($i = 1; $i <= $total_pages; $i++): ?>
            <a href="?filter=<?php echo $filter; ?>&page=<?php echo $i; ?>" 
               class="page-link <?php echo ($i === $page ? 'active' : ''); ?>">
              <?php echo $i; ?>
            </a>
          <?php endfor; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <script src="../assets/app.js"></script>
  <script>
    // Store message in session to display on reload
    <?php if ($message ?? ''): ?>
      showNotification('<?php echo htmlspecialchars($message); ?>', 'success');
      <?php unset($_SESSION['message']); ?>
    <?php endif; ?>
  </script>
</body>
</html>
