<?php
include('../config.php');
require_customer();

$error = '';
$success = '';

// Get available menu items (include stock quantity; default to 0)
$menu = safe_query("SELECT *, COALESCE(stock_quantity,0) as stock_quantity FROM menu_items WHERE is_available = TRUE ORDER BY category, name");

// Ensure customer profile has required information
$current_user = get_user_by_id($_SESSION['userid']);
$required_ok = true;
$required_fields = ['full_name', 'address', 'phone'];
foreach ($required_fields as $f) {
  if (empty(trim($current_user[$f] ?? ''))) { $required_ok = false; break; }
}

if (isset($_POST['place_order'])) {
  if (!verify_csrf()) {
    $error = 'Invalid CSRF token.';
  } elseif (!$required_ok) {
    $error = 'Please complete your profile (name, address, phone) before placing an order.';
  } else {
  $has_items = false;
  $total_amount = 0;
  $items = [];
  
  // Validate and collect order items
  foreach($_POST['qty'] ?? [] as $item_id => $qty) {
    $qty = intval($qty);
    if ($qty > 0) {
      $has_items = true;
      $item_res = safe_query("SELECT * FROM menu_items WHERE id = " . intval($item_id));
      $item_data = $item_res ? $item_res->fetch_assoc() : null;
      if ($item_data) {
        $subtotal = $item_data['price'] * $qty;
        $total_amount += $subtotal;
        $items[] = ['id' => $item_id, 'qty' => $qty, 'price' => $item_data['price'], 'subtotal' => $subtotal];
      }
    }
  }
  
  if ($has_items) {
      // Create order inside transaction for atomicity
    $c = db();
    if (!$c) { $error = 'Database unavailable'; }
    else { $c->begin_transaction(); }
    try {
        // Server-side stock validation with row-level locking to prevent oversell
        // Requires InnoDB and works inside the transaction begun above
        $c = db();
        if (!$c) throw new Exception('Database unavailable during stock check');
        foreach ($items as $it) {
          $sql = "SELECT id, name, COALESCE(stock_quantity,0) as stock_quantity, is_available FROM menu_items WHERE id = " . intval($it['id']) . " FOR UPDATE";
          $check = $c->query($sql);
          $row = $check ? $check->fetch_assoc() : null;
          $available = intval($row['stock_quantity'] ?? 0);
          $iname = $row['name'] ?? ('#' . intval($it['id']));
          $is_avail = ($row['is_available'] ?? 0) ? true : false;
          if (!$is_avail) {
            throw new Exception("Item '" . $iname . "' is currently unavailable.", 410);
          }
          if ($it['qty'] > $available) {
            // throw with specific code so we can present a friendly message
            throw new Exception("Insufficient stock for '" . $iname . "'. Available: " . $available . ", requested: " . intval($it['qty']), 409);
          }
        }

      $stmt = safe_prepare("INSERT INTO orders (user_id, status, total_amount) VALUES (?, ?, ?)");
      if (!$stmt) throw new Exception('Prepare failed');
      $status = 'pending';
      if (!$stmt->bind_param("isd", $_SESSION['userid'], $status, $total_amount)) throw new Exception('Bind failed: ' . $stmt->error);
      if (!$stmt->execute()) throw new Exception('Execute failed: ' . $stmt->error);

      $c = db();
      $order_id = $c ? $c->insert_id : 0;
      $stmt->close();

      $stmtItems = safe_prepare("INSERT INTO order_items (order_id, menu_item_id, quantity, unit_price, subtotal) VALUES (?, ?, ?, ?, ?)");
      if (!$stmtItems) throw new Exception('Prepare failed');
      foreach($items as $item) {
        if (!$stmtItems->bind_param("iiidd", $order_id, $item['id'], $item['qty'], $item['price'], $item['subtotal'])) throw new Exception('Bind failed: ' . $stmtItems->error);
        if (!$stmtItems->execute()) throw new Exception('Execute failed: ' . $stmtItems->error);
      }
      $stmtItems->close();

      // Decrement stock atomically for each item (protect against oversell)
      $decStmt = safe_prepare("UPDATE menu_items SET stock_quantity = GREATEST(0, COALESCE(stock_quantity,0) - ?) WHERE id = ?");
      if (!$decStmt) throw new Exception('Prepare failed for stock decrement');
      foreach ($items as $it) {
        if (!$decStmt->bind_param('ii', $it['qty'], $it['id'])) throw new Exception('Bind failed for decrement: ' . $decStmt->error);
        if (!$decStmt->execute()) throw new Exception('Failed to decrement stock for item ' . intval($it['id']) . ': ' . $decStmt->error);
        // Log inventory adjustment
        log_action($_SESSION['userid'], 'DECREMENT_STOCK', "Menu #" . intval($it['id']) . " - qty " . intval($it['qty']) . " (order #$order_id)");
      }
      $decStmt->close();

      // If any items have reached zero stock, mark them unavailable
      $ids = array_map(function($i){ return intval($i['id']); }, $items);
      if (!empty($ids)) {
        $ids_list = implode(',', $ids);
        safe_query("UPDATE menu_items SET is_available = FALSE WHERE id IN ($ids_list) AND COALESCE(stock_quantity,0) <= 0");
      }

      if ($c) $c->commit();

      log_action($_SESSION['userid'], 'PLACE_ORDER', "Order #$order_id - Amount: " . format_price($total_amount));
      
      // Send order confirmation email
      send_order_confirmation($_SESSION['userid'], $order_id);
      header("Location: myorders.php?success=1");
      exit();
    } catch (Exception $e) {
      if (isset($c) && $c) $c->rollback();
      // Friendly messaging for stock issues
      if ($e->getCode() === 409) {
        $error = htmlspecialchars($e->getMessage());
      } else {
        $error = "Failed to place order: " . htmlspecialchars($e->getMessage());
      }
    }
  }
}
}
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Place Order - Mist & Bliss Cafe</title>
  <link rel="stylesheet" href="../assets/style.css">
  <script src="../assets/app.js"></script>
  <style>
    .menu-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
      gap: 1.5rem;
      margin: 2rem 0;
    }
    .menu-item-card {
      background: white;
      border-radius: 8px;
      padding: 1.5rem;
      box-shadow: var(--shadow-soft);
      border-top: 4px solid var(--cafe-tan);
      transition: all 0.3s ease;
      display: flex;
      flex-direction: column;
    }
    .menu-item-card:hover {
      transform: translateY(-4px);
      box-shadow: var(--shadow-medium);
    }
    .menu-item-card h3 {
      margin: 0 0 0.5rem 0;
      color: var(--cafe-brown);
    }
    .menu-item-card .category {
      background: var(--cafe-tan);
      color: white;
      padding: 0.2rem 0.6rem;
      border-radius: 20px;
      font-size: 0.75rem;
      display: inline-block;
      margin-bottom: 0.5rem;
    }
    .menu-item-card .description {
      color: var(--text-secondary);
      font-size: 0.9rem;
      margin: 0.5rem 0;
      flex-grow: 1;
    }
    .menu-item-card .price {
      font-size: 1.4rem;
      color: var(--accent-warm);
      font-weight: bold;
      margin: 0.5rem 0;
    }
    .qty-input {
      display: flex;
      gap: 0.5rem;
      margin-top: 1rem;
    }
    .qty-input input {
      width: 80px;
      padding: 0.5rem;
    }
    .order-summary {
      position: sticky;
      top: 80px;
      background: var(--cafe-brown);
      color: white;
      padding: 1.5rem;
      border-radius: 8px;
      margin-bottom: 2rem;
    }
    .order-summary h3 {
      color: white;
      margin-top: 0;
    }
    .summary-item {
      display: flex;
      justify-content: space-between;
      padding: 0.5rem 0;
      border-bottom: 1px solid rgba(255,255,255,0.2);
    }
    .total {
      font-size: 1.5rem;
      font-weight: bold;
      margin-top: 1rem;
      display: flex;
      justify-content: space-between;
    }
    @media (max-width: 768px) {
      .menu-grid {
        grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
      }
    }
  </style>
</head>
<body>
  <?php include __DIR__ . '/../includes/customer_nav.php'; ?>

  <div class="container">
    <h1>☕ Place Your Order</h1>

    <?php if (!empty($error)): ?>
      <div class="alert alert-error">✗ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if (!empty($success)): ?>
      <div class="alert alert-success">✓ <?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <form method="post" id="orderForm">
      <?= csrf_input() ?>
      <div class="order-layout">
        <!-- Menu Items -->
        <div>
          <div class="menu-grid" id="menuGrid">
            <?php while($item = $menu->fetch_assoc()): ?>
            <div class="menu-item-card">
              <span class="category">
                <?php
                  $icons = ['coffee' => '☕', 'tea' => '🍵', 'pastry' => '🥐', 'sandwich' => '🥪', 'dessert' => '🍰', 'drink' => '🥤'];
                  echo ($icons[$item['category']] ?? '🍽️') . ' ' . ucfirst($item['category']);
                ?>
              </span>
              <?php
                $img = '';
                if (!empty($item['image_thumb_url'])) {
                  $img = '../' . ltrim($item['image_thumb_url'], '/');
                } elseif (!empty($item['image_url'])) {
                  $img = '../' . ltrim($item['image_url'], '/');
                }
              ?>
              <?php if (!empty($img)): ?>
                <div class="img-cover-sm">
                  <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($item['name']) ?>" class="img-cover">
                </div>
              <?php endif; ?>
              <h3><?= htmlspecialchars($item['name']) ?></h3>
              <p class="description"><?= htmlspecialchars(substr($item['description'] ?? '', 0, 80)) ?></p>
              
              <?php 
                $avg_rating = get_average_rating($item['id']);
                if ($avg_rating['total_reviews'] > 0):
              ?>
              <div class="mb-1">
                <a href="reviews.php?item=<?= $item['id'] ?>" class="rating-link">
                  <?php 
                    $stars = '';
                    for ($i = 0; $i < 5; $i++) {
                      $stars .= $i < $avg_rating['avg_rating'] ? '★' : '☆';
                    }
                    echo $stars;
                  ?>
                  <span class="muted">(<?= $avg_rating['total_reviews']; ?> reviews)</span>
                </a>
              </div>
              <?php endif; ?>
              
              <div class="price"><?= format_price($item['price']) ?></div>
              <?php if (intval($item['stock_quantity']) <= 0): ?>
                <div class="out-of-stock">🚫 Out of stock</div>
                <div class="qty-input">
                  <label class="label-inline">Qty:</label>
                  <input type="number" name="qty[<?= $item['id'] ?>]" class="qty-field" value="0" min="0" max="0" data-price="<?= $item['price'] ?>" data-name="<?= htmlspecialchars($item['name']) ?>" disabled>
                </div>
              <?php else: ?>
                <div class="qty-input">
                  <label class="label-inline">Qty:</label>
                  <input type="number" name="qty[<?= $item['id'] ?>]" class="qty-field" value="0" min="0" max="<?= intval($item['stock_quantity']) ?>" data-price="<?= $item['price'] ?>" data-name="<?= htmlspecialchars($item['name']) ?>">
                </div>
                <div class="muted mt-1">In stock: <?= intval($item['stock_quantity']) ?></div>
              <?php endif; ?>
              <a href="reviews.php?item=<?= $item['id'] ?>" class="btn-cta secondary mt-1">📝 View/Add Review</a>
            </div>
            <?php endwhile; ?>
          </div>

          <?php if(!$menu || $menu->num_rows === 0): ?>
            <div class="card-center full-span p-6">
              <p class="muted lead">No items available. Please check back later!</p>
            </div>
          <?php endif; ?>
        </div>

        <!-- Order Summary -->
        <div>
          <div class="order-summary">
            <h3 class="summary-title">📋 Order Summary</h3>
            <div id="summaryItems" class="summary-items">
              <p class="muted text-center mt-4 mb-4">Select items to see summary</p>
            </div>
            <div class="total order-total-section">
              <span>Total:</span>
              <span id="totalAmount" class="order-total">₱0.00</span>
            </div>
            <?php if (!$required_ok): ?>
              <div class="mt-4">
                <a href="profile.php" class="btn-warning">⚠️ Complete Profile to Place Order</a>
                <p class="profile-notice">Please add your name, address and phone in <a href="profile.php">Profile</a>.</p>
              </div>
            <?php else: ?>
              <button type="submit" name="place_order" class="btn-primary btn-submit-order">
                🛒 Place Order
              </button>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </form>
  </div>

  <script>
    const qtyFields = document.querySelectorAll('.qty-field');
    const summaryItems = document.getElementById('summaryItems');
    const totalAmount = document.getElementById('totalAmount');

    function updateSummary() {
      let items = [];
      let total = 0;

      qtyFields.forEach(field => {
        const qty = parseInt(field.value) || 0;
        if (qty > 0) {
          const name = field.getAttribute('data-name');
          const price = parseFloat(field.getAttribute('data-price'));
          const subtotal = qty * price;
          items.push({ name, qty, price, subtotal });
          total += subtotal;
        }
      });

      summaryItems.innerHTML = items.map(item => `
        <div class="summary-item">
          <span>${item.name} × ${item.qty}</span>
          <span>₱${item.subtotal.toFixed(2)}</span>
        </div>
      `).join('');

      totalAmount.textContent = '₱' + total.toFixed(2);
    }

    qtyFields.forEach(field => {
      field.addEventListener('change', updateSummary);
      field.addEventListener('keyup', updateSummary);
    });

    // Validate form on submit
    document.getElementById('orderForm').addEventListener('submit', function(e) {
      let hasItems = false;
      qtyFields.forEach(field => {
        if (parseInt(field.value) > 0) hasItems = true;
      });
      if (!hasItems) {
        e.preventDefault();
        alert('Please select at least one item!');
      }
    });
  </script>
</body>
</html>           