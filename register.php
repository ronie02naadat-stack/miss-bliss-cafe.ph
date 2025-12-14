<?php
include('config.php');
$error = '';
$success = '';

if (isset($_POST['register'])) {
  if (!verify_csrf()) {
    $error = 'Invalid CSRF token. Please try again.';
  } else {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Validation
    if (empty($username) || empty($password) || empty($confirm_password)) {
      $error = "All fields are required!";
    } elseif (strlen($username) < 3) {
      $error = "Username must be at least 3 characters!";
    } elseif (strlen($password) < 6) {
      $error = "Password must be at least 6 characters!";
    } elseif ($password !== $confirm_password) {
      $error = "Passwords do not match!";
    } else {
      // Check if username already exists
      $stmt = safe_prepare("SELECT id FROM users WHERE username = ?");
      $result = false;
      if ($stmt) {
        $stmt->bind_param("s", $username);
        if ($stmt->execute()) {
          $result = $stmt->get_result();
        }
      }

      if ($result && $result->num_rows > 0) {
        $error = "Username already exists!";
      } else {
        // Register new user
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $role = 'customer';
        
        $stmt = safe_prepare("INSERT INTO users (username, password, role) VALUES (?, ?, ?)");
        $ok = false;
        if ($stmt) {
          $stmt->bind_param("sss", $username, $hashed_password, $role);
          if ($stmt->execute()) {
            $ok = true;
          }
        }

        if ($ok) {
          $success = "Account created successfully! Redirecting to login...";
          header("refresh:2;url=login.php");
        } else {
          $error = "Error creating account.";
        }
      }
      if (isset($stmt) && $stmt) $stmt->close();
    }
  }
}
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Mist & Bliss Cafe - Register</title>
  <link rel="stylesheet" href="assets/style.css">
  <style>
    .register-container {
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 2rem;
    }

    .register-wrapper {
      background: linear-gradient(135deg, #FFFCF7 0%, #FBF8F2 100%);
      border-radius: 16px;
      box-shadow: 0 20px 60px rgba(93, 62, 31, 0.15);
      padding: 3rem 2.5rem;
      max-width: 450px;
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

    .register-wrapper h1 {
      text-align: center;
      margin-bottom: 0.25rem;
      font-size: 2rem;
    }

    .register-wrapper .subtitle {
      text-align: center;
      color: var(--text-secondary);
      margin-bottom: 2rem;
      font-size: 0.95rem;
    }

    .form-group {
      margin-bottom: 1.5rem;
    }

    .form-group label {
      display: block;
      margin-bottom: 0.6rem;
      font-weight: 600;
      color: var(--cafe-brown);
    }

    .form-group input {
      width: 100%;
      padding: 0.9rem 1rem;
      border: 2px solid #E5DDD0;
      border-radius: 8px;
      font-size: 1rem;
      background: #fff;
      transition: all 0.3s ease;
    }

    .form-group input:focus {
      outline: none;
      border-color: var(--cafe-tan);
      box-shadow: 0 0 0 4px rgba(212, 165, 116, 0.1);
      background: #FFFCF7;
    }

    .register-btn {
      width: 100%;
      padding: 1rem;
      background: linear-gradient(135deg, var(--cafe-brown) 0%, var(--cafe-brown-light) 100%);
      color: #fff;
      border: none;
      border-radius: 8px;
      font-size: 1rem;
      font-weight: 700;
      cursor: pointer;
      transition: all 0.3s ease;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .register-btn:hover {
      transform: translateY(-2px);
      box-shadow: 0 10px 30px rgba(93, 62, 31, 0.3);
    }

    .register-btn:active {
      transform: translateY(0);
    }

    .password-hint {
      font-size: 0.85rem;
      color: var(--text-secondary);
      margin-top: 0.4rem;
    }

    .login-link {
      text-align: center;
      margin-top: 1.5rem;
      padding-top: 1.5rem;
      border-top: 1px solid #E5DDD0;
    }

    .login-link p {
      margin: 0;
      color: var(--text-secondary);
      font-size: 0.95rem;
    }

    .login-link a {
      color: var(--cafe-brown);
      font-weight: 700;
      text-decoration: none;
      transition: all 0.3s ease;
    }

    .login-link a:hover {
      color: var(--accent-warm);
    }

    @media (max-width: 480px) {
      .register-wrapper {
        padding: 2rem 1.5rem;
      }

      .register-wrapper h1 {
        font-size: 1.5rem;
      }
    }
  </style>
</head>
<body>
  <script src="assets/app.js"></script>
  <div class="register-container">
    <div class="register-wrapper">
      <h1>☕ Mist & Bliss</h1>
      <p class="subtitle">Join Our Community</p>

      <?php if($error): ?>
        <div class="error">
          <strong>⚠️ Error:</strong> <?= htmlspecialchars($error) ?>
        </div>
      <?php endif; ?>
      <?php if($success): ?>
        <div class="success">
          <strong>✅ Success!</strong> <?= htmlspecialchars($success) ?>
        </div>
      <?php endif; ?>

      <form method="post">
        <?= csrf_input() ?>
        <div class="form-group">
          <label for="username">Username</label>
          <input type="text" id="username" name="username" placeholder="Choose a username" required autofocus>
          <div class="password-hint">Minimum 3 characters</div>
        </div>

        <div class="form-group">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" placeholder="Create a password" required>
          <div class="password-hint">Minimum 6 characters</div>
        </div>

        <div class="form-group">
          <label for="confirm_password">Confirm Password</label>
          <input type="password" id="confirm_password" name="confirm_password" placeholder="Confirm your password" required>
        </div>

        <button type="submit" name="register" class="register-btn">📝 Create Account</button>
      </form>

      <div class="login-link">
        <p>Already have an account? <a href="login.php">Login here</a></p>
      </div>
    </div>
  </div>
</body>
</html>