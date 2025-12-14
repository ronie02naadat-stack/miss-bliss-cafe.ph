<?php
session_start();

// Prevent caching of authenticated pages to ensure logout works properly
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: 0');

// Database configuration
$dbHost = 'localhost';
$dbUser = 'root';
$dbPass = '';
$dbName = 'mist_bliss_cafe';

// Attempt server-level connection first so we can create the database if missing
$serverConn = @new mysqli($dbHost, $dbUser, $dbPass);
if ($serverConn->connect_error) {
  error_log("DB server connection failed: " . $serverConn->connect_error);
  // Provide a minimal fallback so includes don't fatal out — $conn will be null
  $conn = null;
} else {
  // Check if the database exists, create it if it doesn't
  $dbExists = false;
  $res = $serverConn->query("SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = '" . $serverConn->real_escape_string($dbName) . "'");
  if ($res && $res->num_rows > 0) {
    $dbExists = true;
  }

  if (!$dbExists) {
    if (!$serverConn->query("CREATE DATABASE `" . $serverConn->real_escape_string($dbName) . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
      error_log("Failed to create database $dbName: " . $serverConn->error);
    } else {
      error_log("Created missing database: $dbName");
    }
  }

  $serverConn->close();

  // Connect to the actual application database
  $conn = @new mysqli($dbHost, $dbUser, $dbPass, $dbName);
  if ($conn->connect_error) {
    error_log("Connection to database $dbName failed: " . $conn->connect_error);
    $conn = null; // leave as null so code can handle gracefully
  } else {
    $conn->set_charset("utf8mb4");
  }
}

// Safe DB wrappers to avoid fatal errors when $conn is null
function db() {
  global $conn;
  return $conn;
}

function safe_query($sql) {
  $c = db();
  if (!$c) {
    error_log("DB unavailable - query skipped: " . $sql);
    return false;
  }
  return $c->query($sql);
}

function safe_prepare($sql) {
  $c = db();
  if (!$c) {
    error_log("DB unavailable - prepare skipped: " . $sql);
    return false;
  }
  return $c->prepare($sql);
}

// --- CSRF helpers ---
function generate_csrf_token() {
  if (session_status() === PHP_SESSION_NONE) session_start();
  if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
  }
  return $_SESSION['csrf_token'];
}

function csrf_input() {
  $t = htmlspecialchars(generate_csrf_token(), ENT_QUOTES, 'UTF-8');
  return "<input type=\"hidden\" name=\"_csrf\" value=\"$t\">";
}

function verify_csrf() {
  if (session_status() === PHP_SESSION_NONE) session_start();
  $sent = $_POST['_csrf'] ?? $_REQUEST['_csrf'] ?? null;
  if (!$sent) return false;
  return hash_equals($_SESSION['csrf_token'] ?? '', $sent);
}


// Helper function to execute queries safely
function query($sql, $types = '', $params = []) {
  global $conn;
  if ($types && $params) {
    $stmt = safe_prepare($sql);
    if (!$stmt) {
      return false;
    }
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    return $stmt;
  }
  return safe_query($sql);
}

// Initialize database tables if they don't exist
$tables = "
CREATE TABLE IF NOT EXISTS users (
  id INT PRIMARY KEY AUTO_INCREMENT,
  username VARCHAR(100) UNIQUE NOT NULL,
  password VARCHAR(255) NOT NULL,
  role ENUM('admin', 'customer') DEFAULT 'customer',
  email VARCHAR(100),
  full_name VARCHAR(100),
  phone VARCHAR(20),
  address TEXT,
  city VARCHAR(50),
  profile_updated TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS menu_items (
  id INT PRIMARY KEY AUTO_INCREMENT,
  name VARCHAR(100) NOT NULL,
  description TEXT,
  price DECIMAL(10, 2) NOT NULL,
  category VARCHAR(50),
  image_url VARCHAR(255),
  is_available BOOLEAN DEFAULT TRUE,
  stock_quantity INT DEFAULT 0,
  low_stock_alert INT DEFAULT 5,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS orders (
  id INT PRIMARY KEY AUTO_INCREMENT,
  user_id INT NOT NULL,
  status ENUM('pending', 'preparing', 'ready', 'completed', 'cancelled') DEFAULT 'pending',
  total_amount DECIMAL(10, 2) DEFAULT 0,
  order_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  completed_time TIMESTAMP NULL,
  FOREIGN KEY (user_id) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS order_items (
  id INT PRIMARY KEY AUTO_INCREMENT,
  order_id INT NOT NULL,
  menu_item_id INT NOT NULL,
  quantity INT NOT NULL,
  unit_price DECIMAL(10, 2) NOT NULL,
  subtotal DECIMAL(10, 2) NOT NULL,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  FOREIGN KEY (menu_item_id) REFERENCES menu_items(id)
);

CREATE TABLE IF NOT EXISTS audit_log (
  id INT PRIMARY KEY AUTO_INCREMENT,
  user_id INT,
  action VARCHAR(255),
  details TEXT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS password_resets (
  id INT PRIMARY KEY AUTO_INCREMENT,
  user_id INT NOT NULL,
  token VARCHAR(255) UNIQUE NOT NULL,
  expires_at TIMESTAMP NOT NULL,
  used BOOLEAN DEFAULT FALSE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS settings (
  id INT PRIMARY KEY AUTO_INCREMENT,
  setting_key VARCHAR(100) UNIQUE NOT NULL,
  setting_value LONGTEXT,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS coupons (
  id INT PRIMARY KEY AUTO_INCREMENT,
  code VARCHAR(50) UNIQUE NOT NULL,
  description TEXT,
  discount_type ENUM('percentage', 'fixed') DEFAULT 'percentage',
  discount_value DECIMAL(10, 2) NOT NULL,
  min_order_amount DECIMAL(10, 2) DEFAULT 0,
  max_uses INT DEFAULT NULL,
  current_uses INT DEFAULT 0,
  is_active BOOLEAN DEFAULT TRUE,
  expires_at TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS reviews (
  id INT PRIMARY KEY AUTO_INCREMENT,
  user_id INT NOT NULL,
  menu_item_id INT NOT NULL,
  rating INT NOT NULL CHECK (rating >= 1 AND rating <= 5),
  review_text TEXT,
  is_approved BOOLEAN DEFAULT FALSE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (menu_item_id) REFERENCES menu_items(id) ON DELETE CASCADE,
  UNIQUE KEY unique_review (user_id, menu_item_id)
);
";

$sqls = array_filter(array_map('trim', explode(';', $tables)));
foreach ($sqls as $sql) {
  if (!empty($sql)) {
    safe_query($sql);
  }
}

// Helper: ensure a column exists on a table, using INFORMATION_SCHEMA and logging
function ensure_column($table, $column, $definition) {
  global $conn;
  if (!$conn) return false;
  $resdb = safe_query("SELECT DATABASE() AS db");
  $db = $resdb ? $conn->real_escape_string($resdb->fetch_assoc()['db']) : '';
  $tbl = $conn->real_escape_string($table);
  $col = $conn->real_escape_string($column);
  $checkSql = "SELECT COUNT(*) as c FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = '" . $db . "' AND TABLE_NAME = '" . $tbl . "' AND COLUMN_NAME = '" . $col . "'";
  $res = safe_query($checkSql);
  if ($res) {
    $row = $res->fetch_assoc();
    if (empty($row['c'])) {
      $sql = "ALTER TABLE `" . $tbl . "` ADD COLUMN " . $definition;
      if (!safe_query($sql)) {
        error_log("Failed to add column $column on $table: " . ($conn ? $conn->error : 'no connection'));
        return false;
      } else {
        error_log("Added missing column $column on $table");
        return true;
      }
    }
  }
  return true;
}

// Add missing columns if they don't exist (safe checks)
ensure_column('users', 'email', 'email VARCHAR(100)');
ensure_column('users', 'full_name', 'full_name VARCHAR(100)');
ensure_column('users', 'phone', 'phone VARCHAR(20)');
ensure_column('users', 'address', 'address TEXT');
ensure_column('users', 'city', 'city VARCHAR(50)');
ensure_column('users', 'profile_updated', 'profile_updated TIMESTAMP NULL');
ensure_column('orders', 'total_amount', 'total_amount DECIMAL(10, 2) DEFAULT 0');
ensure_column('orders', 'completed_time', 'completed_time TIMESTAMP NULL');
ensure_column('order_items', 'unit_price', 'unit_price DECIMAL(10, 2) NOT NULL DEFAULT 0');
// NOTE: Schema migrations are now handled by bin/migrate.php
// Run: php bin/migrate.php (from the project root)
// This ensures all required tables and columns exist without include-time overhead.

// Utility functions
function log_action($user_id, $action, $details = '') {
  $c = db();
  if (!$c) return false;
  $uid = intval($user_id);
  $act = $c->real_escape_string(trim($action));
  $det = $c->real_escape_string(trim($details));
  $sql = "INSERT INTO audit_log (user_id, action, details) VALUES ($uid, '$act', '$det')";
  return $c->query($sql) ? true : false;
}

function get_user_by_id($id) {
  $stmt = query("SELECT * FROM users WHERE id = ?", 'i', [$id]);
  if ($stmt) {
    $result = $stmt->get_result();
    return $result->fetch_assoc();
  }
  return null;
}

function is_admin() {
  return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

function is_logged_in() {
  return isset($_SESSION['userid']);
}

function require_login() {
  if (!is_logged_in()) {
    header('Location: ../login.php');
    exit();
  }
}

function require_admin() {
  if (!is_logged_in() || !is_admin()) {
    header('Location: ../login.php');
    exit();
  }
}

function require_customer() {
  if (!is_logged_in() || is_admin()) {
    header('Location: ../login.php');
    exit();
  }
}

// Format amount as Philippine Peso
function format_price($amount) {
  return '₱' . number_format((float)$amount, 2);
}

// Generate password reset token
function generate_reset_token($user_id) {
  global $conn;
  $token = bin2hex(random_bytes(32));
  $expires = date('Y-m-d H:i:s', strtotime('+24 hours'));
  
  $stmt = safe_prepare("INSERT INTO password_resets (user_id, token, expires_at) VALUES (?, ?, ?)");
  $stmt->bind_param('iss', $user_id, $token, $expires);
  $stmt->execute();
  $stmt->close();
  
  return $token;
}

// Verify and use reset token
function verify_reset_token($token) {
  global $conn;
  $stmt = safe_prepare("SELECT user_id FROM password_resets WHERE token = ? AND expires_at > NOW() AND used = FALSE LIMIT 1");
  $stmt->bind_param('s', $token);
  $stmt->execute();
  $result = $stmt->get_result();
  $stmt->close();
  return $result->fetch_assoc();
}

// Mark token as used
function mark_token_used($token) {
  global $conn;
  $stmt = safe_prepare("UPDATE password_resets SET used = TRUE WHERE token = ?");
  $stmt->bind_param('s', $token);
  $stmt->execute();
  $stmt->close();
}

// Send password reset email (placeholder - requires mail configuration)
function send_reset_email($email, $reset_link) {
  $subject = "Password Reset - Mist & Bliss Cafe";
  $message = "Click this link to reset your password: " . htmlspecialchars($reset_link) . "\n\n";
  $message .= "This link expires in 24 hours.\n\n";
  $message .= "If you didn't request this, please ignore this email.";
  $headers = "From: noreply@mistblisscafe.local\r\n";
  $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
  
  return mail($email, $subject, $message, $headers);
}

// Get setting value
function get_setting($key, $default = '') {
  global $conn;
  $stmt = safe_prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
  $stmt->bind_param('s', $key);
  $stmt->execute();
  $result = $stmt->get_result();
  $stmt->close();
  
  if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    return $row['setting_value'];
  }
  return $default;
}

// Save setting
function save_setting($key, $value) {
  global $conn;
  $stmt = safe_prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
  $stmt->bind_param('sss', $key, $value, $value);
  $stmt->execute();
  $stmt->close();
  return true;
}

// Get all settings
function get_all_settings() {
  global $conn;
  $result = safe_query("SELECT setting_key, setting_value FROM settings");
  $settings = [];
  while ($row = $result->fetch_assoc()) {
    $settings[$row['setting_key']] = $row['setting_value'];
  }
  return $settings;
}

// Validate and apply coupon
function apply_coupon($code, $order_total) {
  global $conn;
  $code = strtoupper(trim($code));
  
  $stmt = safe_prepare("
    SELECT id, discount_type, discount_value, min_order_amount, max_uses, current_uses, expires_at
    FROM coupons
    WHERE code = ? AND is_active = TRUE AND (expires_at IS NULL OR expires_at > NOW())
  ");
  $stmt->bind_param('s', $code);
  $stmt->execute();
  $result = $stmt->get_result();
  $stmt->close();
  
  if ($result->num_rows === 0) {
    return ['valid' => false, 'message' => 'Invalid or expired coupon code'];
  }
  
  $coupon = $result->fetch_assoc();
  
  if ($coupon['max_uses'] !== null && $coupon['current_uses'] >= $coupon['max_uses']) {
    return ['valid' => false, 'message' => 'Coupon has reached its usage limit'];
  }
  
  if ($order_total < $coupon['min_order_amount']) {
    return ['valid' => false, 'message' => 'Order total must be at least ' . format_price($coupon['min_order_amount'])];
  }
  
  $discount = 0;
  if ($coupon['discount_type'] === 'percentage') {
    $discount = ($order_total * $coupon['discount_value']) / 100;
  } else {
    $discount = $coupon['discount_value'];
  }
  
  return [
    'valid' => true,
    'coupon_id' => $coupon['id'],
    'discount_amount' => $discount,
    'discount_type' => $coupon['discount_type'],
    'discount_value' => $coupon['discount_value'],
    'final_total' => max(0, $order_total - $discount)
  ];
}

// Use coupon (increment usage counter)
function use_coupon($coupon_id) {
  global $conn;
  safe_query("UPDATE coupons SET current_uses = current_uses + 1 WHERE id = $coupon_id");
}

// Review & Rating Functions
function add_review($user_id, $menu_item_id, $rating, $review_text = '') {
  global $conn;
  $stmt = safe_prepare("INSERT INTO reviews (user_id, menu_item_id, rating, review_text) VALUES (?, ?, ?, ?)");
  $stmt->bind_param("iiis", $user_id, $menu_item_id, $rating, $review_text);
  return $stmt->execute();
}

function get_reviews($menu_item_id, $approved_only = true) {
  global $conn;
  $query = "SELECT r.*, u.username, u.full_name FROM reviews r 
            JOIN users u ON r.user_id = u.id 
            WHERE r.menu_item_id = ?";
  if ($approved_only) {
    $query .= " AND r.is_approved = TRUE";
  }
  $query .= " ORDER BY r.created_at DESC";
  $stmt = safe_prepare($query);
  $stmt->bind_param("i", $menu_item_id);
  $stmt->execute();
  return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function get_average_rating($menu_item_id) {
  global $conn;
  $stmt = safe_prepare("SELECT AVG(rating) as avg_rating, COUNT(*) as total_reviews FROM reviews WHERE menu_item_id = ? AND is_approved = TRUE");
  $stmt->bind_param("i", $menu_item_id);
  $stmt->execute();
  $result = $stmt->get_result()->fetch_assoc();
  return [
    'avg_rating' => $result['avg_rating'] ? round($result['avg_rating'], 1) : 0,
    'total_reviews' => (int)$result['total_reviews']
  ];
}

function get_user_review($user_id, $menu_item_id) {
  global $conn;
  $stmt = safe_prepare("SELECT * FROM reviews WHERE user_id = ? AND menu_item_id = ?");
  $stmt->bind_param("ii", $user_id, $menu_item_id);
  $stmt->execute();
  return $stmt->get_result()->fetch_assoc();
}

function approve_review($review_id) {
  global $conn;
  $stmt = safe_prepare("UPDATE reviews SET is_approved = TRUE WHERE id = ?");
  $stmt->bind_param("i", $review_id);
  return $stmt->execute();
}

function delete_review($review_id) {
  global $conn;
  $stmt = safe_prepare("DELETE FROM reviews WHERE id = ?");
  $stmt->bind_param("i", $review_id);
  return $stmt->execute();
}

// Email Notification Functions
function get_email_config() {
  $config = [
    'smtp_host' => get_setting('email_smtp_host', 'localhost'),
    'smtp_port' => get_setting('email_smtp_port', '587'),
    'smtp_user' => get_setting('email_smtp_user', ''),
    'smtp_pass' => get_setting('email_smtp_pass', ''),
    'smtp_crypto' => get_setting('email_smtp_crypto', 'tls'),
    'from_email' => get_setting('email_from_address', 'noreply@mistblisscafe.local'),
    'from_name' => get_setting('email_from_name', 'Mist & Bliss Café'),
    'enabled' => get_setting('email_notifications_enabled', 'false') === 'true',
    'embed_images' => get_setting('email_embed_images', 'false') === 'true'
  ];
  return $config;
}

/**
 * Send email with optional HTML and attachments.
 * Attachments array format: [ ['path'=>'/abs/path.jpg','cid'=>'img1','name'=>'thumb.jpg'], ... ]
 */
function send_email($recipient_email, $recipient_name, $subject, $message, $is_html = false, $attachments = [], $force = false) {
  $config = get_email_config();
  if (!$config['enabled'] && !$force) {
    error_log("Email notifications disabled. Would have sent to: " . $recipient_email);
    return false;
  }

  // If Composer autoload is available, include it so PHPMailer can be used if installed
  $composer_autoload = __DIR__ . '/../vendor/autoload.php';
  if (is_file($composer_autoload)) {
    @require_once $composer_autoload;
  }

  // Prefer PHPMailer when available and SMTP host is set
  $pmClass = '\\PHPMailer\\PHPMailer\\PHPMailer';
  if (class_exists($pmClass) && !empty($config['smtp_host'])) {
    try {
      $mail = new $pmClass(true);
      // Use SMTP if host is provided
      $mail->isSMTP();
      $mail->Host = $config['smtp_host'];
      $mail->Port = intval($config['smtp_port'] ?? 587);
      $smtp_crypto = strtolower($config['smtp_crypto'] ?? 'tls');
      if ($smtp_crypto === 'ssl') {
        $mail->SMTPSecure = 'ssl';
      } elseif ($smtp_crypto === 'tls') {
        $mail->SMTPSecure = 'tls';
      }
      $mail->SMTPAuth = !empty($config['smtp_user']);
      if ($mail->SMTPAuth) {
        $mail->Username = $config['smtp_user'];
        $mail->Password = $config['smtp_pass'];
      }

      $mail->setFrom($config['from_email'], $config['from_name']);
      $mail->addAddress($recipient_email, $recipient_name);
      $mail->Subject = $subject;
      if ($is_html) { $mail->isHTML(true); $mail->Body = $message; $mail->AltBody = strip_tags($message); }
      else { $mail->isHTML(false); $mail->Body = $message; }

      // Attachments: inline images (cid) or regular attachments
      foreach ($attachments as $att) {
        if (empty($att['path']) || !is_file($att['path'])) continue;
        $name = $att['name'] ?? basename($att['path']);
        if (!empty($att['cid'])) {
          // addEmbeddedImage($path, $cid, $name)
          $mail->addEmbeddedImage($att['path'], $att['cid'], $name);
        } else {
          $mail->addAttachment($att['path'], $name);
        }
      }

      $sent = $mail->send();
      if ($sent) error_log("PHPMailer sent to: " . $recipient_email); else error_log("PHPMailer failed to send to: " . $recipient_email);
      return (bool)$sent;
    } catch (\Exception $e) {
      error_log("PHPMailer exception: " . $e->getMessage());
      // fall back to mail()
    }
  } elseif (!empty($config['smtp_host']) && !class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
    error_log('SMTP settings present but PHPMailer not installed. Install via `composer require phpmailer/phpmailer` for SMTP support. Falling back to mail()');
  }

  $eol = "\r\n";
  $from_header = "From: " . $config['from_name'] . " <" . $config['from_email'] . ">";
  $headers = $from_header . $eol;
  $headers .= "Reply-To: " . $config['from_email'] . $eol;

  // No attachments, plain text
  if (!$is_html && empty($attachments)) {
    $headers .= "Content-Type: text/plain; charset=UTF-8" . $eol;
    $result = @mail($recipient_email, $subject, $message, $headers);
    if ($result) error_log("Email sent to: " . $recipient_email); else error_log("Failed to send email to: " . $recipient_email);
    return $result;
  }

  // Build multipart body
  $mixed_boundary = '=_mix_' . md5(uniqid((string)time(), true));
  $alt_boundary = '=_alt_' . md5(uniqid((string)time(), true));

  $headers .= "MIME-Version: 1.0" . $eol;
  $headers .= "Content-Type: multipart/mixed; boundary=\"$mixed_boundary\"" . $eol . $eol;

  // multipart/alternative part (plain text + html)
  $body = "--$mixed_boundary" . $eol;
  $body .= "Content-Type: multipart/alternative; boundary=\"$alt_boundary\"" . $eol . $eol;

  // Plain text part
  $body .= "--$alt_boundary" . $eol;
  $body .= "Content-Type: text/plain; charset=UTF-8" . $eol . $eol;
  $body .= $message . $eol . $eol;

  // HTML part
  $body .= "--$alt_boundary" . $eol;
  $body .= "Content-Type: text/html; charset=UTF-8" . $eol . $eol;
  $html = $is_html ? $message : nl2br(htmlspecialchars($message));
  $body .= $html . $eol . $eol;
  $body .= "--$alt_boundary--" . $eol;

  // Attach files (inline images)
  foreach ($attachments as $att) {
    if (empty($att['path']) || !is_file($att['path'])) continue;
    $filedata = @file_get_contents($att['path']);
    if ($filedata === false) continue;
    $b64 = chunk_split(base64_encode($filedata));
    $fname = $att['name'] ?? basename($att['path']);
    $ext = strtolower(pathinfo($att['path'], PATHINFO_EXTENSION));
    $ctype = ($ext === 'png') ? 'image/png' : (($ext === 'webp') ? 'image/webp' : 'image/jpeg');
    $cid_header = !empty($att['cid']) ? "Content-ID: <" . $att['cid'] . ">" . $eol : '';

    $body .= "--$mixed_boundary" . $eol;
    $body .= "Content-Type: $ctype; name=\"$fname\"" . $eol;
    $body .= "Content-Transfer-Encoding: base64" . $eol;
    $body .= $cid_header;
    $body .= "Content-Disposition: inline; filename=\"$fname\"" . $eol . $eol;
    $body .= $b64 . $eol . $eol;
  }

  $body .= "--$mixed_boundary--";

  $result = @mail($recipient_email, $subject, $body, $headers);
  if ($result) error_log("Email sent to: " . $recipient_email); else error_log("Failed to send email to: " . $recipient_email);
  return $result;
}

function send_order_confirmation($user_id, $order_id) {
  global $conn;
  
  $config = get_email_config();
  if (!$config['enabled']) return false;
  
  // Get user and order details
  $user = get_user_by_id($user_id);
  if (!$user || !$user['email']) return false;
  
  $stmt = safe_prepare("SELECT * FROM orders WHERE id = ? AND user_id = ?");
  $stmt->bind_param("ii", $order_id, $user_id);
  $stmt->execute();
  $order = $stmt->get_result()->fetch_assoc();
  
  if (!$order) return false;
  
  $subject = "Order Confirmation #" . $order_id . " - Mist & Bliss Café";
  $message = "Dear " . htmlspecialchars($user['full_name'] ?? $user['username']) . ",\n\n";
  $message .= "Your order has been received and is being prepared!\n\n";
  $message .= "Order Details:\n";
  $message .= "Order ID: #" . $order_id . "\n";
  $message .= "Total Amount: " . format_price($order['total_amount']) . "\n";
  $message .= "Status: " . ucfirst($order['status']) . "\n\n";
  // Append ordered items with optional image links (thumb preferred)
  $items_stmt = safe_prepare("SELECT oi.qty, oi.unit_price, mi.name, COALESCE(mi.image_thumb_url, mi.image_url) as img FROM order_items oi JOIN menu_items mi ON oi.menu_item_id = mi.id WHERE oi.order_id = ?");
  if ($items_stmt) {
    $items_stmt->bind_param("i", $order_id);
    $items_stmt->execute();
    $res = $items_stmt->get_result();
    if ($res && $res->num_rows > 0) {
      $message .= "Items:\n";
      while ($row = $res->fetch_assoc()) {
        $line = " - " . $row['qty'] . " x " . $row['name'] . " (" . format_price($row['unit_price']) . ")";
        if (!empty($row['img'])) {
          // Convert to absolute URL if relative
          $img = $row['img'];
          if (strpos($img, 'http') !== 0) {
            $base = rtrim((isset($_SERVER['REQUEST_SCHEME']) ? $_SERVER['REQUEST_SCHEME'] : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost')), '/');
            $img = $base . '/' . ltrim($img, '/');
          }
          $line .= " - Image: " . $img;
        }
        $message .= $line . "\n";
      }
      $message .= "\n";
    }
    $items_stmt->close();
  }
  $message .= "We'll notify you when your order is ready for pickup.\n\n";
  $message .= "Thank you for your order!\n";
  $message .= "Mist & Bliss Café Team";
  
  // If embedding images in emails is enabled, try to build an HTML version with inline thumbnails
  if ($config['embed_images']) {
    $attachments = [];
    $items_stmt = safe_prepare("SELECT oi.qty, oi.unit_price, mi.name, mi.image_thumb_url, mi.image_url FROM order_items oi JOIN menu_items mi ON oi.menu_item_id = mi.id WHERE oi.order_id = ?");
    $html_items = '';
    if ($items_stmt) {
      $items_stmt->bind_param('i', $order_id);
      $items_stmt->execute();
      $res = $items_stmt->get_result();
      $i = 0;
      while ($r = $res->fetch_assoc()) {
        $name = htmlspecialchars($r['name']);
        $qty = intval($r['qty']);
        $price = format_price($r['unit_price']);
        $html_items .= "<li>$qty × $name ($price)";
        $img = !empty($r['image_thumb_url']) ? $r['image_thumb_url'] : (!empty($r['image_url']) ? $r['image_url'] : '');
        if (!empty($img)) {
          $img_path = __DIR__ . '/../' . ltrim($img, '/');
          if (is_file($img_path)) {
            $cid = 'img' . (++$i) . '@mistbliss';
            $attachments[] = ['path' => $img_path, 'cid' => $cid, 'name' => basename($img_path)];
            $html_items .= "<br><img src=\"cid:$cid\" style=\"max-width:120px;display:block; margin-top:6px;\">";
          } else {
            $base = rtrim((isset($_SERVER['REQUEST_SCHEME']) ? $_SERVER['REQUEST_SCHEME'] : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost')), '/');
            $html_items .= "<br><a href=\"$base/" . ltrim($img, '/') . "\">View Image</a>";
          }
        }
        $html_items .= "</li>";
      }
      $items_stmt->close();
    }

    if (!empty($html_items)) {
      $html = "<p>Dear " . htmlspecialchars($user['full_name'] ?? $user['username']) . ",</p>";
      $html .= "<p>Your order has been received and is being prepared!</p>";
      $html .= "<p><strong>Order Details:</strong></p>";
      $html .= "<ul>";
      $html .= "<li>Order ID: #$order_id</li>";
      $html .= "<li>Total Amount: " . format_price($order['total_amount']) . "</li>";
      $html .= "<li>Status: " . ucfirst($order['status']) . "</li>";
      $html .= "</ul>";
      $html .= "<p><strong>Items:</strong></p><ul>$html_items</ul>";
      $html .= "<p>We'll notify you when your order is ready for pickup.</p>";
      $html .= "<p>Thank you!<br>Mist & Bliss Café Team</p>";
      return send_email($user['email'], $user['full_name'] ?? $user['username'], $subject, $html, true, $attachments);
    }
  }

  // Fallback: send plain text email
  return send_email($user['email'], $user['full_name'] ?? $user['username'], $subject, $message);
}

function send_order_status_update($user_id, $order_id, $new_status) {
  global $conn;
  
  $config = get_email_config();
  if (!$config['enabled']) return false;
  
  // Get user and order details
  $user = get_user_by_id($user_id);
  if (!$user || !$user['email']) return false;
  
  $stmt = safe_prepare("SELECT * FROM orders WHERE id = ? AND user_id = ?");
  $stmt->bind_param("ii", $order_id, $user_id);
  $stmt->execute();
  $order = $stmt->get_result()->fetch_assoc();
  
  if (!$order) return false;
  
  $status_messages = [
    'preparing' => 'Your order is now being prepared by our team.',
    'ready' => 'Great news! Your order is ready for pickup. Please come to the counter to collect your order.',
    'completed' => 'Thank you for your order! We hope you enjoyed it.',
    'cancelled' => 'Your order has been cancelled.'
  ];
  
  $subject = "Order Update: #" . $order_id . " is " . ucfirst($new_status);
  $message = "Dear " . htmlspecialchars($user['full_name'] ?? $user['username']) . ",\n\n";
  $message .= $status_messages[$new_status] ?? "Your order status has been updated.\n\n";
  $message .= "Order ID: #" . $order_id . "\n";
  $message .= "Status: " . ucfirst($new_status) . "\n";
  $message .= "Total Amount: " . format_price($order['total_amount']) . "\n\n";
  // Include ordered items + image links for clarity
  $items_stmt = safe_prepare("SELECT oi.qty, oi.unit_price, mi.name, COALESCE(mi.image_thumb_url, mi.image_url) as img FROM order_items oi JOIN menu_items mi ON oi.menu_item_id = mi.id WHERE oi.order_id = ?");
  if ($items_stmt) {
    $items_stmt->bind_param("i", $order_id);
    $items_stmt->execute();
    $res = $items_stmt->get_result();
    if ($res && $res->num_rows > 0) {
      $message .= "Items:\n";
      while ($row = $res->fetch_assoc()) {
        $line = " - " . $row['qty'] . " x " . $row['name'] . " (" . format_price($row['unit_price']) . ")";
        if (!empty($row['img'])) {
          $img = $row['img'];
          if (strpos($img, 'http') !== 0) {
            $base = rtrim((isset($_SERVER['REQUEST_SCHEME']) ? $_SERVER['REQUEST_SCHEME'] : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost')), '/');
            $img = $base . '/' . ltrim($img, '/');
          }
          $line .= " - Image: " . $img;
        }
        $message .= $line . "\n";
      }
      $message .= "\n";
    }
    $items_stmt->close();
  }
  $message .= "Thank you for choosing Mist & Bliss Café!\n";
  $message .= "Mist & Bliss Café Team";
  
  // If embedding images in emails is enabled, try to build an HTML version with inline thumbnails
  if ($config['embed_images']) {
    $attachments = [];
    $items_stmt = safe_prepare("SELECT oi.qty, oi.unit_price, mi.name, mi.image_thumb_url, mi.image_url FROM order_items oi JOIN menu_items mi ON oi.menu_item_id = mi.id WHERE oi.order_id = ?");
    $html_items = '';
    if ($items_stmt) {
      $items_stmt->bind_param('i', $order_id);
      $items_stmt->execute();
      $res = $items_stmt->get_result();
      $i = 0;
      while ($r = $res->fetch_assoc()) {
        $name = htmlspecialchars($r['name']);
        $qty = intval($r['qty']);
        $price = format_price($r['unit_price']);
        $html_items .= "<li>$qty × $name ($price)";
        $img = !empty($r['image_thumb_url']) ? $r['image_thumb_url'] : (!empty($r['image_url']) ? $r['image_url'] : '');
        if (!empty($img)) {
          $img_path = __DIR__ . '/../' . ltrim($img, '/');
          if (is_file($img_path)) {
            $cid = 'img' . (++$i) . '@mistbliss';
            $attachments[] = ['path' => $img_path, 'cid' => $cid, 'name' => basename($img_path)];
            $html_items .= "<br><img src=\"cid:$cid\" style=\"max-width:120px;display:block; margin-top:6px;\">";
          } else {
            $base = rtrim((isset($_SERVER['REQUEST_SCHEME']) ? $_SERVER['REQUEST_SCHEME'] : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost')), '/');
            $html_items .= "<br><a href=\"$base/" . ltrim($img, '/') . "\">View Image</a>";
          }
        }
        $html_items .= "</li>";
      }
      $items_stmt->close();
    }

    if (!empty($html_items)) {
      $html = "<p>Dear " . htmlspecialchars($user['full_name'] ?? $user['username']) . ",</p>";
      $html .= "<p>" . ($status_messages[$new_status] ?? "Your order status has been updated.") . "</p>";
      $html .= "<p><strong>Order ID:</strong> #$order_id<br><strong>Status:</strong> " . ucfirst($new_status) . "<br><strong>Total:</strong> " . format_price($order['total_amount']) . "</p>";
      $html .= "<p><strong>Items:</strong></p><ul>$html_items</ul>";
      $html .= "<p>Thank you!<br>Mist & Bliss Café Team</p>";
      return send_email($user['email'], $user['full_name'] ?? $user['username'], $subject, $html, true, $attachments);
    }
  }

  // Fallback: send plain text email
  return send_email($user['email'], $user['full_name'] ?? $user['username'], $subject, $message);
}

function send_coupon_reminder($user_email, $user_name, $coupon_code, $discount_value) {
  $config = get_email_config();
  if (!$config['enabled']) return false;
  
  $subject = "Limited Time Offer! Use Coupon Code: " . $coupon_code;
  $message = "Dear " . htmlspecialchars($user_name) . ",\n\n";
  $message .= "We have a special offer just for you!\n\n";
  $message .= "Coupon Code: " . $coupon_code . "\n";
  $message .= "Discount: " . $discount_value . "\n\n";
  $message .= "Don't miss out! Visit us today and use this code at checkout.\n\n";
  $message .= "Thank you for being a valued customer!\n";
  $message .= "Mist & Bliss Café Team";
  
  return send_email($user_email, $user_name, $subject, $message);
}

// (send_email implementation above now replaces the old simple mail wrapper)
?>