<?php
// Reusable alert include. Reads common variables and outputs standardized alerts.
// Supports: $success, $message, $error and also checks session flash vars when present.
if (session_status() === PHP_SESSION_NONE) session_start();

// If page didn't set $message/$error directly, consume session flash vars if available
if (empty($message) && !empty($_SESSION['message'])) { $message = $_SESSION['message']; unset($_SESSION['message']); }
if (empty($error) && !empty($_SESSION['error'])) { $error = $_SESSION['error']; unset($_SESSION['error']); }

if (!empty($success) || !empty($message) || !empty($error)):
  // Prefer $success over $message for positive messages
  if (!empty($success)):
?>
  <div class="alert alert-success">✓ <?= htmlspecialchars($success) ?></div>
<?php
  elseif (!empty($message)):
?>
  <div class="alert alert-success">✓ <?= htmlspecialchars($message) ?></div>
<?php
  elseif (!empty($error)):
?>
  <div class="alert alert-error">✗ <?= htmlspecialchars($error) ?></div>
<?php
  endif;
endif;
