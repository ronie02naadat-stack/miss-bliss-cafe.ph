<?php
include('config.php');
$error = '';

if (isset($_POST['login'])) {
  if (!verify_csrf()) {
    $error = 'Invalid CSRF token. Please try again.';
  } else {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
  
    if (empty($username) || empty($password)) {
      $error = "Username and password are required!";
    } else {
      // Use prepared statements to prevent SQL injection
      $stmt = safe_prepare("SELECT id, username, password, role FROM users WHERE username = ?");
      $res = false;
      if ($stmt) {
        $stmt->bind_param("s", $username);
        if ($stmt->execute()) {
          $res = $stmt->get_result();
        }
      }

      if ($res && $res->num_rows == 1) {
        $row = $res->fetch_assoc();
        if (password_verify($password, $row['password'])) {
          $_SESSION['userid'] = $row['id'];
          $_SESSION['username'] = $row['username'];
          $_SESSION['role'] = $row['role'];
          
          // Redirect based on role
          if ($row['role'] == 'admin') {
            header("Location: admin/dashboard.php");
          } elseif ($row['role'] == 'rider') {
            $_SESSION['is_rider'] = true;
            header("Location: rider/dashboard.php");
          } elseif ($row['role'] == 'kitchen') {
            $_SESSION['is_kitchen'] = true;
            header("Location: kitchen/dashboard.php");
          } else {
            header("Location: customer/dashboard2.php");
          }
          exit();
        } else {
          $error = "Invalid credentials!";
        }
      } else {
        $error = "Invalid credentials!";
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
  <title>Mist & Bliss Cafe - Login</title>
  <link rel="stylesheet" href="assets/style.css">
  <style>
    .login-container {
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 2rem;
    }

    .login-wrapper {
      background: linear-gradient(135deg, #FFFCF7 0%, #FBF8F2 100%);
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

    .login-wrapper h1 {
      text-align: center;
      margin-bottom: 0.5rem;
      font-size: 2rem;
    }

    .login-wrapper .subtitle {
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

    .login-btn {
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

    .login-btn:hover {
      transform: translateY(-2px);
      box-shadow: 0 10px 30px rgba(93, 62, 31, 0.3);
    }

    .login-btn:active {
      transform: translateY(0);
    }

    .register-link {
      text-align: center;
      margin-top: 1.5rem;
      padding-top: 1.5rem;
      border-top: 1px solid #E5DDD0;
    }

    .register-link p {
      margin: 0;
      color: var(--text-secondary);
      font-size: 0.95rem;
    }

    .register-link a {
      color: var(--cafe-brown);
      font-weight: 700;
      text-decoration: none;
      transition: all 0.3s ease;
    }

    .register-link a:hover {
      color: var(--accent-warm);
    }

    @media (max-width: 480px) {
      .login-wrapper {
        padding: 2rem 1.5rem;
      }

      .login-wrapper h1 {
        font-size: 1.5rem;
      }
    }
  </style>
</head>
<body>
  <script src="assets/app.js"></script>
    <div class="login-container">
    <div class="login-wrapper">
      <h1>☕ Mist & Bliss</h1>
      <p class="subtitle">Admin • Rider • Customer Login</p>      <?php if($error): ?>
        <div class="error">
          <strong>⚠️ Error:</strong> <?= htmlspecialchars($error) ?>
        </div>
      <?php endif; ?>

      <form method="post">
        <?= csrf_input() ?>
        <div class="form-group">
          <label for="username">Username</label>
          <input type="text" id="username" name="username" placeholder="Enter your username" required autofocus>
        </div>

        <div class="form-group">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" placeholder="Enter your password" required>
        </div>

        <button type="submit" name="login" class="login-btn">🔓 Login</button>
      </form>

      <div class="register-link">
        <p>Don't have an account? <a href="register.php">Create one here</a></p>
        <p style="margin-top: 1rem;"><a href="forgot_password.php" style="color: var(--accent-warm); text-decoration: none; font-weight: 600;">Forgot your password?</a></p>
      </div>
    </div>
  </div>
</body>
</html>