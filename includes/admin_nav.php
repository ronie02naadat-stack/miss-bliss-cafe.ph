<?php
// Shared admin navigation — include this from files inside `admin/` directory
// Marks the current page as active and places Logout at the bottom.
// Usage: include __DIR__ . '/../includes/admin_nav.php' from admin/*.php

$items = [
  'dashboard.php' => '📊 Dashboard',
  'menu.php' => '📋 Menu',
  'orders.php' => '📦 Orders',
  'inventory.php' => '📦 Inventory',
  'reports.php' => '📈 Reports',
  'audit_log.php' => '📋 Audit Log',
  'coupons.php' => '🎟️ Coupons',
  'users.php' => '👥 Users',
  'reviews.php' => '⭐ Reviews',
  'settings.php' => '⚙️ Settings',
  'reconcile_orders.php' => '🔧 Reconcile',
];

$current = basename($_SERVER['PHP_SELF'] ?? '') ;
?>
<nav class="admin-nav">
  <?php foreach ($items as $file => $label):
    $isActive = ($file === $current);
    $cls = $isActive ? 'active' : '';
  ?>
    <a href="<?= $file ?>" class="<?= $cls ?>"><?= $label ?></a>
  <?php endforeach; ?>

  <a href="../logout.php" class="logout-link">🚪 Logout</a>
</nav>
