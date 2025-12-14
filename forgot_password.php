<?php
include('config.php');
$message = '';
$error = '';

if (isset($_POST['forgot'])) {
  if (!verify_csrf()) {
    $error = 'Invalid CSRF token. Please try again.';
  } else {
    $email = trim($_POST['email']);
    
    // Find user by email (username in our system)
    $stmt = safe_prepare("SELECT id, username FROM users WHERE username = ?");
    $result = false;
    if ($stmt) {
      $stmt->bind_param('s', $email);
      if ($stmt->execute()) {
        $result = $stmt->get_result();
      }
    }

    if ($result && $result->num_rows == 1) {
      $user = $result->fetch_assoc();
      $token = generate_reset_token($user['id']);
      $reset_link = 'http://' . $_SERVER['HTTP_HOST'] . '/Mist & Bliss Cafe/reset_password.php?token=' . $token;
      
      // For now, display the reset link (in production, send via email)
      $message = "✅ Password reset link generated! In production, this would be sent via email.<br>";
      $message .= "Reset Link: <a href='" . htmlspecialchars($reset_link) . "' style='color: #D4A574; text-decoration: underline;'>Click here to reset password</a>";
      
      log_action(null, 'PASSWORD_RESET_REQUESTED', "User: {$user['username']}");
    } else {
      $error = "❌ No account found with that username.";
    }
  }
}
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Forgot Password - Mist & Bliss Cafe</title>
  <link rel="stylesheet" href="assets/style.css">
  <script src="assets/app.js"></script>
  <style>
    .forgot-container {
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      background: linear-gradient(135deg, #5D3E1F 0%, #8B5A3C 100%);
      padding: 2rem;
    }

    .forgot-wrapper {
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

    .forgot-wrapper h1 {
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
      .forgot-wrapper {
        padding: 2rem 1.5rem;
      }
      .forgot-wrapper h1 {
        font-size: 1.5rem;
      }
    }
  </style>
</head>
<body>
  <div class="forgot-container">
    <div class="forgot-wrapper">
      <h1>🔐 Reset Password</h1>
      <p class="subtitle">Enter your username to receive a reset link</p>

      <?php if (!empty($error)): ?>
        <div class="error"><?= $error ?></div>
      <?php endif; ?>

      <?php if (!empty($message)): ?>
        <?php include __DIR__ . '/includes/alert.php'; ?>
      <?php endif; ?>

      <form method="POST">
        <?= csrf_input() ?>
        <div class="form-group">
          <label for="email">Username:</label>
          <input type="text" id="email" name="email" placeholder="Enter your username" required>
        </div>

        <button type="submit" name="forgot">Send Reset Link</button>
      </form>

      <div class="login-link">
        Remember your password? <a href="login.php">Login here</a>
      </div>
    </div>
  </div>
</body>
</html>
