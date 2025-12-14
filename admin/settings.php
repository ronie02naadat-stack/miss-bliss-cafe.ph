<?php
include('../config.php');
require_admin();

$message = '';
$error = '';

// Handle settings update
if (isset($_POST['save_settings'])) {
  if (!verify_csrf()) {
    $error = 'Invalid CSRF token.';
  } else {
    $settings = [
      'store_name' => $_POST['store_name'] ?? 'Mist & Bliss Cafe',
      'store_email' => $_POST['store_email'] ?? '',
      'store_phone' => $_POST['store_phone'] ?? '',
      'store_address' => $_POST['store_address'] ?? '',
      'business_hours' => $_POST['business_hours'] ?? '9:00 AM - 10:00 PM',
      'tax_rate' => $_POST['tax_rate'] ?? '0',
      'delivery_fee' => $_POST['delivery_fee'] ?? '0',
      'currency' => $_POST['currency'] ?? '₱',
      'email_notifications_enabled' => isset($_POST['email_notifications_enabled']) ? 'true' : 'false',
      'email_from_address' => $_POST['email_from_address'] ?? '',
      'email_from_name' => $_POST['email_from_name'] ?? 'Mist & Bliss Café',
      'email_smtp_host' => $_POST['email_smtp_host'] ?? 'localhost',
      'email_smtp_port' => $_POST['email_smtp_port'] ?? '587',
      'email_smtp_user' => $_POST['email_smtp_user'] ?? '',
      'email_smtp_pass' => $_POST['email_smtp_pass'] ?? '',
      'email_smtp_crypto' => $_POST['email_smtp_crypto'] ?? 'tls'
      , 'email_embed_images' => isset($_POST['email_embed_images']) ? 'true' : 'false'
    ];
    
    foreach ($settings as $key => $value) {
      save_setting($key, $value);
    }
    
    log_action($_SESSION['userid'], 'SETTINGS_UPDATED', 'Store settings updated');
    $message = "✅ Settings saved successfully!";
  }
}

// Handle send test email action
if (isset($_POST['send_test_email'])) {
  if (!verify_csrf()) { $_SESSION['error'] = 'Invalid CSRF token.'; header('Location: settings.php'); exit(); }

  // Persist settings from the form so the test uses latest values
  $settings = [
    'email_from_address' => $_POST['email_from_address'] ?? '',
    'email_from_name' => $_POST['email_from_name'] ?? 'Mist & Bliss Café',
    'email_smtp_host' => $_POST['email_smtp_host'] ?? 'localhost',
    'email_smtp_port' => $_POST['email_smtp_port'] ?? '587',
    'email_smtp_user' => $_POST['email_smtp_user'] ?? '',
    'email_smtp_pass' => $_POST['email_smtp_pass'] ?? '',
    'email_smtp_crypto' => $_POST['email_smtp_crypto'] ?? 'tls',
    'email_notifications_enabled' => isset($_POST['email_notifications_enabled']) ? 'true' : 'false',
    'email_embed_images' => isset($_POST['email_embed_images']) ? 'true' : 'false'
  ];
  foreach ($settings as $k => $v) save_setting($k, $v);

  // Determine recipient for test
  $recipient = trim($_POST['test_email_to'] ?? '');
  if (empty($recipient)) {
    $recipient = $current['store_email'] ?? '';
    if (empty($recipient)) {
      $u = get_user_by_id($_SESSION['userid']);
      $recipient = $u['email'] ?? '';
    }
  }

  if (empty($recipient)) {
    $_SESSION['error'] = 'No recipient found for test email. Please provide an email address in the Test Email field or set Store Email in settings.';
    header('Location: settings.php'); exit();
  }

  $subject = 'Test email from ' . ($current['store_name'] ?? 'Mist & Bliss Café');
  $html = '<p>This is a test email to verify your email settings.</p>';
  $html .= '<p>If you received this message, your SMTP settings are working.</p>';
  $sent = send_email($recipient, $current['store_name'] ?? 'Admin', $subject, $html, true, [], true);
  if ($sent) {
    $_SESSION['message'] = "✅ Test email sent to $recipient";
  } else {
    $_SESSION['error'] = "Failed to send test email to $recipient. Check logs and SMTP settings.";
  }
  header('Location: settings.php'); exit();
}


// Get current settings
$current = get_all_settings();
$store_name = $current['store_name'] ?? 'Mist & Bliss Cafe';
$store_email = $current['store_email'] ?? '';
$store_phone = $current['store_phone'] ?? '';
$store_address = $current['store_address'] ?? '';
$business_hours = $current['business_hours'] ?? '9:00 AM - 10:00 PM';
$tax_rate = $current['tax_rate'] ?? '0';
$delivery_fee = $current['delivery_fee'] ?? '0';
$currency = $current['currency'] ?? '₱';
$email_notifications_enabled = ($current['email_notifications_enabled'] ?? 'false') === 'true';
$email_from_address = $current['email_from_address'] ?? '';
$email_from_name = $current['email_from_name'] ?? 'Mist & Bliss Café';
$email_smtp_host = $current['email_smtp_host'] ?? 'localhost';
$email_smtp_port = $current['email_smtp_port'] ?? '587';
$email_smtp_user = $current['email_smtp_user'] ?? '';
$email_smtp_pass = $current['email_smtp_pass'] ?? '';
$email_smtp_crypto = $current['email_smtp_crypto'] ?? 'tls';
$email_embed_images = ($current['email_embed_images'] ?? 'false') === 'true';

$phpmailer_installed = false;
$composer_autoload = __DIR__ . '/../vendor/autoload.php';
if (is_file($composer_autoload)) {
  @require_once $composer_autoload;
  $phpmailer_installed = class_exists('PHPMailer\\PHPMailer\\PHPMailer');
}
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Settings - Mist & Bliss Cafe Admin</title>
  <link rel="stylesheet" href="../assets/style.css">
  <script src="../assets/app.js"></script>
  <style>
    .settings-container {
      max-width: 900px;
      margin: 0 auto;
    }

    .settings-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
      gap: 2rem;
      margin: 2rem 0;
    }

    .settings-group {
      background: white;
      padding: 2rem;
      border-radius: 12px;
      box-shadow: var(--shadow-md);
      border: 1px solid var(--border-light);
    }

    .settings-group h3 {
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
      box-sizing: border-box;
      background: white;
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

    .form-hint {
      font-size: 0.85rem;
      color: var(--text-secondary);
      margin-top: 0.3rem;
    }

    /* Centered layout for the Store Information block */
    .settings-group.store-info {
      margin-left: auto;
      margin-right: auto;
      max-width: 620px;
      text-align: center;
    }

    .settings-group.store-info h3 {
      justify-content: center;
    }

    .settings-group.store-info .form-group label {
      text-align: center;
      margin-left: 0;
    }

    .settings-group.store-info .form-group input,
    .settings-group.store-info .form-group textarea {
      margin-left: auto;
      margin-right: auto;
      width: 100%;
      max-width: 100%;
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

    .btn-save {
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

    .btn-save:hover {
      transform: translateY(-2px);
      box-shadow: 0 8px 16px rgba(93, 62, 31, 0.2);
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
      .settings-grid {
        grid-template-columns: 1fr;
      }
    }
  </style>
</head>
<body class="has-sidebar">
  <?php include __DIR__ . '/../includes/admin_nav.php'; ?>

  <div class="container settings-container">
    <h1>⚙️ Store Settings</h1>

    <?php if (!empty($message)): ?>
      <?php include __DIR__ . '/../includes/alert.php'; ?>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
      <div class="error"><?= $error ?></div>
    <?php endif; ?>

    <form method="POST">
      <?= csrf_input() ?>
      <div class="settings-grid">
        <!-- Store Information -->
        <div class="settings-group store-info">
          <h3>🏪 Store Information</h3>
          
          <div class="form-group">
            <label for="store_name">Store Name</label>
            <input type="text" id="store_name" name="store_name" value="<?= htmlspecialchars($store_name) ?>" required>
          </div>

          <div class="form-group">
            <label for="store_email">Email Address</label>
            <input type="email" id="store_email" name="store_email" value="<?= htmlspecialchars($store_email) ?>" placeholder="contact@cafe.com">
          </div>

          <div class="form-group">
            <label for="store_phone">Phone Number</label>
            <input type="tel" id="store_phone" name="store_phone" value="<?= htmlspecialchars($store_phone) ?>" placeholder="+63 9XX XXX XXXX">
          </div>

          <div class="form-group">
            <label for="store_address">Address</label>
            <textarea id="store_address" name="store_address" placeholder="Enter your cafe address"><?= htmlspecialchars($store_address) ?></textarea>
          </div>

          <div class="form-group">
            <label for="business_hours">Business Hours</label>
            <input type="text" id="business_hours" name="business_hours" value="<?= htmlspecialchars($business_hours) ?>" placeholder="e.g., 9:00 AM - 10:00 PM">
            <div class="form-hint">e.g., 9:00 AM - 10:00 PM or Mon-Fri: 9-6, Sat-Sun: 10-8</div>
          </div>
        </div>

        <!-- Financial Settings -->
        <div class="settings-group">
          <h3>💰 Financial Settings</h3>
          
          <div class="form-group">
            <label for="tax_rate">Tax Rate (%)</label>
            <input type="number" id="tax_rate" name="tax_rate" value="<?= htmlspecialchars($tax_rate) ?>" min="0" max="100" step="0.01" placeholder="0">
            <div class="form-hint">e.g., 12 for 12% VAT</div>
          </div>

          <div class="form-group">
            <label for="delivery_fee">Delivery Fee</label>
            <input type="number" id="delivery_fee" name="delivery_fee" value="<?= htmlspecialchars($delivery_fee) ?>" min="0" step="0.01" placeholder="0">
            <div class="form-hint">Standard delivery charge in ₱</div>
          </div>

          <div class="form-group">
            <label for="currency">Currency Symbol</label>
            <input type="text" id="currency" name="currency" value="<?= htmlspecialchars($currency) ?>" maxlength="3" placeholder="₱">
            <div class="form-hint">e.g., ₱, $, €</div>
          </div>

          <div class="note-tan">
            <strong class="text-accent-brown">💡 Tip:</strong>
            <p class="small-muted">Tax and delivery fees can be applied to orders for automatic calculation.</p>
          </div>
        </div>

        <!-- Email Notification Settings -->
        <div class="settings-group">
          <h3>📧 Email Notifications</h3>
          
          <div class="form-group">
            <label for="email_notifications_enabled">
              <input type="checkbox" id="email_notifications_enabled" name="email_notifications_enabled" <?= $email_notifications_enabled ? 'checked' : '' ?>>
              Enable Email Notifications
            </label>
            <div class="form-hint">Customers will receive order status updates via email</div>
          </div>

          <div class="form-group">
            <label for="email_from_address">From Email Address</label>
            <input type="email" id="email_from_address" name="email_from_address" value="<?= htmlspecialchars($email_from_address) ?>" placeholder="noreply@example.com">
            <div class="form-hint">Email address to send notifications from</div>
          </div>

          <div class="form-group">
            <label for="email_from_name">From Name</label>
            <input type="text" id="email_from_name" name="email_from_name" value="<?= htmlspecialchars($email_from_name) ?>" placeholder="Mist & Bliss Café">
            <div class="form-hint">Name displayed in email sender field</div>
          </div>

          <div class="form-group">
            <label for="email_embed_images">
              <input type="checkbox" id="email_embed_images" name="email_embed_images" <?= $email_embed_images ? 'checked' : '' ?>>
              Embed thumbnails in order emails
            </label>
            <div class="form-hint">Include small product thumbnails inline in order confirmation and status update emails (may increase email size).</div>
          </div>

          <div class="form-group">
            <label for="test_email_to">Test Email Recipient</label>
            <input type="email" id="test_email_to" name="test_email_to" placeholder="you@example.com" value="<?= htmlspecialchars($store_email) ?>">
            <div class="form-hint">Optional: provide an email address to receive a test email. If empty, Store Email or your admin email will be used.</div>
            <div style="margin-top:0.5rem; display:flex; gap:0.5rem; align-items:center;">
              <button type="submit" name="send_test_email" class="btn btn-secondary">✉️ Send test email</button>
            </div>
          </div>

          <hr class="divider">

          <h4 class="section-subtitle">🔧 SMTP Configuration (Optional)</h4>

          <div class="form-group">
            <label for="email_smtp_host">SMTP Host</label>
            <input type="text" id="email_smtp_host" name="email_smtp_host" value="<?= htmlspecialchars($email_smtp_host) ?>" placeholder="smtp.gmail.com">
            <div class="form-hint">e.g., smtp.gmail.com, mail.example.com</div>
          </div>

          <div class="form-group">
            <label for="email_smtp_port">SMTP Port</label>
            <input type="number" id="email_smtp_port" name="email_smtp_port" value="<?= htmlspecialchars($email_smtp_port) ?>" placeholder="587" min="1" max="65535">
            <div class="form-hint">Usually 587 (TLS) or 465 (SSL)</div>
          </div>

          <div class="form-group">
            <label for="email_smtp_crypto">SMTP Encryption</label>
            <select id="email_smtp_crypto" name="email_smtp_crypto">
              <option value="tls" <?= ($email_smtp_crypto === 'tls') ? 'selected' : '' ?>>STARTTLS (recommended)</option>
              <option value="ssl" <?= ($email_smtp_crypto === 'ssl') ? 'selected' : '' ?>>SSL</option>
              <option value="none" <?= ($email_smtp_crypto === 'none') ? 'selected' : '' ?>>None</option>
            </select>
            <div class="form-hint">Choose encryption method for SMTP connection</div>
          </div>

          <div class="form-group">
            <label for="email_smtp_user">SMTP Username</label>
            <input type="text" id="email_smtp_user" name="email_smtp_user" value="<?= htmlspecialchars($email_smtp_user) ?>" placeholder="your-email@gmail.com">
            <div class="form-hint">SMTP account username for authentication</div>
          </div>

          <div class="form-group">
            <label for="email_smtp_pass">SMTP Password</label>
            <input type="password" id="email_smtp_pass" name="email_smtp_pass" value="<?= htmlspecialchars($email_smtp_pass) ?>" placeholder="••••••••">
            <div class="form-hint">SMTP account password (stored securely)</div>
          </div>

          <div class="note-blue">
            <strong class="text-accent-brown">ℹ️ Note:</strong>
            <p class="small-muted">
              Currently using PHP's mail() function. For production, configure your mail server settings or use a mail service like SendGrid or Mailgun.
            </p>
          </div>
          <?php if (!empty($email_smtp_host) && !$phpmailer_installed): ?>
            <div class="error" style="margin-top:1rem;">PHPMailer not detected. For authenticated SMTP and better delivery, install PHPMailer using Composer: <code>composer require phpmailer/phpmailer</code></div>
          <?php endif; ?>
        </div>
      </div>

      <div class="mt-2 text-center">
        <button type="submit" name="save_settings" class="btn-save">💾 Save All Settings</button>
      </div>
    </form>

    <p class="mt-2 text-center"><a href="dashboard.php">← Back to Dashboard</a></p>
  </div>
</body>
</html>
