<?php
include('../config.php');
require_admin();
// admin nav will be included in the HTML body below

// Handle coupon creation
if (isset($_POST['create_coupon'])) {
  if (!verify_csrf()) {
    $_SESSION['error'] = 'Invalid CSRF token.';
    header('Location: coupons.php'); exit();
  } else {
    $code = strtoupper(trim($_POST['code'] ?? ''));
    $description = trim($_POST['description'] ?? '');
    $discount_type = $_POST['discount_type'] ?? 'percentage';
    // Sanitize discount type
    if (!in_array($discount_type, ['percentage','fixed'])) $discount_type = 'percentage';
    $discount_value = floatval($_POST['discount_value'] ?? 0);
    $min_order = floatval($_POST['min_order_amount'] ?? 0);
    $max_uses = isset($_POST['max_uses']) && $_POST['max_uses'] !== '' ? intval($_POST['max_uses']) : 0;
    $expires_at = !empty($_POST['expires_at']) ? $_POST['expires_at'] . ' 23:59:59' : NULL;

    if (empty($code) || empty($description) || $discount_value <= 0) {
      $error = "Please fill in all required fields.";
    } elseif ($discount_type === 'percentage' && $discount_value > 100) {
      $error = 'Percentage discounts cannot exceed 100%.';
    } elseif ($max_uses < 0) {
      $error = 'Maximum uses must be 0 (unlimited) or a positive integer.';
    } elseif (!empty($_POST['expires_at']) && strtotime($_POST['expires_at']) === false) {
      $error = 'Invalid expiration date.';
    } elseif (!preg_match('/^[A-Z0-9_-]{1,20}$/', $code)) {
      $error = 'Coupon code may contain only letters, numbers, dash and underscore and must be <= 20 chars.';
    } elseif (strlen($description) > 1000) {
      $error = 'Description is too long (max 1000 characters).';
    } else {
      $ok = false;
      if ($expires_at === NULL) {
        $stmt = safe_prepare("INSERT INTO coupons (code, description, discount_type, discount_value, min_order_amount, max_uses, expires_at) VALUES (?, ?, ?, ?, ?, ?, NULL)");
        if ($stmt) {
          $stmt->bind_param('sssddi', $code, $description, $discount_type, $discount_value, $min_order, $max_uses);
          if ($stmt->execute()) { $ok = true; }
        }
      } else {
        $stmt = safe_prepare("INSERT INTO coupons (code, description, discount_type, discount_value, min_order_amount, max_uses, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
          $stmt->bind_param('sssddis', $code, $description, $discount_type, $discount_value, $min_order, $max_uses, $expires_at);
          if ($stmt->execute()) { $ok = true; }
        }
      }

      if ($ok) {
        log_action($_SESSION['userid'], 'CREATE_COUPON', "Coupon: $code");
        $_SESSION['message'] = "✅ Coupon created successfully!";
      } else {
        $_SESSION['error'] = "Failed to create coupon. Code may already exist.";
      }
      if ($stmt) $stmt->close();
      header('Location: coupons.php'); exit();
    }
  }
}


// Handle coupon update
if (isset($_POST['update_coupon'])) {
  if (!verify_csrf()) {
    $_SESSION['error'] = 'Invalid CSRF token.';
    header('Location: coupons.php'); exit();
  } else {
    $coupon_id = intval($_POST['coupon_id'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $expires_at = !empty($_POST['expires_at']) ? $_POST['expires_at'] . ' 23:59:59' : NULL;
    
    if ($coupon_id > 0 && !empty($description)) {
      $ok = false;
      if ($expires_at === NULL) {
        $stmt = safe_prepare("UPDATE coupons SET description = ?, is_active = ?, expires_at = NULL WHERE id = ?");
        if ($stmt) {
          $stmt->bind_param('sii', $description, $is_active, $coupon_id);
          if ($stmt->execute()) { $ok = true; }
        }
      } else {
        $stmt = safe_prepare("UPDATE coupons SET description = ?, is_active = ?, expires_at = ? WHERE id = ?");
        if ($stmt) {
          $stmt->bind_param('sisi', $description, $is_active, $expires_at, $coupon_id);
          if ($stmt->execute()) { $ok = true; }
        }
      }

      if ($ok) {
        log_action($_SESSION['userid'], 'UPDATE_COUPON', "Coupon #$coupon_id");
        $_SESSION['message'] = "✅ Coupon updated successfully!";
      } else {
        $_SESSION['error'] = "Failed to update coupon.";
      }
      if ($stmt) $stmt->close();
      header('Location: coupons.php'); exit();
    }
  }
}

// Handle coupon deletion
if (isset($_POST['delete_coupon'])) {
  if (!verify_csrf()) { $_SESSION['error'] = 'Invalid CSRF token.'; header('Location: coupons.php'); exit(); }
  else {
    $coupon_id = intval($_POST['coupon_id'] ?? 0);

    if ($coupon_id > 0) {
      $stmt = safe_prepare("DELETE FROM coupons WHERE id = ?");
      if ($stmt) {
        $stmt->bind_param('i', $coupon_id);
        $stmt->execute();
        $stmt->close();
      }
      log_action($_SESSION['userid'], 'DELETE_COUPON', "Coupon #$coupon_id");
      $_SESSION['message'] = "✅ Coupon deleted successfully!";
      header('Location: coupons.php'); exit();
    }
  }
}

// Get all coupons
$coupons_res = safe_query("SELECT * FROM coupons ORDER BY created_at DESC");
$coupons = [];
if ($coupons_res && method_exists($coupons_res, 'fetch_assoc')) {
  while ($row = $coupons_res->fetch_assoc()) {
    $coupons[] = $row;
  }
}

// Pull flash messages from session if present
if (!empty($_SESSION['message'])) { $message = $_SESSION['message']; unset($_SESSION['message']); }
if (!empty($_SESSION['error'])) { $error = $_SESSION['error']; unset($_SESSION['error']); }
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Coupon Management - Mist & Bliss Cafe</title>
  <link rel="stylesheet" href="../assets/style.css">
  <script src="../assets/app.js"></script>
  <style>
    .coupon-container {
      max-width: 1200px;
      margin: 0 auto;
    }

    .coupon-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 2rem;
      margin: 2rem 0;
    }

    .coupon-section {
      background: white;
      padding: 2rem;
      border-radius: 12px;
      box-shadow: var(--shadow-md);
      border: 1px solid var(--border-light);
    }

    .coupon-section h3 {
      color: var(--cafe-brown);
      margin: 0 0 1.5rem 0;
      padding-bottom: 1rem;
      border-bottom: 2px solid var(--border-light);
    }

    .form-group {
      margin-bottom: 1.5rem;
    }

    .form-group label {
      display: block;
      color: var(--cafe-brown);
      font-weight: 600;
      margin-bottom: 0.5rem;
      font-size: 0.9rem;
    }

    .form-group input,
    .form-group select,
    .form-group textarea {
      width: 100%;
      padding: 0.8rem;
      border: 1px solid var(--border-light);
      border-radius: 8px;
      font-size: 0.95rem;
      font-family: inherit;
      background: white;
      box-sizing: border-box;
      transition: all 0.3s ease;
    }

    .form-group input:focus,
    .form-group select:focus,
    .form-group textarea:focus {
      outline: none;
      border-color: var(--cafe-tan);
      box-shadow: 0 0 0 3px rgba(212, 165, 116, 0.1);
    }

    .form-group textarea {
      resize: vertical;
      min-height: 60px;
    }

    .checkbox-group {
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }

    .checkbox-group input[type="checkbox"] {
      width: auto;
      margin: 0;
    }

    .btn-create {
      width: 100%;
      padding: 1rem;
      background: linear-gradient(135deg, var(--cafe-brown) 0%, var(--cafe-brown-light) 100%);
      color: white;
      border: none;
      border-radius: 8px;
      font-size: 1rem;
      font-weight: 700;
      cursor: pointer;
      transition: all 0.3s ease;
    }

    .btn-create:hover {
      transform: translateY(-2px);
      box-shadow: 0 8px 16px rgba(93, 62, 31, 0.2);
    }

    .coupons-list {
      background: white;
      border-radius: 12px;
      overflow: hidden;
      box-shadow: var(--shadow-md);
      border: 1px solid var(--border-light);
      margin-top: 2rem;
    }

    .coupons-list table {
      width: 100%;
      border-collapse: collapse;
    }

    .coupons-list th {
      background: linear-gradient(135deg, var(--cafe-brown) 0%, var(--cafe-brown-light) 100%);
      color: white;
      padding: 1rem;
      text-align: left;
      font-weight: 700;
    }

    .coupons-list td {
      padding: 1rem;
      border-bottom: 1px solid var(--border-light);
    }

    .coupons-list tr:last-child td {
      border-bottom: none;
    }

    .coupons-list tr:hover {
      background: #FFFCF7;
    }

    .coupon-code {
      font-family: monospace;
      font-weight: 700;
      color: var(--cafe-brown);
      font-size: 1.1rem;
      background: linear-gradient(135deg, #FFFCF7 0%, #FBF8F2 100%);
      padding: 0.5rem 1rem;
      border-radius: 6px;
    }

    .discount-badge {
      display: inline-block;
      padding: 0.4rem 0.8rem;
      border-radius: 20px;
      font-size: 0.85rem;
      font-weight: 600;
    }

    .discount-percentage {
      background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%);
      color: #065F46;
    }

    .discount-fixed {
      background: linear-gradient(135deg, #DBEAFE 0%, #BFDBFE 100%);
      color: #1E40AF;
    }

    .status-active {
      background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%);
      color: #065F46;
    }

    .status-inactive {
      background: linear-gradient(135deg, #FEE2E2 0%, #FECACA 100%);
      color: #991B1B;
    }

    .status-expired {
      background: linear-gradient(135deg, #FEF08A 0%, #FDE047 100%);
      color: #854D0E;
    }

    .action-buttons {
      display: flex;
      gap: 0.5rem;
    }

    .btn-small {
      padding: 0.4rem 0.8rem;
      background: var(--cafe-tan);
      color: white;
      border: none;
      border-radius: 6px;
      cursor: pointer;
      font-size: 0.8rem;
      font-weight: 600;
      transition: all 0.3s ease;
    }

    .btn-small:hover {
      background: var(--cafe-tan-dark);
      transform: translateY(-2px);
    }

    .btn-delete {
      background: #EF4444;
    }

    .btn-delete:hover {
      background: #DC2626;
    }

    .message {
      background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%);
      color: #065F46;
      padding: 1rem;
      border-radius: 8px;
      margin-bottom: 1.5rem;
      border-left: 4px solid #10B981;
    }

    .error {
      background: linear-gradient(135deg, #FEE2E2 0%, #FECACA 100%);
      color: #991B1B;
      padding: 1rem;
      border-radius: 8px;
      margin-bottom: 1.5rem;
      border-left: 4px solid #EF4444;
    }

    @media (max-width: 768px) {
      .coupon-grid {
        grid-template-columns: 1fr;
      }
      .action-buttons {
        flex-direction: column;
      }
    }
  </style>
</head>
<body class="has-sidebar">
  <?php include __DIR__ . '/../includes/admin_nav.php'; ?>

  <div class="container coupon-container">
    <h1>🎟️ Coupon Management</h1>

    <?php if (!empty($message)): ?>
      <?php include __DIR__ . '/../includes/alert.php'; ?>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
      <div class="error"><?= $error ?></div>
    <?php endif; ?>

    <div class="coupon-grid">
      <!-- Create Coupon Form -->
      <div class="coupon-section">
        <h3>➕ Create New Coupon</h3>
        <form method="POST">
          <?= csrf_input() ?>
          <div class="form-group">
            <label for="code">Coupon Code *</label>
            <input type="text" id="code" name="code" placeholder="e.g., WELCOME2024" required maxlength="20" pattern="[A-Za-z0-9_-]{1,20}" title="Letters, numbers, dash and underscore only" style="text-transform: uppercase;">
          </div>

          <div class="form-group">
            <label for="description">Description *</label>
            <textarea id="description" name="description" placeholder="e.g., Welcome discount for new customers" required maxlength="1000"></textarea>
          </div>

          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
            <div class="form-group">
              <label for="discount_type">Discount Type *</label>
              <select id="discount_type" name="discount_type" required>
                <option value="percentage">Percentage (%)</option>
                <option value="fixed">Fixed Amount (₱)</option>
              </select>
            </div>

            <div class="form-group">
              <label for="discount_value">Discount Value *</label>
              <input type="number" id="discount_value" name="discount_value" placeholder="e.g., 10" min="0" step="0.01" required>
            </div>
          </div>

          <div class="form-group">
            <label for="min_order_amount">Minimum Order Amount</label>
            <input type="number" id="min_order_amount" name="min_order_amount" placeholder="0" min="0" step="0.01">
          </div>

          <div class="form-group">
            <label for="max_uses">Maximum Uses (leave empty for unlimited)</label>
            <input type="number" id="max_uses" name="max_uses" placeholder="e.g., 50" min="1">
          </div>

          <div class="form-group">
            <label for="expires_at">Expiration Date</label>
            <input type="date" id="expires_at" name="expires_at">
          </div>

          <button type="submit" name="create_coupon" class="btn-create">➕ Create Coupon</button>
        </form>
      </div>

      <!-- Quick Stats -->
      <div class="coupon-section">
        <h3>📊 Coupon Statistics</h3>
        <?php
        $stats_res = safe_query("SELECT COUNT(*) as total, COUNT(CASE WHEN is_active = TRUE THEN 1 END) as active, COUNT(CASE WHEN expires_at IS NOT NULL AND expires_at <= NOW() THEN 1 END) as expired, SUM(current_uses) as total_uses FROM coupons");
        $stats = ($stats_res && method_exists($stats_res, 'fetch_assoc')) ? $stats_res->fetch_assoc() : ['total'=>0,'active'=>0,'expired'=>0,'total_uses'=>0];
        ?>
        <div style="margin: 2rem 0;">
          <div style="background: linear-gradient(135deg, var(--cafe-brown) 0%, var(--cafe-brown-light) 100%); color: white; padding: 1.5rem; border-radius: 8px; text-align: center; margin-bottom: 1rem;">
            <div style="font-size: 2rem; font-weight: 700;"><?= $stats['total'] ?></div>
            <div style="font-size: 0.9rem;">Total Coupons</div>
          </div>

          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
            <div style="background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%); color: #065F46; padding: 1rem; border-radius: 8px; text-align: center;">
              <div style="font-size: 1.5rem; font-weight: 700;"><?= $stats['active'] ?></div>
              <div style="font-size: 0.85rem;">Active</div>
            </div>

            <div style="background: linear-gradient(135deg, #FEF08A 0%, #FDE047 100%); color: #854D0E; padding: 1rem; border-radius: 8px; text-align: center;">
              <div style="font-size: 1.5rem; font-weight: 700;"><?= $stats['expired'] ?></div>
              <div style="font-size: 0.85rem;">Expired</div>
            </div>
          </div>

          <div style="background: linear-gradient(135deg, #DBEAFE 0%, #BFDBFE 100%); color: #1E40AF; padding: 1rem; border-radius: 8px; text-align: center; margin-top: 1rem;">
            <div style="font-size: 1.5rem; font-weight: 700;"><?= $stats['total_uses'] ?? 0 ?></div>
            <div style="font-size: 0.85rem;">Total Uses</div>
          </div>
        </div>
      </div>
    </div>

    <!-- Coupons Table -->
    <div class="coupons-list">
      <table>
        <tr>
          <th>Code</th>
          <th>Description</th>
          <th>Discount</th>
          <th>Min Order</th>
          <th>Uses</th>
          <th>Expires</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
        <?php foreach ($coupons as $coupon): ?>
        <tr>
          <td>
            <div class="coupon-code"><?= htmlspecialchars($coupon['code']) ?></div>
          </td>
          <td><?= htmlspecialchars($coupon['description']) ?></td>
          <td>
            <?php if ($coupon['discount_type'] === 'percentage'): ?>
              <span class="discount-badge discount-percentage"><?= $coupon['discount_value'] ?>%</span>
            <?php else: ?>
              <span class="discount-badge discount-fixed"><?= format_price($coupon['discount_value']) ?></span>
            <?php endif; ?>
          </td>
          <td><?= format_price($coupon['min_order_amount']) ?></td>
          <td>
            <strong><?= $coupon['current_uses'] ?></strong>
            <?php if ($coupon['max_uses']): echo '/' . $coupon['max_uses']; endif; ?>
          </td>
          <td><?= $coupon['expires_at'] ? date('M d, Y', strtotime($coupon['expires_at'])) : '∞ Never' ?></td>
          <td>
            <?php
              $is_expired = $coupon['expires_at'] && strtotime($coupon['expires_at']) < time();
              if ($is_expired) {
                echo '<span class="discount-badge status-expired">🚫 Expired</span>';
              } elseif ($coupon['is_active']) {
                echo '<span class="discount-badge status-active">✓ Active</span>';
              } else {
                echo '<span class="discount-badge status-inactive">○ Inactive</span>';
              }
            ?>
          </td>
          <td>
            <div class="action-buttons">
              <form method="POST" style="display: inline;" onsubmit="return confirm('Delete this coupon?');">
                <?= csrf_input() ?>
                <input type="hidden" name="coupon_id" value="<?= $coupon['id'] ?>">
                <button type="submit" name="delete_coupon" class="btn-small btn-delete">🗑️ Delete</button>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </table>
    </div>

    <p style="margin-top: 2rem;"><a href="dashboard.php">← Back to Dashboard</a></p>
  </div>
</body>
</html>
