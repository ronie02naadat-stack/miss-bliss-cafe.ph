<?php
include('../config.php');

// If already logged in as kitchen staff, redirect to dashboard
if (isset($_SESSION['userid']) && isset($_SESSION['is_kitchen']) && $_SESSION['is_kitchen']) {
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
      // Check if user exists and is kitchen staff
      $stmt = safe_prepare("SELECT id, password FROM users WHERE username = ? AND role = 'kitchen'");
      if ($stmt) {
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
          $user = $result->fetch_assoc();
          if (password_verify($password, $user['password'])) {
            $_SESSION['userid'] = $user['id'];
            $_SESSION['username'] = $username;
            $_SESSION['is_kitchen'] = true;
            $_SESSION['role'] = 'kitchen';
            header('Location: dashboard.php');
            exit;
          } else {
            $error = 'Invalid password.';
          }
        } else {
          $error = 'Kitchen staff account not found.';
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
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Kitchen Staff Login - Mist & Bliss Cafe</title>
  <link rel="stylesheet" href="../assets/style.css">
  <style>
    .login-container {
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 2rem;
      background: linear-gradient(135deg, #f5f5f5 0%, #e8e8e8 100%);
    }

    .login-wrapper {
      background: white;
      border-radius: 12px;
      box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15);
      padding: 3rem 2.5rem;
      max-width: 420px;
      width: 100%;
      border: 1px solid #e0e0e0;
    }

    .login-title {
      text-align: center;
      font-size: 24px;
      margin-bottom: 1rem;
      color: #333;
    }

    .login-subtitle {
      text-align: center;
      color: #666;
      margin-bottom: 2rem;
      font-size: 14px;
    }

    .form-group {
      margin-bottom: 1.5rem;
    }

    .form-group label {
      display: block;
      margin-bottom: 0.5rem;
      font-weight: 600;
      color: #333;
    }

    .form-group input {
      width: 100%;
      padding: 0.75rem;
      border: 1px solid #ddd;
      border-radius: 6px;
      font-size: 1rem;
      transition: border-color 0.3s;
    }

    .form-group input:focus {
      outline: none;
      border-color: #FF6B6B;
      box-shadow: 0 0 0 3px rgba(255, 107, 107, 0.1);
    }

    .login-btn {
      width: 100%;
      padding: 0.75rem;
      background: #FF6B6B;
      color: white;
      border: none;
      border-radius: 6px;
      font-size: 1rem;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.3s;
    }

    .login-btn:hover {
      background: #FF5252;
      transform: translateY(-2px);
    }

    .error {
      background: #FFE5E5;
      color: #C92A2A;
      padding: 1rem;
      border-radius: 6px;
      margin-bottom: 1.5rem;
      text-align: center;
      font-size: 14px;
    }

    .back-link {
      text-align: center;
      margin-top: 1.5rem;
      padding-top: 1.5rem;
      border-top: 1px solid #e0e0e0;
    }

    .back-link a {
      color: #FF6B6B;
      text-decoration: none;
      font-weight: 600;
    }

    .back-link a:hover {
      text-decoration: underline;
    }
  </style>
</head>
<body>
  <div class="login-container">
    <div class="login-wrapper">
      <h1 class="login-title">🍳 Kitchen Dashboard</h1>
      <p class="login-subtitle">Kitchen Staff Login</p>
      
      <?php if (!empty($error)): ?>
        <div class="error">⚠️ <?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <form method="POST">
        <?= csrf_input() ?>
        <div class="form-group">
          <label for="username">Username</label>
          <input type="text" id="username" name="username" placeholder="Enter your username" required autofocus>
        </div>

        <div class="form-group">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" placeholder="Enter your password" required>
        </div>

        <button type="submit" class="login-btn">🔓 Login</button>
      </form>

      <div class="back-link">
        <a href="../login.php">← Back to Main Login</a>
      </div>
    </div>
  </div>

  <script src="../assets/app.js"></script>
</body>
</html>
