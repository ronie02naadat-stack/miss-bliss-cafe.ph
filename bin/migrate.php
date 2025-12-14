<?php
/**
 * Database Migration Script
 * Run from CLI: php bin/migrate.php
 * Applies schema changes and ensures required tables/columns exist.
 */

require_once(dirname(__DIR__) . '/config.php');

echo "[Migrate] Starting database migrations...\n";

$conn = db();
if (!$conn) {
  echo "[ERROR] Could not connect to database.\n";
  exit(1);
}

// List of required tables and their definitions
$migrations = [
  'users' => [
    'sql' => "CREATE TABLE IF NOT EXISTS users (
      id INT AUTO_INCREMENT PRIMARY KEY,
      username VARCHAR(50) UNIQUE NOT NULL,
      email VARCHAR(100) UNIQUE NOT NULL,
      password VARCHAR(255) NOT NULL,
      role ENUM('admin', 'customer') DEFAULT 'customer',
      phone VARCHAR(20),
      address TEXT,
      is_active TINYINT DEFAULT 1,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci",
    'columns' => [
      'created_at' => 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP',
    ]
  ],
  'menu_items' => [
    'sql' => "CREATE TABLE IF NOT EXISTS menu_items (
      id INT AUTO_INCREMENT PRIMARY KEY,
      name VARCHAR(255) NOT NULL,
      description TEXT,
      price DECIMAL(10, 2) NOT NULL,
      category VARCHAR(50),
      is_available TINYINT DEFAULT 1,
      image_url VARCHAR(500),
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
  ],
  'orders' => [
    'sql' => "CREATE TABLE IF NOT EXISTS orders (
      id INT AUTO_INCREMENT PRIMARY KEY,
      user_id INT,
      status ENUM('pending', 'preparing', 'ready', 'completed', 'cancelled') DEFAULT 'pending',
      delivery_status ENUM('pending', 'out_for_delivery', 'delivered', 'failed') DEFAULT 'pending',
      total DECIMAL(10, 2),
      total_amount DECIMAL(10,2),
      notes TEXT,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      FOREIGN KEY(user_id) REFERENCES users(id)
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
  ],
  'order_items' => [
    'sql' => "CREATE TABLE IF NOT EXISTS order_items (
      id INT AUTO_INCREMENT PRIMARY KEY,
      order_id INT NOT NULL,
      menu_item_id INT NOT NULL,
      quantity INT DEFAULT 1,
      price DECIMAL(10, 2),
      unit_price DECIMAL(10,2),
      subtotal DECIMAL(10,2),
      FOREIGN KEY(order_id) REFERENCES orders(id),
      FOREIGN KEY(menu_item_id) REFERENCES menu_items(id)
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
  ],
  'reviews' => [
    'sql' => "CREATE TABLE IF NOT EXISTS reviews (
      id INT AUTO_INCREMENT PRIMARY KEY,
      order_id INT,
      user_id INT,
      rating INT DEFAULT 5,
      comment TEXT,
      is_approved TINYINT DEFAULT 0,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      FOREIGN KEY(order_id) REFERENCES orders(id),
      FOREIGN KEY(user_id) REFERENCES users(id)
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
  ],
  'coupons' => [
    'sql' => "CREATE TABLE IF NOT EXISTS coupons (
      id INT AUTO_INCREMENT PRIMARY KEY,
      code VARCHAR(50) UNIQUE NOT NULL,
      discount DECIMAL(10, 2),
      discount_percent DECIMAL(5, 2),
      expiry_date DATE,
      is_active TINYINT DEFAULT 1,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
  ],
  'inventory' => [
    'sql' => "CREATE TABLE IF NOT EXISTS inventory (
      id INT AUTO_INCREMENT PRIMARY KEY,
      menu_item_id INT,
      quantity INT DEFAULT 0,
      unit VARCHAR(50),
      reorder_level INT DEFAULT 10,
      last_updated TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      FOREIGN KEY(menu_item_id) REFERENCES menu_items(id)
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
  ],
  'audit_log' => [
    'sql' => "CREATE TABLE IF NOT EXISTS audit_log (
      id INT AUTO_INCREMENT PRIMARY KEY,
      user_id INT,
      action VARCHAR(100),
      details TEXT,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      FOREIGN KEY(user_id) REFERENCES users(id)
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
  ]
];

// Execute migrations
$count = 0;
foreach ($migrations as $table => $def) {
  // Create table
  if ($conn->query($def['sql'])) {
    echo "[OK] Table '$table' exists.\n";
    $count++;
  } else {
    echo "[WARN] Could not create table '$table': " . $conn->error . "\n";
  }
  
  // Add missing columns
  if (isset($def['columns'])) {
    foreach ($def['columns'] as $col => $colDef) {
      $check = $conn->query("SELECT COUNT(*) as c FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table' AND COLUMN_NAME = '$col'");
      $row = $check ? $check->fetch_assoc() : null;
      if ($row && $row['c'] == 0) {
        if ($conn->query("ALTER TABLE $table ADD COLUMN $col $colDef")) {
          echo "[OK] Added column '$col' to '$table'.\n";
        } else {
          echo "[WARN] Could not add column '$col' to '$table': " . $conn->error . "\n";
        }
      }
    }
  }
}

// Post-migration compatibility checks: ensure commonly-used columns exist
$extras = [
  'orders' => [
    'total_amount' => 'DECIMAL(10,2)',
    'notes' => 'TEXT',
    'delivery_status' => "ENUM('pending', 'out_for_delivery', 'delivered', 'failed') DEFAULT 'pending'"
  ],
  'order_items' => [
    'unit_price' => 'DECIMAL(10,2)',
    'subtotal' => 'DECIMAL(10,2)'
  ]
];
foreach ($extras as $table => $cols) {
  foreach ($cols as $col => $defn) {
    $check = $conn->query("SELECT COUNT(*) as c FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table' AND COLUMN_NAME = '$col'");
    $row = $check ? $check->fetch_assoc() : null;
    if ($row && $row['c'] == 0) {
      if ($conn->query("ALTER TABLE $table ADD COLUMN $col $defn")) {
        echo "[OK] Added compatibility column '$col' to '$table'.\n";
        // If adding total_amount, try copy from legacy 'total' if present and null
        if ($table === 'orders' && $col === 'total_amount') {
          $conn->query("UPDATE orders SET total_amount = total WHERE total_amount IS NULL AND total IS NOT NULL");
        }
      } else {
        echo "[WARN] Could not add compatibility column '$col' to '$table': " . $conn->error . "\n";
      }
    }
  }
}

echo "\n[Done] Migration complete. ($count tables processed)\n";
?>
