<?php
include('../config.php');

// If already logged in as rider, redirect to dashboard
if (isset($_SESSION['userid']) && isset($_SESSION['is_rider']) && $_SESSION['is_rider']) {
  header('Location: dashboard.php');
  exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!verify_csrf()) {
    $error = 'Invalid CSRF token. Please try again.';
  } else {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (!empty($username) && !empty($password)) {
      // Check if user exists and is a rider
      $stmt = safe_prepare("SELECT id, password FROM users WHERE username = ? AND role = 'rider'");
      if ($stmt) {
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
          $user = $result->fetch_assoc();
          if (password_verify($password, $user['password'])) {
            $_SESSION['userid'] = $user['id'];
            $_SESSION['username'] = $username;
            $_SESSION['is_rider'] = true;
            $_SESSION['role'] = 'rider';
            header('Location: dashboard.php');
            exit;
          } else {
            $error = 'Invalid password.';
          }
        } else {
          $error = 'Rider account not found.';
        }
        $stmt->close();
      }
    } else {
      $error = 'Please enter both username and password.';
    }
  }
}
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Rider Login - Mist & Bliss Cafe</title>
  <link rel="stylesheet" href="../assets/style.css">
  <style>
    .rider-login-container { max-width: 400px; margin: 5rem auto; padding: 2rem; border: 1px solid #ddd; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
    .rider-login-title { text-align: center; font-size: 28px; margin-bottom: 2rem; color: #111827; }
    .form-group { margin-bottom: 1rem; }
    .form-group label { display: block; margin-bottom: 0.5rem; font-weight: 600; }
    .form-group input { width: 100%; padding: 0.75rem; border: 1px solid #ddd; border-radius: 4px; font-size: 1rem; }
    .form-group input:focus { outline: none; border-color: #3B82F6; box-shadow: 0 0 0 3px rgba(59,130,246,0.1); }
    .btn-login { width: 100%; padding: 0.75rem; background: #3B82F6; color: white; border: none; border-radius: 4px; font-size: 1rem; font-weight: 600; cursor: pointer; }
    .btn-login:hover { background: #2563EB; }
    .error { color: #DC2626; margin-bottom: 1rem; text-align: center; }
    .back-link { text-align: center; margin-top: 1rem; }
    .back-link a { color: #3B82F6; text-decoration: none; }
  </style>
</head>
<body>
  <div class="rider-login-container">
    <h1 class="rider-login-title">🚴 Rider Login</h1>
    
    <?php if (!empty($error)): ?>
      <div class="error">⚠️ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST">
      <?= csrf_input() ?>
      <div class="form-group">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" placeholder="Enter your username" required>
      </div>

      <div class="form-group">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" placeholder="Enter your password" required>
      </div>

      <button type="submit" class="btn-login">Login</button>
    </form>

    <div class="back-link">
      <a href="../login.php">← Back to Customer Login</a>
    </div>
  </div>
</body>
</html>
