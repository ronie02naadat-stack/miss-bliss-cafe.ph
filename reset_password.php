<?php
include('config.php');
$error = '';
$message = '';
$token = $_GET['token'] ?? '';
$valid_token = false;
$user_id = null;

if (empty($token)) {
  $error = "Invalid or missing reset token.";
} else {
  $token_data = verify_reset_token($token);
  if ($token_data) {
    $valid_token = true;
    $user_id = $token_data['user_id'];
  } else {
    $error = "Reset token has expired or is invalid.";
  }
}

if (isset($_POST['reset']) && $valid_token) {
  if (!verify_csrf()) {
    $error = 'Invalid CSRF token. Please try again.';
  } else {
    $password = $_POST['password'];
    $confirm = $_POST['confirm'];
    
    if (empty($password) || empty($confirm)) {
      $error = "All fields are required.";
    } elseif (strlen($password) < 6) {
      $error = "Password must be at least 6 characters.";
    } elseif ($password !== $confirm) {
      $error = "Passwords do not match.";
    } else {
      $hashed = password_hash($password, PASSWORD_DEFAULT);
      $stmt = safe_prepare("UPDATE users SET password = ? WHERE id = ?");
      $ok = false;
      if ($stmt) {
        $stmt->bind_param('si', $hashed, $user_id);
        if ($stmt->execute()) {
          $ok = true;
        }
      }

      if ($ok) {
        mark_token_used($token);
        log_action($user_id, 'PASSWORD_RESET', "Password reset successfully");
        $message = "✅ Password reset successful! You can now login with your new password.";
        $valid_token = false;
      } else {
        $error = "Failed to reset password. Please try again.";
      }
      if ($stmt) $stmt->close();
    }
  }
}
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Reset Password - Mist & Bliss Cafe</title>
  <link rel="stylesheet" href="assets/style.css">
  <script src="assets/app.js"></script>
  <style>
    .reset-container {
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      background: linear-gradient(135deg, #5D3E1F 0%, #8B5A3C 100%);
      padding: 2rem;
    }

    .reset-wrapper {
      background: white;
      border-radius: 16px;
      box-shadow: 0 20px 60px rgba(93, 62, 31, 0.15);
      padding: 3rem 2.5rem;
      max-width: 420px;
      width: 100%;
      border: 1px solid #E5DDD0;
      animation: slideUp 0.6s ease-out;
    }

    @keyframes slideUp {
      from {
        opacity: 0;
        transform: translateY(20px);
      }
      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    .reset-wrapper h1 {
      color: var(--cafe-brown);
      font-size: 2rem;
      margin: 0 0 0.5rem 0;
      text-align: center;
      font-family: 'Playfair Display', serif;
    }

    .subtitle {
      color: var(--text-secondary);
      text-align: center;
      margin-bottom: 2rem;
      font-size: 0.95rem;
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

    .form-group input {
      width: 100%;
      padding: 0.8rem 1rem;
      border: 1px solid #E5DDD0;
      border-radius: 8px;
      font-size: 1rem;
      background: white;
      box-sizing: border-box;
      transition: all 0.3s ease;
    }

    .form-group input:focus {
      outline: none;
      border-color: #D4A574;
      box-shadow: 0 0 0 3px rgba(212, 165, 116, 0.1);
    }

    .error {
      background: linear-gradient(135deg, #FEE2E2 0%, #FECACA 100%);
      color: #991B1B;
      padding: 1rem;
      border-radius: 8px;
      margin-bottom: 1.5rem;
      border-left: 4px solid #EF4444;
      animation: slideIn 0.3s ease-out;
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

    button {
      width: 100%;
      padding: 0.9rem;
      background: linear-gradient(135deg, var(--cafe-brown) 0%, var(--cafe-brown-light) 100%);
      color: white;
      border: none;
      border-radius: 8px;
      font-size: 1rem;
      font-weight: 700;
      cursor: pointer;
      transition: all 0.3s ease;
    }

    button:hover {
      transform: translateY(-2px);
      box-shadow: 0 8px 16px rgba(93, 62, 31, 0.2);
    }

    button:disabled {
      opacity: 0.5;
      cursor: not-allowed;
    }

    .login-link {
      text-align: center;
      margin-top: 1.5rem;
      font-size: 0.9rem;
      color: var(--text-secondary);
    }

    .login-link a {
      color: var(--cafe-brown);
      text-decoration: none;
      font-weight: 600;
      transition: color 0.3s ease;
    }

    .login-link a:hover {
      color: var(--accent-warm);
    }

    .password-hint {
      font-size: 0.85rem;
      color: var(--text-secondary);
      margin-top: 0.3rem;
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

    @media (max-width: 480px) {
      .reset-wrapper {
        padding: 2rem 1.5rem;
      }
      .reset-wrapper h1 {
        font-size: 1.5rem;
      }
    }
  </style>
</head>
<body>
  <div class="reset-container">
    <div class="reset-wrapper">
      <h1>🔐 Reset Password</h1>
      <p class="subtitle">Enter your new password</p>

      <?php if (!empty($error)): ?>
        <div class="error"><?= $error ?></div>
      <?php endif; ?>

      <?php if (!empty($message) || !empty($error)): ?>
        <?php include __DIR__ . '/includes/alert.php'; ?>
        <?php if (!empty($message)): ?>
          <div style="margin-top: 1rem;">
            <a href="login.php" style="color: #065F46; text-decoration: none; font-weight: 600;">← Back to Login</a>
          </div>
        <?php endif; ?>
      <?php endif; ?>

      <?php if ($valid_token): ?>
      <form method="POST">
        <?= csrf_input() ?>
        <div class="form-group">
          <label for="password">New Password:</label>
          <input type="password" id="password" name="password" placeholder="At least 6 characters" required>
          <div class="password-hint">🔒 Use a strong password with uppercase, numbers, and symbols</div>
        </div>

        <div class="form-group">
          <label for="confirm">Confirm Password:</label>
          <input type="password" id="confirm" name="confirm" placeholder="Confirm your password" required>
        </div>

        <button type="submit" name="reset">Reset Password</button>
      </form>
      <?php elseif (empty($message)): ?>
      <div class="error" style="text-align: center;">
        Cannot reset password with this link. <a href="forgot_password.php" style="color: #991B1B; text-decoration: underline;">Request a new reset link</a>
      </div>
      <?php endif; ?>
    </div>
  </div>
</body>
</html>
