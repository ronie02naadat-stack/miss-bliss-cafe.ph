<?php
require_once '../config.php';

$require_customer_call = true;
require_customer();

$error = '';
$success = '';

$user_id = intval($_SESSION['user_id'] ?? $_SESSION['userid'] ?? 0);
$menu_item_id = (int)($_GET['item'] ?? 0);

if ($menu_item_id <= 0) {
  header('Location: dashboard2.php');
  exit();
}

// Get menu item
$stmt = safe_prepare("SELECT * FROM menu_items WHERE id = ?");
$menu_item = null;
if ($stmt) {
  $stmt->bind_param("i", $menu_item_id);
  if ($stmt->execute()) {
    $menu_item = $stmt->get_result()->fetch_assoc();
  }
  $stmt->close();
}

if (!$menu_item) {
  header('Location: dashboard2.php');
  exit();
}

// Get user's existing review if any
$user_review = get_user_review($user_id, $menu_item_id);
$avg_rating = get_average_rating($menu_item_id);
$reviews = get_reviews($menu_item_id, true);

// Handle delete review (user may remove their own review)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_review'])) {
  if (!verify_csrf()) {
    $error = 'Invalid CSRF token.';
  } else {
    if ($user_review && isset($user_review['id'])) {
      $did = intval($user_review['id']);
      if (delete_review($did)) {
        log_action($user_id, 'DELETE_REVIEW', "Deleted review #$did for item $menu_item_id");
        $_SESSION['message'] = 'Your review was deleted.';
        header('Location: ' . $_SERVER['PHP_SELF'] . '?item=' . $menu_item_id);
        exit();
      } else {
        $error = 'Failed to delete your review.';
      }
    } else {
      $error = 'No review found to delete.';
    }
  }
}

// Flash message from session (if any)
$message = $_SESSION['message'] ?? '';
if (!empty($_SESSION['message'])) unset($_SESSION['message']);

// Handle review submission (but not delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['delete_review'])) {
  if (!verify_csrf()) {
    $error = 'Invalid CSRF token.';
  } else {
    $rating = (int)($_POST['rating'] ?? 0);
    $review_text = trim($_POST['review_text'] ?? '');

    if ($rating < 1 || $rating > 5) {
      $error = 'Please select a rating between 1 and 5 stars.';
    } else {
      // Ensure the user has purchased this item (only allow reviews from customers who completed an order)
      // Allow review if order status is completed OR delivery_status was delivered
      $pstmt = safe_prepare("SELECT oi.id FROM order_items oi JOIN orders o ON oi.order_id = o.id WHERE o.user_id = ? AND oi.menu_item_id = ? AND (o.status = 'completed' OR o.delivery_status = 'delivered') LIMIT 1");
      $can_review = false;
      if ($pstmt) {
        $pstmt->bind_param('ii', $user_id, $menu_item_id);
        $pstmt->execute();
        $res = $pstmt->get_result();
        $can_review = ($res && $res->num_rows > 0);
        $pstmt->close();
      }

      if (!$can_review) {
        $error = 'You can only review items you have purchased and completed.';
      } else {
        if ($user_review) {
          // Update existing review (keep admin approval status unchanged)
          $stmt = safe_prepare("UPDATE reviews SET rating = ?, review_text = ? WHERE id = ?");
          if ($stmt) {
            $stmt->bind_param("isi", $rating, $review_text, $user_review['id']);
            $stmt->execute();
            $stmt->close();
          }
        } else {
          // Create new review (default is_approved = FALSE)
          add_review($user_id, $menu_item_id, $rating, $review_text);
        }

        $_SESSION['message'] = 'Review submitted successfully! Pending admin approval.';
        header('Location: ' . $_SERVER['PHP_SELF'] . '?item=' . $menu_item_id);
        exit();
      }
    }
  }

  $avg_rating = get_average_rating($menu_item_id);
  $reviews = get_reviews($menu_item_id, true);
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
  <title><?php echo htmlspecialchars($menu_item['name']); ?> - Reviews</title>
  <link rel="stylesheet" href="../assets/style.css">
  <style>
    .review-container {
      max-width: 800px;
      margin: 20px auto;
    }

    .item-header {
      display: flex;
      gap: 20px;
      margin-bottom: 30px;
      background: white;
      padding: 20px;
      border-radius: 10px;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
    }

    .item-image {
      width: 200px;
      height: 200px;
      object-fit: cover;
      border-radius: 10px;
    }

    .item-info h2 {
      margin: 0 0 10px 0;
      color: #333;
    }

    .item-description {
      color: #666;
      font-size: 14px;
      margin-bottom: 15px;
      line-height: 1.5;
    }

    .price-rating {
      display: flex;
      gap: 20px;
      align-items: center;
      margin-bottom: 10px;
    }

    .price {
      font-size: 24px;
      font-weight: bold;
      color: #8B6F47;
    }

    .rating-display {
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .stars {
      font-size: 24px;
      color: #FFD700;
      letter-spacing: 2px;
    }

    .rating-count {
      color: #999;
      font-size: 14px;
    }

    .review-form-section {
      background: linear-gradient(135deg, #8B6F47 0%, #A0826D 100%);
      padding: 25px;
      border-radius: 10px;
      color: white;
      margin-bottom: 30px;
    }

    .form-title {
      font-size: 18px;
      font-weight: bold;
      margin-bottom: 20px;
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .form-group {
      margin-bottom: 15px;
    }

    .form-group label {
      display: block;
      margin-bottom: 8px;
      font-weight: 600;
    }

    .rating-input {
      display: flex;
      gap: 10px;
      font-size: 32px;
      cursor: pointer;
    }

    .star-label {
      cursor: pointer;
      transition: transform 0.2s, text-shadow 0.2s;
      color: rgba(255, 255, 255, 0.6);
    }

    .star-label:hover {
      text-shadow: 0 0 10px rgba(255, 215, 0, 0.5);
      transform: scale(1.1);
    }

    .rating-input input:checked ~ .star-label,
    .star-label input:checked ~ .star-label {
      color: #FFD700;
      text-shadow: 0 0 10px rgba(255, 215, 0, 0.5);
    }

    .rating-input input {
      display: none;
    }

    .star-input-wrapper {
      display: flex;
      gap: 5px;
    }

    .star-checkbox {
      appearance: none;
      background: none;
      border: none;
      font-size: 32px;
      cursor: pointer;
      color: rgba(255, 255, 255, 0.6);
      padding: 0;
    }

    .star-checkbox:hover,
    .star-checkbox:checked {
      color: #FFD700;
    }

    textarea {
      width: 100%;
      min-height: 100px;
      padding: 12px;
      border: none;
      border-radius: 5px;
      font-family: inherit;
      font-size: 14px;
      resize: vertical;
    }

    .btn-submit {
      background: white;
      color: #8B6F47;
      padding: 12px 25px;
      border: none;
      border-radius: 5px;
      font-weight: 600;
      cursor: pointer;
      font-size: 16px;
      transition: all 0.3s;
    }

    .btn-submit:hover {
      transform: translateY(-2px);
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
    }

    .reviews-section {
      margin-top: 30px;
    }

    .reviews-title {
      font-size: 20px;
      font-weight: bold;
      margin-bottom: 20px;
      color: #333;
    }

    .review-item {
      background: white;
      padding: 20px;
      border-radius: 8px;
      border-left: 4px solid #8B6F47;
      margin-bottom: 15px;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
    }

    .review-header {
      display: flex;
      justify-content: space-between;
      align-items: start;
      margin-bottom: 10px;
    }

    .reviewer-name {
      font-weight: 600;
      color: #333;
    }

    .review-date {
      font-size: 12px;
      color: #999;
    }

    .review-stars {
      font-size: 20px;
      color: #FFD700;
      letter-spacing: 2px;
      margin-bottom: 10px;
    }

    .review-text {
      color: #666;
      line-height: 1.6;
      font-style: italic;
    }

    .empty-state {
      text-align: center;
      padding: 40px;
      color: #999;
      background: #f9f9f9;
      border-radius: 8px;
    }

    /* Alerts are handled via shared alert styles in assets/style.css */

    .back-link {
      display: inline-block;
      margin-bottom: 20px;
      color: #8B6F47;
      text-decoration: none;
      font-weight: 600;
    }

    .back-link:hover {
      text-decoration: underline;
    }
  </style>
</head>
<body>
  <div class="container">
    <header>
      <div class="logo">
        <h1>☕ Mist & Bliss Café</h1>
      </div>
      <?php include __DIR__ . '/../includes/customer_nav.php'; ?>
    </header>

    <div class="content review-container">
      <a href="dashboard2.php" class="back-link">← Back to Menu</a>

      <div class="item-header">
        <?php
          $item_img = '';
          if (!empty($menu_item['image_thumb_url'])) { $item_img = '/' . ltrim($menu_item['image_thumb_url'], '/'); }
          elseif (!empty($menu_item['image_url'])) { $item_img = '/' . ltrim($menu_item['image_url'], '/'); }
        ?>
        <?php if (!empty($item_img)): ?>
          <img src="<?php echo htmlspecialchars('../' . ltrim($item_img, '/')); ?>" alt="<?php echo htmlspecialchars($menu_item['name']); ?>" class="item-image">
        <?php else: ?>
          <div class="item-image review-placeholder">
            <span class="placeholder-icon">📷</span>
          </div>
        <?php endif; ?>

        <div class="item-info">
          <h2><?php echo htmlspecialchars($menu_item['name']); ?></h2>
          <p class="item-description"><?php echo htmlspecialchars($menu_item['description'] ?? ''); ?></p>

          <div class="price-rating">
            <div class="price">₱<?php echo number_format($menu_item['price'], 2); ?></div>
            <div class="rating-display">
              <div class="stars"><?php echo star_rating((int)$avg_rating['avg_rating']); ?></div>
              <div class="rating-count"><?php echo $avg_rating['total_reviews']; ?> reviews</div>
            </div>
          </div>
        </div>
      </div>

      <?php include __DIR__ . '/../includes/alert.php'; ?>

      <div class="review-form-section">
        <div class="form-title">
          ⭐ <?php echo $user_review ? 'Update Your Review' : 'Share Your Experience'; ?>
        </div>

        <form method="POST">
          <?= csrf_input() ?>
          <div class="form-group">
            <label>Rating</label>
            <div class="star-input-wrapper" id="ratingStars">
              <?php for ($i = 1; $i <= 5; $i++): ?>
                <input type="radio" id="star<?php echo $i; ?>" name="rating" value="<?php echo $i; ?>" 
                       <?php echo (($user_review['rating'] ?? 0) == $i ? 'checked' : ''); ?>>
                <label for="star<?php echo $i; ?>" class="star-checkbox">★</label>
              <?php endfor; ?>
            </div>
          </div>

          <div class="form-group">
            <label for="review_text">Your Review (Optional)</label>
            <textarea name="review_text" id="review_text" placeholder="Share what you loved about this item..."><?php echo htmlspecialchars($user_review['review_text'] ?? ''); ?></textarea>
          </div>

          <button type="submit" class="btn-submit">
            <?php echo $user_review ? '✏️ Update Review' : '📤 Submit Review'; ?>
          </button>
          <?php if ($user_review): ?>
            <button type="submit" name="delete_review" class="btn-danger ml-2">🗑️ Delete My Review</button>
          <?php endif; ?>
        </form>
      </div>

      <div class="reviews-section">
        <h3 class="reviews-title">📝 Customer Reviews</h3>

        <?php if (empty($reviews)): ?>
          <div class="empty-state">
            <p>No reviews yet. Be the first to review!</p>
          </div>
        <?php else: ?>
          <?php foreach ($reviews as $review): ?>
            <div class="review-item">
              <div class="review-header">
                <div class="reviewer-name">👤 <?php echo htmlspecialchars($review['full_name'] ?? $review['username']); ?></div>
                <div class="review-date"><?php echo !empty($review['created_at']) ? date('M d, Y', strtotime($review['created_at'])) : 'Unknown'; ?></div>
              </div>
              <div class="review-stars"><?php echo star_rating($review['rating']); ?></div>
              <div class="review-text">"<?php echo htmlspecialchars($review['review_text']); ?>"</div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <script src="../assets/app.js"></script>
  <script>
    // Star rating interaction: clicking label checks the radio input and updates visuals.
    (function() {
      const starLabels = Array.from(document.querySelectorAll('.star-checkbox'));
      const starInputs = Array.from(document.querySelectorAll('input[name="rating"]'));

      function updateColors(selectedIndex) {
        starLabels.forEach((label, idx) => {
          label.style.color = (idx <= selectedIndex) ? '#FFD700' : '';
        });
      }

      // Initialize display based on checked radio
      let initIndex = starInputs.findIndex(inp => inp.checked);
      if (initIndex === -1) initIndex = -1;
      updateColors(initIndex);

      // Clicking a label should check the corresponding radio and update visuals
      starLabels.forEach((label, idx) => {
        label.addEventListener('click', (e) => {
          const forId = label.getAttribute('for');
          if (!forId) return;
          const inp = document.getElementById(forId);
          if (inp) inp.checked = true;
          updateColors(idx);
        });
      });

      // Keyboard shortcuts: keys 1-5 set the rating
      document.addEventListener('keydown', (e) => {
        if (e.target && (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA')) return; // ignore while typing
        if (/^[1-5]$/.test(e.key)) {
          const val = parseInt(e.key, 10);
          // inputs were rendered from 5 down to 1; find the index matching value
          const idx = starInputs.findIndex(inp => parseInt(inp.value, 10) === val);
          if (idx !== -1) {
            starInputs[idx].checked = true;
            updateColors(idx);
          }
        }
      });
    })();
  </script>
</body>
</html>
