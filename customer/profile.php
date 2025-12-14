<?php
include('../config.php');
require_customer();

$message = '';
$error = '';
$user_id = $_SESSION['userid'];

// Get current user profile
$user = get_user_by_id($user_id);

// Handle profile update
if (isset($_POST['update_profile'])) {
  if (!verify_csrf()) {
    $error = 'Invalid CSRF token.';
  } else {
  $full_name = trim($_POST['full_name'] ?? '');
  $email = trim($_POST['email'] ?? '');
  $phone = trim($_POST['phone'] ?? '');
  $address = trim($_POST['address'] ?? '');
  $city = trim($_POST['city'] ?? '');
  
    if (empty($full_name)) {
    $error = "Full name is required.";
  } else {
    $stmt = safe_prepare("UPDATE users SET full_name = ?, email = ?, phone = ?, address = ?, city = ?, profile_updated = NOW() WHERE id = ?");
    $ok = false;
    if ($stmt) {
      $stmt->bind_param('sssssi', $full_name, $email, $phone, $address, $city, $user_id);
      if ($stmt->execute()) {
        $ok = true;
      }
    }

    if ($ok) {
      log_action($user_id, 'PROFILE_UPDATE', 'Customer profile updated');
      $message = "✅ Profile updated successfully!";
      $user = get_user_by_id($user_id);
    } else {
      $error = "Failed to update profile.";
    }
    if ($stmt) $stmt->close();
  }
  }
}

// Handle password change
if (isset($_POST['change_password'])) {
  if (!verify_csrf()) {
    $error = 'Invalid CSRF token.';
  } else {
  $current_password = $_POST['current_password'] ?? '';
  $new_password = $_POST['new_password'] ?? '';
  $confirm_password = $_POST['confirm_password'] ?? '';
  
  if (!password_verify($current_password, $user['password'])) {
    $error = "Current password is incorrect.";
  } elseif (empty($new_password)) {
    $error = "New password is required.";
  } elseif (strlen($new_password) < 6) {
    $error = "New password must be at least 6 characters.";
  } elseif ($new_password !== $confirm_password) {
    $error = "Passwords do not match.";
  } else {
    $hashed = password_hash($new_password, PASSWORD_DEFAULT);
    $stmt = safe_prepare("UPDATE users SET password = ? WHERE id = ?");
    $ok = false;
    if ($stmt) {
      $stmt->bind_param('si', $hashed, $user_id);
      if ($stmt->execute()) {
        $ok = true;
      }
    }

    if ($ok) {
      log_action($user_id, 'PASSWORD_CHANGE', 'Customer changed password');
      $message = "✅ Password changed successfully!";
    } else {
      $error = "Failed to change password.";
    }
    if ($stmt) $stmt->close();
  }
  }
}

// Get user statistics
$order_stats = safe_query("SELECT COUNT(*) as total_orders, SUM(total_amount) as total_spent FROM orders WHERE user_id = $user_id");
$stats = $order_stats ? $order_stats->fetch_assoc() : ['total_orders' => 0, 'total_spent' => 0];
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Profile - Mist & Bliss Cafe</title>
  <link rel="stylesheet" href="../assets/style.css">
  <script src="../assets/app.js"></script>
  <style>
    .profile-container {
      max-width: 900px;
      margin: 0 auto;
    }

    .profile-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 2rem;
      margin: 2rem 0;
    }

    .profile-section {
      background: white;
      padding: 2rem;
      border-radius: 12px;
      box-shadow: var(--shadow-md);
      border: 1px solid var(--border-light);
    }

    .profile-section h3 {
      color: var(--cafe-brown);
      margin: 0 0 1.5rem 0;
      padding-bottom: 1rem;
      border-bottom: 2px solid var(--border-light);
      display: flex;
      align-items: center;
      gap: 0.5rem;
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
    .form-group textarea:focus {
      outline: none;
      border-color: var(--cafe-tan);
      box-shadow: 0 0 0 3px rgba(212, 165, 116, 0.1);
    }

    .form-group textarea {
      resize: vertical;
      min-height: 80px;
    }

    .message {
      background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%);
      color: #065F46;
      padding: 1rem;
      border-radius: 8px;
      margin-bottom: 1.5rem;
      border-left: 4px solid #10B981;
      animation: slideIn 0.3s ease-out;
    }

    .error {
      background: linear-gradient(135deg, #FEE2E2 0%, #FECACA 100%);
      color: #991B1B;
      padding: 1rem;
      border-radius: 8px;
      margin-bottom: 1.5rem;
      border-left: 4px solid #EF4444;
    }

    .btn-update {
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

    .btn-update:hover {
      transform: translateY(-2px);
      box-shadow: 0 8px 16px rgba(93, 62, 31, 0.2);
    }

    .stats-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
      gap: 1rem;
      margin-bottom: 2rem;
    }

    .stat-card {
      background: linear-gradient(135deg, var(--cafe-brown) 0%, var(--cafe-brown-light) 100%);
      color: white;
      padding: 1.5rem;
      border-radius: 12px;
      text-align: center;
      box-shadow: var(--shadow-md);
    }

    .stat-card strong {
      display: block;
      font-size: 1.8rem;
      margin-bottom: 0.5rem;
    }

    .stat-card span {
      font-size: 0.85rem;
      opacity: 0.95;
    }

    .info-row {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 1rem;
      padding: 1rem 0;
      border-bottom: 1px solid var(--border-light);
    }

    .info-row:last-child {
      border-bottom: none;
    }

    .info-label {
      font-weight: 600;
      color: var(--cafe-brown);
      font-size: 0.85rem;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .info-value {
      color: var(--text-secondary);
    }

    @keyframes slideIn {
      from {
        opacity: 0;
        transform: translateY(-10px);
      }
      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    @media (max-width: 768px) {
      .profile-grid {
        grid-template-columns: 1fr;
      }
      .info-row {
        grid-template-columns: 1fr;
      }
      .stats-grid {
        grid-template-columns: 1fr 1fr;
      }
    }
  </style>
</head>
<body>
  <?php include __DIR__ . '/../includes/customer_nav.php'; ?>

  <div class="container profile-container">
    <h1>👤 My Profile</h1>

    <?php include __DIR__ . '/../includes/alert.php'; ?>

    <?php if (!empty($error)): ?>
      <div class="error"><?= $error ?></div>
    <?php endif; ?>

    <!-- Statistics -->
    <div class="stats-grid">
      <div class="stat-card">
        <strong><?= $stats['total_orders'] ?? 0 ?></strong>
        <span>Total Orders</span>
      </div>
      <div class="stat-card">
        <strong><?= format_price($stats['total_spent'] ?? 0) ?></strong>
        <span>Total Spent</span>
      </div>
    </div>

    <div class="profile-grid">
      <!-- Personal Information -->
      <div class="profile-section">
        <h3>👤 Personal Information</h3>
        <form method="POST">
          <?= csrf_input() ?>
          <div class="form-group">
            <label for="full_name">Full Name</label>
            <input type="text" id="full_name" name="full_name" value="<?= htmlspecialchars($user['full_name'] ?? '') ?>" required>
          </div>

          <div class="form-group">
            <label for="email">Email Address</label>
            <input type="email" id="email" name="email" value="<?= htmlspecialchars($user['email'] ?? '') ?>" placeholder="your@email.com">
          </div>

          <div class="form-group">
            <label for="phone">Phone Number</label>
            <input type="tel" id="phone" name="phone" value="<?= htmlspecialchars($user['phone'] ?? '') ?>" placeholder="+63 9XX XXX XXXX">
          </div>

          <div class="form-group">
            <label for="address">Address</label>
            <textarea id="address" name="address" placeholder="Street address"><?= htmlspecialchars($user['address'] ?? '') ?></textarea>
          </div>

          <div class="form-group">
            <label for="city">City</label>
            <input type="text" id="city" name="city" value="<?= htmlspecialchars($user['city'] ?? '') ?>" placeholder="City/Municipality">
          </div>

          <button type="submit" name="update_profile" class="btn-update">💾 Update Profile</button>
        </form>
      </div>

      <!-- Account Information & Security -->
      <div class="profile-section">
        <h3>🔐 Account & Security</h3>
        
        <div class="mb-2">
          <h4 class="section-subtitle">Account Details</h4>
          <div class="info-row">
            <div>
              <div class="info-label">Username</div>
              <div class="info-value"><?= htmlspecialchars($user['username'] ?? '') ?></div>
            </div>
            <div>
              <div class="info-label">Role</div>
              <div class="info-value"><?= ucfirst($user['role'] ?? 'customer') ?></div>
            </div>
          </div>
          <div class="info-row">
            <div>
              <div class="info-label">Member Since</div>
              <div class="info-value"><?= !empty($user['created_at']) ? date('M d, Y', strtotime($user['created_at'])) : 'Unknown' ?></div>
            </div>
            <div>
              <div class="info-label">Last Updated</div>
              <div class="info-value"><?= !empty($user['profile_updated']) ? date('M d, Y H:i', strtotime($user['profile_updated'])) : 'Never' ?></div>
            </div>
          </div>
        </div>

        <form method="POST">
          <?= csrf_input() ?>
          <h4 class="section-subtitle">Change Password</h4>
          
          <div class="form-group">
            <label for="current_password">Current Password</label>
            <input type="password" id="current_password" name="current_password" placeholder="Enter current password" required>
          </div>

          <div class="form-group">
            <label for="new_password">New Password</label>
            <input type="password" id="new_password" name="new_password" placeholder="At least 6 characters" required>
          </div>

          <div class="form-group">
            <label for="confirm_password">Confirm New Password</label>
            <input type="password" id="confirm_password" name="confirm_password" placeholder="Confirm new password" required>
          </div>

          <button type="submit" name="change_password" class="btn-update">🔐 Change Password</button>
        </form>
      </div>
    </div>

    <p class="mt-3"><a href="dashboard2.php">← Back to Dashboard</a></p>
  </div>
</body>
</html>
