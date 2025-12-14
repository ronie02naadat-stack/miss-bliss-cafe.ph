<?php
// Shared customer navigation — include from `customer/` pages
$items = [
  'dashboard2.php' => '🏠 Home',
  'order.php' => '🛒 Order',
  'myorders.php' => '📦 My Orders',
  'browse_reviews.php' => '⭐ Reviews',
  'profile.php' => '👤 Profile',
];
$current = basename($_SERVER['PHP_SELF'] ?? '');
?>
<nav class="customer-nav">
  <?php foreach ($items as $file => $label):
    $isActive = ($file === $current);
    $cls = $isActive ? 'active' : '';
  ?>
    <a href="<?= $file ?>" class="<?= $cls ?>"><?= $label ?></a>
  <?php endforeach; ?>

  <a href="../logout.php" class="logout-link">🚪 Logout</a>
</nav>
