<?php
require_once '../config.php';

$require_customer_call = true;
require_customer();

$user_id = intval($_SESSION['user_id'] ?? $_SESSION['userid'] ?? 0);

// Get all menu items the customer has purchased
$stmt = safe_prepare("
  SELECT DISTINCT m.*, COUNT(r.id) as review_count, AVG(r.rating) as avg_rating
  FROM order_items oi
  JOIN menu_items m ON oi.menu_item_id = m.id
  JOIN orders o ON oi.order_id = o.id
  LEFT JOIN reviews r ON m.id = r.menu_item_id AND r.is_approved = TRUE
  WHERE o.user_id = ? AND (o.status = 'completed' OR o.delivery_status = 'delivered')
  GROUP BY m.id
  ORDER BY m.name ASC
");
$items = [];
if ($stmt) {
  $stmt->bind_param('i', $user_id);
  if ($stmt->execute()) {
    $result = $stmt->get_result();
    if ($result) {
      while ($row = $result->fetch_assoc()) {
        if (is_array($row)) {
          $items[] = $row;
        }
      }
    }
  }
  $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Browse Reviews - Mist & Bliss Cafe</title>
  <link rel="stylesheet" href="../assets/style.css">
  <style>
    .browse-reviews-container {
      max-width: 1000px;
      margin: 0 auto;
      padding: 20px;
    }

    .page-header {
      margin-bottom: 30px;
    }

    .page-header h2 {
      margin: 0 0 10px 0;
      color: #333;
      font-size: 28px;
    }

    .page-header p {
      color: #666;
      margin: 0;
    }

    .items-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
      gap: 20px;
      margin-bottom: 30px;
    }

    .item-card {
      background: white;
      border-radius: 10px;
      overflow: hidden;
      box-shadow: 0 2px 8px rgba(0,0,0,0.1);
      transition: transform 0.3s ease, box-shadow 0.3s ease;
      display: flex;
      flex-direction: column;
    }

    .item-card:hover {
      transform: translateY(-5px);
      box-shadow: 0 4px 16px rgba(0,0,0,0.15);
    }

    .item-image {
      width: 100%;
      height: 200px;
      object-fit: cover;
      background: #e0e0e0;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 48px;
    }

    .item-content {
      padding: 15px;
      flex: 1;
      display: flex;
      flex-direction: column;
    }

    .item-name {
      font-weight: bold;
      color: #333;
      margin: 0 0 8px 0;
      font-size: 16px;
    }

    .item-price {
      color: #8B6F47;
      font-weight: 600;
      margin-bottom: 8px;
    }

    .item-rating {
      display: flex;
      align-items: center;
      gap: 8px;
      margin-bottom: 12px;
      font-size: 14px;
    }

    .stars {
      color: #FFD700;
      font-size: 16px;
      letter-spacing: 2px;
    }

    .rating-count {
      color: #999;
    }

    .item-actions {
      margin-top: auto;
      display: flex;
      gap: 8px;
    }

    .btn-review {
      flex: 1;
      padding: 8px 12px;
      background: #8B6F47;
      color: white;
      border: none;
      border-radius: 6px;
      cursor: pointer;
      text-decoration: none;
      text-align: center;
      font-weight: 600;
      font-size: 14px;
      transition: background 0.3s ease;
    }

    .btn-review:hover {
      background: #6B5436;
    }

    .empty-state {
      text-align: center;
      padding: 60px 20px;
      color: #999;
    }

    .empty-state-icon {
      font-size: 64px;
      margin-bottom: 20px;
    }

    .empty-state h3 {
      color: #666;
      margin-bottom: 10px;
    }
  </style>
</head>
<body>
  <?php include __DIR__ . '/../includes/customer_nav.php'; ?>

  <div class="container browse-reviews-container">
    <div class="page-header">
      <h2>⭐ Leave a Review</h2>
      <p>Share your experience with items you've purchased</p>
    </div>

    <?php if (empty($items) || !is_array($items)): ?>
      <div class="empty-state">
        <div class="empty-state-icon">📦</div>
        <h3>No purchased items yet</h3>
        <p>You haven't completed any orders. <a href="order.php">Place an order</a> to leave reviews!</p>
      </div>
    <?php else: ?>
      <div class="items-grid">
        <?php foreach ((array)$items as $item): ?>
          <?php if (!is_array($item)) continue; ?>
          <div class="item-card">
            <?php
              $card_img = '';
              if (!empty($item['image_thumb_url'])) { $card_img = '/' . ltrim($item['image_thumb_url'], '/'); }
              elseif (!empty($item['image_url'])) { $card_img = '/' . ltrim($item['image_url'], '/'); }
            ?>
            <?php if (!empty($card_img)): ?>
              <img src="<?= htmlspecialchars('../' . ltrim($card_img, '/')) ?>" alt="<?= htmlspecialchars($item['name']) ?>" class="item-image">
            <?php else: ?>
              <div class="item-image">📷</div>
            <?php endif; ?>
            
            <div class="item-content">
              <h3 class="item-name"><?= htmlspecialchars($item['name']) ?></h3>
              <div class="item-price">₱<?= number_format($item['price'], 2) ?></div>
              
              <div class="item-rating">
                <div class="stars">
                  <?php
                    $avg = (int)($item['avg_rating'] ?? 0);
                    for ($i = 0; $i < 5; $i++) {
                      echo $i < $avg ? '★' : '☆';
                    }
                  ?>
                </div>
                <div class="rating-count"><?= $item['review_count'] ?> reviews</div>
              </div>

              <div class="item-actions">
                <a href="reviews.php?item=<?= $item['id'] ?>" class="btn-review">💬 Leave Review</a>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <p class="mt-3"><a href="dashboard2.php">← Back to Dashboard</a></p>
  </div>
</body>
</html>
