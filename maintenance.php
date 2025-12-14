<?php
include('config.php');

// This script ensures all tables have the correct schema
echo "<h2>Database Maintenance</h2>";

// Check and fix orders table
$result = safe_query("SHOW COLUMNS FROM orders LIKE 'total_amount'");
if ($result && $result->num_rows == 0) {
  safe_query("ALTER TABLE orders ADD COLUMN total_amount DECIMAL(10, 2) DEFAULT 0");
  echo "✓ Added total_amount column to orders<br>";
}

$result = safe_query("SHOW COLUMNS FROM orders LIKE 'completed_time'");
if ($result && $result->num_rows == 0) {
  safe_query("ALTER TABLE orders ADD COLUMN completed_time TIMESTAMP NULL");
  echo "✓ Added completed_time column to orders<br>";
}

// Check and fix order_items table
$result = safe_query("SHOW COLUMNS FROM order_items LIKE 'unit_price'");
if ($result && $result->num_rows == 0) {
  safe_query("ALTER TABLE order_items ADD COLUMN unit_price DECIMAL(10, 2) NOT NULL DEFAULT 0");
  echo "✓ Added unit_price column to order_items<br>";
}

$result = safe_query("SHOW COLUMNS FROM order_items LIKE 'subtotal'");
if ($result && $result->num_rows == 0) {
  safe_query("ALTER TABLE order_items ADD COLUMN subtotal DECIMAL(10, 2) NOT NULL DEFAULT 0");
  echo "✓ Added subtotal column to order_items<br>";
}

// Check and fix menu_items table
$result = safe_query("SHOW COLUMNS FROM menu_items LIKE 'category'");
if ($result && $result->num_rows == 0) {
  safe_query("ALTER TABLE menu_items ADD COLUMN category VARCHAR(50)");
  echo "✓ Added category column to menu_items<br>";
}

$result = safe_query("SHOW COLUMNS FROM menu_items LIKE 'image_url'");
if ($result && $result->num_rows == 0) {
  safe_query("ALTER TABLE menu_items ADD COLUMN image_url VARCHAR(255)");
  echo "✓ Added image_url column to menu_items<br>";
}

$result = safe_query("SHOW COLUMNS FROM menu_items LIKE 'is_available'");
if ($result && $result->num_rows == 0) {
  safe_query("ALTER TABLE menu_items ADD COLUMN is_available BOOLEAN DEFAULT TRUE");
  echo "✓ Added is_available column to menu_items<br>";
}

// Check audit_log table
$result = safe_query("SHOW TABLES LIKE 'audit_log'");
if ($result && $result->num_rows == 0) {
  safe_query(
    "CREATE TABLE audit_log (
      id INT PRIMARY KEY AUTO_INCREMENT,
      user_id INT,
      action VARCHAR(255),
      details TEXT,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )"
  );
  echo "✓ Created audit_log table<br>";
}

// Ensure all orders have valid status values
$invalid_statuses = safe_query("SELECT DISTINCT status FROM orders WHERE status NOT IN ('pending', 'preparing', 'ready', 'completed', 'cancelled')");
if ($invalid_statuses && $invalid_statuses->num_rows > 0) {
  // Convert any invalid statuses to 'pending'
  safe_query("UPDATE orders SET status = 'pending' WHERE status NOT IN ('pending', 'preparing', 'ready', 'completed', 'cancelled')");
  echo "✓ Fixed invalid order statuses<br>";
}

// Update status column to accept all required values
$statusCheck = safe_query("SHOW COLUMNS FROM orders LIKE 'status'");
if ($statusCheck && $statusCheck->num_rows > 0) {
  $row = $statusCheck->fetch_assoc();
  // Check if it's an ENUM with limited values and update if needed
  if (strpos($row['Type'], 'enum') !== false) {
    // Convert ENUM to VARCHAR with check constraint
    safe_query("ALTER TABLE orders MODIFY COLUMN status VARCHAR(50) DEFAULT 'pending'");
    echo "✓ Updated status column to accept all status values<br>";
  }
}

// Ensure default admin user exists
$adminCheck = safe_query("SELECT id FROM users WHERE username = 'admin' LIMIT 1");
if ($adminCheck && $adminCheck->num_rows == 0) {
  // Generate a secure random password
  $adminPass = bin2hex(random_bytes(8)); // 16-char hex string, e.g., "a7f3e8b2c9d1f4e5"
  $hash = password_hash($adminPass, PASSWORD_DEFAULT);
  $stmt = safe_prepare("INSERT INTO users (username, password, role) VALUES (?, ?, ?)");
  $role = 'admin';
  if ($stmt) {
    $stmt->bind_param('sss', $defaultAdminUser, $hash, $role);
    $defaultAdminUser = 'admin';
    $stmt->execute();
    $stmt->close();
    echo "<div style='background:#e8f5e9; padding:1rem; border-left: 4px solid #4caf50; margin:1rem 0;'>";
    echo "✓ <strong>Created default admin account</strong><br>";
    echo "Username: <code>admin</code><br>";
    echo "Password: <code>" . htmlspecialchars($adminPass) . "</code><br>";
    echo "<small style='color:#d32f2f;'><strong>⚠️ Store this password securely.</strong> You will not see it again.</small>";
    echo "</div>";
  }
}

// Ensure a sample customer exists
$custCheck = safe_query("SELECT id FROM users WHERE username = 'customer' LIMIT 1");
if ($custCheck && $custCheck->num_rows == 0) {
  // Generate a secure random password
  $custPass = bin2hex(random_bytes(8));
  $hash = password_hash($custPass, PASSWORD_DEFAULT);
  $stmt = safe_prepare("INSERT INTO users (username, password, role) VALUES (?, ?, ?)");
  $role = 'customer';
  if ($stmt) {
    $stmt->bind_param('sss', $defaultCustUser, $hash, $role);
    $defaultCustUser = 'customer';
    $stmt->execute();
    $stmt->close();
    echo "<div style='background:#e3f2fd; padding:1rem; border-left: 4px solid #2196f3; margin:1rem 0;'>";
    echo "✓ <strong>Created sample customer account</strong><br>";
    echo "Username: <code>customer</code><br>";
    echo "Password: <code>" . htmlspecialchars($custPass) . "</code><br>";
    echo "<small style='color:#666;'>Use this for testing. Store the password securely.</small>";
    echo "</div>";
  }
}

echo "<h3>Database is now up to date!</h3>";
echo "<p><a href='login.php'>← Back to Login</a></p>";
?>
