<?php
include('../config.php');
require_admin();
    if (isset($_POST['update_user'])) {
      if (!verify_csrf()) { $error = 'Invalid CSRF token.'; }
      else {
        $user_id = intval($_POST['user_id'] ?? 0);
        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $role = in_array($_POST['role'] ?? '', ['admin', 'customer']) ? $_POST['role'] : 'customer';
    
    if ($user_id > 0 && !empty($full_name)) {
      $stmt = safe_prepare("UPDATE users SET full_name = ?, email = ?, phone = ?, role = ? WHERE id = ?");
      $ok = false;
      if ($stmt) {
        $stmt->bind_param('ssssi', $full_name, $email, $phone, $role, $user_id);
        if ($stmt->execute()) {
          $ok = true;
        }
      }
      
      if ($ok) {
        log_action($_SESSION['userid'], 'UPDATE_USER', "Updated user #$user_id");
        $message = "✅ User updated successfully!";
      } else {
        $error = "Failed to update user.";
      }
      if ($stmt) $stmt->close();
    }
  }
}

// Handle user deletion
if (isset($_POST['delete_user'])) {
  if (!verify_csrf()) { $error = 'Invalid CSRF token.'; }
  else {
    $user_id = intval($_POST['user_id'] ?? 0);

    if ($user_id > 0 && $user_id !== $_SESSION['userid']) {
      $stmt = safe_prepare("DELETE FROM users WHERE id = ?");
      $ok = false;
      if ($stmt) {
        $stmt->bind_param('i', $user_id);
        if ($stmt->execute()) {
          $ok = true;
        }
      }

      if ($ok) {
        log_action($_SESSION['userid'], 'DELETE_USER', "Deleted user #$user_id");
        $message = "✅ User deleted successfully!";
      } else {
        $error = "Failed to delete user.";
      }
      if ($stmt) $stmt->close();
    } elseif ($user_id === $_SESSION['userid']) {
      $error = "You cannot delete your own account.";
    }
  }
}

// Get all users
$users = safe_query("SELECT id, username, full_name, email, phone, role, created_at FROM users ORDER BY created_at DESC");
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>User Management - Mist & Bliss Cafe</title>
    <a href="inventory.php">📦 Inventory</a>
  <link rel="stylesheet" href="../assets/style.css">
  <script src="../assets/app.js"></script>
  <style>
    .users-table {
      background: white;
      border-radius: 12px;
      overflow: hidden;
      box-shadow: var(--shadow-md);
      border: 1px solid var(--border-light);
      margin: 2rem 0;
    }

    .users-table table {
      width: 100%;
      border-collapse: collapse;
    }

    .users-table th {
      background: linear-gradient(135deg, var(--cafe-brown) 0%, var(--cafe-brown-light) 100%);
      color: white;
      padding: 1rem;
      text-align: left;
      font-weight: 700;
    }

    .users-table td {
      padding: 1rem;
      border-bottom: 1px solid var(--border-light);
    }

    .users-table tr:last-child td {
      border-bottom: none;
    }

    .users-table tr:hover {
      background: #FFFCF7;
    }

    .username {
      font-weight: 600;
      color: var(--cafe-brown);
    }

    .role-badge {
      display: inline-block;
      padding: 0.4rem 0.8rem;
      border-radius: 20px;
      font-size: 0.85rem;
      font-weight: 600;
    }

    .role-admin {
      background: linear-gradient(135deg, #FEE2E2 0%, #FECACA 100%);
      color: #991B1B;
    }

    .role-customer {
      background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%);
      color: #065F46;
    }

    .action-buttons {
      display: flex;
      gap: 0.5rem;
    }

    .btn-small {
      padding: 0.4rem 0.8rem;
      background: var(--cafe-tan);
      color: white;
      border: none;
      border-radius: 6px;
      cursor: pointer;
      font-size: 0.8rem;
      font-weight: 600;
      transition: all 0.3s ease;
    }

    .btn-small:hover {
      background: var(--cafe-tan-dark);
      transform: translateY(-2px);
    }

    .btn-delete {
      background: #EF4444;
    }

    .btn-delete:hover {
      background: #DC2626;
    }

    .message {
      background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%);
      color: #065F46;
      padding: 1rem;
      border-radius: 8px;
      margin-bottom: 1.5rem;
      border-left: 4px solid #10B981;
    }

    .error {
      background: linear-gradient(135deg, #FEE2E2 0%, #FECACA 100%);
      color: #991B1B;
      padding: 1rem;
      border-radius: 8px;
      margin-bottom: 1.5rem;
      border-left: 4px solid #EF4444;
    }

    .modal {
      display: none;
      position: fixed;
      z-index: 1000;
      left: 0;
      top: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.5);
      animation: fadeIn 0.3s ease;
    }

    .modal.show {
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .modal-content {
      background: white;
      padding: 2rem;
      border-radius: 12px;
      max-width: 500px;
      width: 90%;
      box-shadow: var(--shadow-xl);
      animation: slideUp 0.3s ease;
    }

    .modal-header {
      font-size: 1.5rem;
      color: var(--cafe-brown);
      margin-bottom: 1.5rem;
      font-weight: 700;
    }

    .form-group {
      margin-bottom: 1.5rem;
    }

    .form-group label {
      display: block;
      color: var(--cafe-brown);
      font-weight: 600;
      margin-bottom: 0.5rem;
    }

    .form-group input,
    .form-group select {
      width: 100%;
      padding: 0.8rem;
      border: 1px solid var(--border-light);
      border-radius: 8px;
      font-size: 0.95rem;
      box-sizing: border-box;
    }

    .form-group input:focus,
    .form-group select:focus {
      outline: none;
      border-color: var(--cafe-tan);
      box-shadow: 0 0 0 3px rgba(212, 165, 116, 0.1);
    }

    .modal-buttons {
      display: flex;
      gap: 1rem;
      margin-top: 2rem;
    }

    .modal-buttons button {
      flex: 1;
      padding: 0.8rem;
      border: none;
      border-radius: 8px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.3s ease;
    }

    .btn-save {
      background: linear-gradient(135deg, var(--cafe-brown) 0%, var(--cafe-brown-light) 100%);
      color: white;
    }

    .btn-save:hover {
      transform: translateY(-2px);
      box-shadow: 0 4px 12px rgba(93, 62, 31, 0.2);
    }

    .btn-cancel {
      background: var(--border-light);
      color: var(--cafe-brown);
    }

    .btn-cancel:hover {
      background: var(--border-medium);
    }

    @keyframes fadeIn {
      from {
        opacity: 0;
      }
      to {
        opacity: 1;
      }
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

    @media (max-width: 768px) {
      .action-buttons {
        flex-direction: column;
      }
    }
  </style>
</head>
<body class="has-sidebar">
  <?php include __DIR__ . '/../includes/admin_nav.php'; ?>

  <div class="container">
    <h1>👥 User Management</h1>

    <?php if (!empty($message)): ?>
      <?php include __DIR__ . '/../includes/alert.php'; ?>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
      <div class="error"><?= $error ?></div>
    <?php endif; ?>

    <div class="users-table">
      <table>
        <tr>
          <th>Username</th>
          <th>Full Name</th>
          <th>Email</th>
          <th>Phone</th>
          <th>Role</th>
          <th>Joined</th>
          <th>Actions</th>
        </tr>
        <?php while ($user = $users->fetch_assoc()): ?>
        <tr>
          <td class="username"><?= htmlspecialchars($user['username']) ?></td>
          <td><?= htmlspecialchars($user['full_name'] ?? 'N/A') ?></td>
          <td><?= htmlspecialchars($user['email'] ?? 'N/A') ?></td>
          <td><?= htmlspecialchars($user['phone'] ?? 'N/A') ?></td>
          <td>
            <span class="role-badge role-<?= htmlspecialchars($user['role'] ?? 'customer') ?>">
              <?= ucfirst($user['role'] ?? 'customer') ?>
            </span>
          </td>
          <td><?= !empty($user['created_at']) ? date('M d, Y', strtotime($user['created_at'])) : 'Unknown' ?></td>
          <td>
            <div class="action-buttons">
              <button class="btn-small" onclick="editUser(<?= htmlspecialchars(json_encode($user)) ?>)">✏️ Edit</button>
              <?php if ($user['id'] !== $_SESSION['userid']): ?>
              <form method="POST" class="inline" onsubmit="return confirm('Delete this user?');">
                <?= csrf_input() ?>
                <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                <button type="submit" name="delete_user" class="btn-small btn-delete">🗑️ Delete</button>
              </form>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endwhile; ?>
      </table>
    </div>

    <p><a href="dashboard.php">← Back to Dashboard</a></p>
  </div>

  <!-- Edit Modal -->
  <div id="editModal" class="modal">
    <div class="modal-content">
      <div class="modal-header">✏️ Edit User</div>
        <form method="POST">
          <?= csrf_input() ?>
          <input type="hidden" id="user_id" name="user_id" value="">
        
        <div class="form-group">
          <label>Username (Read-only)</label>
          <input type="text" id="username_display" disabled>
        </div>

        <div class="form-group">
          <label for="full_name">Full Name</label>
          <input type="text" id="full_name" name="full_name" required>
        </div>

        <div class="form-group">
          <label for="email">Email</label>
          <input type="email" id="email" name="email">
        </div>

        <div class="form-group">
          <label for="phone">Phone</label>
          <input type="tel" id="phone" name="phone">
        </div>

        <div class="form-group">
          <label for="role">Role</label>
          <select id="role" name="role">
            <option value="customer">Customer</option>
            <option value="admin">Admin</option>
          </select>
        </div>

        <div class="modal-buttons">
          <button type="submit" name="update_user" class="btn-save">💾 Save Changes</button>
          <button type="button" class="btn-cancel" onclick="closeModal()">Cancel</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    function editUser(user) {
      document.getElementById('user_id').value = user.id;
      document.getElementById('username_display').value = user.username;
      document.getElementById('full_name').value = user.full_name || '';
      document.getElementById('email').value = user.email || '';
      document.getElementById('phone').value = user.phone || '';
      document.getElementById('role').value = user.role;
      document.getElementById('editModal').classList.add('show');
    }

    function closeModal() {
      document.getElementById('editModal').classList.remove('show');
    }

    window.onclick = function(event) {
      const modal = document.getElementById('editModal');
      if (event.target === modal) {
        modal.classList.remove('show');
      }
    }
  </script>
</body>
</html>
