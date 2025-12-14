<?php
include('../config.php');
require_admin();

// Handle add menu item
if (isset($_POST['add'])) {
  if (!verify_csrf()) {
    $error = 'Invalid CSRF token.';
  } else {
    $name = trim($_POST['name']);
    $desc = trim($_POST['desc']);
    $price = floatval($_POST['price']);
    $category = trim($_POST['category']);

    if (!empty($name) && $price > 0) {
      $stmt = safe_prepare("INSERT INTO menu_items (name, description, price, category) VALUES (?, ?, ?, ?)");
      if ($stmt) $stmt->bind_param("ssds", $name, $desc, $price, $category);
      if ($stmt && $stmt->execute()) {
        $c = db();
        $insert_id = $c ? $c->insert_id : 0;
        log_action($_SESSION['userid'], 'ADD_MENU_ITEM', "Added: $name - " . format_price($price));
        $success = "Menu item added successfully!";

        // Handle optional image upload
        if (!empty($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
          $tmp = $_FILES['image']['tmp_name'];
          $orig = $_FILES['image']['name'];
          $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
          $allowed = ['jpg','jpeg','png','webp'];
          if (!in_array($ext, $allowed)) {
            $error = 'Only JPG, PNG and WEBP images are allowed.';
          } elseif ($_FILES['image']['size'] > 2 * 1024 * 1024) {
            $error = 'Image file is too large (max 2MB).';
          } else {
            $dir = __DIR__ . '/../assets/menu_items/';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $filename = time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
            $dest = $dir . $filename;
            if (move_uploaded_file($tmp, $dest)) {
              $image_url = 'assets/menu_items/' . $filename;
              // generate thumbnail (stored as jpg)
              $thumb_dir = __DIR__ . '/../assets/menu_items/thumbs/';
              if (!is_dir($thumb_dir)) mkdir($thumb_dir, 0755, true);
              $thumb_filename = 'thumb_' . pathinfo($filename, PATHINFO_FILENAME) . '.jpg';
              $thumb_path = $thumb_dir . $thumb_filename;
              // Create thumbnail (max width 400)
              $ok_thumb = false;
              if (function_exists('imagecreatefromstring')) {
                $img_data = @file_get_contents($dest);
                if ($img_data !== false) {
                  $src_img = @imagecreatefromstring($img_data);
                  if ($src_img !== false) {
                    $w = imagesx($src_img);
                    $h = imagesy($src_img);
                    $max_w = 400;
                    $new_w = $w > $max_w ? $max_w : $w;
                    $new_h = (int)round($h * ($new_w / $w));
                    $thumb_img = imagecreatetruecolor($new_w, $new_h);
                    // preserve transparency for PNG/WebP
                    imagealphablending($thumb_img, false);
                    imagesavealpha($thumb_img, true);
                    imagecopyresampled($thumb_img, $src_img, 0,0,0,0, $new_w, $new_h, $w, $h);
                    // save as JPEG to ensure wide compatibility
                    if (imagejpeg($thumb_img, $thumb_path, 85)) {
                      $ok_thumb = true;
                    }
                    imagedestroy($src_img);
                    imagedestroy($thumb_img);
                  }
                }
              }

              // Ensure columns exist
              ensure_column('menu_items', 'image_url', "image_url VARCHAR(255)");
              ensure_column('menu_items', 'image_thumb_url', "image_thumb_url VARCHAR(255)");

              $up = safe_prepare("UPDATE menu_items SET image_url = ?, image_thumb_url = ? WHERE id = ?");
              if ($up) {
                $thumb_url = $ok_thumb ? 'assets/menu_items/thumbs/' . $thumb_filename : NULL;
                // Use the newly inserted item id
                $up->bind_param('ssi', $image_url, $thumb_url, $insert_id);
                $up->execute();
                $up->close();
                $_SESSION['message'] = 'Image uploaded successfully.';
              }
            } else {
              $error = 'Failed to move uploaded image.';
            }
          }
        }
      }
      if ($stmt) $stmt->close();
    }
  }
}

  // Handle upload image for existing item
  if (isset($_POST['upload_image'])) {
    if (!verify_csrf()) { $_SESSION['error'] = 'Invalid CSRF token.'; header('Location: menu.php'); exit(); }
    $item_id = intval($_POST['item_id'] ?? 0);
    if ($item_id > 0 && !empty($_FILES['image'])) {
      if ($_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $tmp = $_FILES['image']['tmp_name'];
        $orig = $_FILES['image']['name'];
        $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
        $allowed = ['jpg','jpeg','png','webp'];
        if (!in_array($ext, $allowed)) {
          $_SESSION['error'] = 'Only JPG, PNG and WEBP images are allowed.';
        } elseif ($_FILES['image']['size'] > 2 * 1024 * 1024) {
          $_SESSION['error'] = 'Image file is too large (max 2MB).';
        } else {
          $dir = __DIR__ . '/../assets/menu_items/';
          if (!is_dir($dir)) mkdir($dir, 0755, true);
          $filename = time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
          $dest = $dir . $filename;
          if (move_uploaded_file($tmp, $dest)) {
            $image_url = 'assets/menu_items/' . $filename;
            // Capture existing files to remove them after successful update
            $old_row = null;
            $res = safe_query("SELECT image_url, image_thumb_url FROM menu_items WHERE id = " . intval($item_id) . " LIMIT 1");
            if ($res && $res->num_rows > 0) $old_row = $res->fetch_assoc();
            // Generate thumbnail for existing uploads as well
            $thumb_dir = __DIR__ . '/../assets/menu_items/thumbs/';
            if (!is_dir($thumb_dir)) mkdir($thumb_dir, 0755, true);
            $thumb_filename = 'thumb_' . pathinfo($filename, PATHINFO_FILENAME) . '.jpg';
            $thumb_path = $thumb_dir . $thumb_filename;
            $ok_thumb = false;
            if (function_exists('imagecreatefromstring')) {
              $img_data = @file_get_contents($dest);
              if ($img_data !== false) {
                $src_img = @imagecreatefromstring($img_data);
                if ($src_img !== false) {
                  $w = imagesx($src_img);
                  $h = imagesy($src_img);
                  $max_w = 400;
                  $new_w = $w > $max_w ? $max_w : $w;
                  $new_h = (int)round($h * ($new_w / $w));
                  $thumb_img = imagecreatetruecolor($new_w, $new_h);
                  imagealphablending($thumb_img, false);
                  imagesavealpha($thumb_img, true);
                  imagecopyresampled($thumb_img, $src_img, 0,0,0,0, $new_w, $new_h, $w, $h);
                  if (imagejpeg($thumb_img, $thumb_path, 85)) { $ok_thumb = true; }
                  imagedestroy($src_img);
                  imagedestroy($thumb_img);
                }
              }
            }

            ensure_column('menu_items', 'image_url', "image_url VARCHAR(255)");
            ensure_column('menu_items', 'image_thumb_url', "image_thumb_url VARCHAR(255)");
            $up = safe_prepare("UPDATE menu_items SET image_url = ?, image_thumb_url = ? WHERE id = ?");
            if ($up) {
              $thumb_url = $ok_thumb ? 'assets/menu_items/thumbs/' . $thumb_filename : NULL;
              $up->bind_param('ssi', $image_url, $thumb_url, $item_id);
              $ok_update = $up->execute();
              $up->close();
              if ($ok_update) {
                // Remove old files (best-effort)
                if (!empty($old_row['image_url'])) {
                  $p = __DIR__ . '/../' . ltrim($old_row['image_url'], '/'); if (is_file($p)) @unlink($p);
                }
                if (!empty($old_row['image_thumb_url'])) {
                  $tp = __DIR__ . '/../' . ltrim($old_row['image_thumb_url'], '/'); if (is_file($tp)) @unlink($tp);
                }
                $_SESSION['message'] = 'Image uploaded successfully.';
              }
            }
          } else {
            $_SESSION['error'] = 'Failed to move uploaded image.';
          }
        }
      } else {
        $_SESSION['error'] = 'Problem with uploaded file.';
      }
    } else {
      $_SESSION['error'] = 'Invalid item or no file uploaded.';
    }
    header('Location: menu.php');
    exit();
  }

  // Handle remove image for existing item
  if (isset($_POST['remove_image'])) {
    if (!verify_csrf()) { $_SESSION['error'] = 'Invalid CSRF token.'; header('Location: menu.php'); exit(); }
    $item_id = intval($_POST['item_id'] ?? 0);
    if ($item_id > 0) {
      $res = safe_query("SELECT image_url, image_thumb_url FROM menu_items WHERE id = " . intval($item_id) . " LIMIT 1");
      if ($res && $res->num_rows > 0) {
        $row = $res->fetch_assoc();
        // attempt to unlink files (silently ignore failures)
        if (!empty($row['image_url'])) {
          $p = __DIR__ . '/../' . ltrim($row['image_url'], '/');
          if (is_file($p)) @unlink($p);
        }
        if (!empty($row['image_thumb_url'])) {
          $tp = __DIR__ . '/../' . ltrim($row['image_thumb_url'], '/');
          if (is_file($tp)) @unlink($tp);
        }
        $u = safe_prepare("UPDATE menu_items SET image_url = NULL, image_thumb_url = NULL WHERE id = ?");
        if ($u) { $u->bind_param('i', $item_id); $u->execute(); $u->close(); }
        $_SESSION['message'] = 'Image removed.';
      } else {
        $_SESSION['error'] = 'Item not found.';
      }
    }
    header('Location: menu.php');
    exit();
  }

// Handle delete menu item
if (isset($_GET['del'])) {
  $id = intval($_GET['del']);
  $item_res = safe_query("SELECT name FROM menu_items WHERE id = " . intval($id));
  $item = $item_res ? $item_res->fetch_assoc() : null;
  if ($item) {
    safe_query("DELETE FROM menu_items WHERE id = " . intval($id));
    log_action($_SESSION['userid'], 'DELETE_MENU_ITEM', "Deleted: " . $item['name']);
    $success = "Menu item deleted!";
  }
}

// Handle toggle availability
if (isset($_GET['toggle'])) {
  $id = intval($_GET['toggle']);
  safe_query("UPDATE menu_items SET is_available = NOT is_available WHERE id = " . intval($id));
}

$menuItems = safe_query("SELECT * FROM menu_items ORDER BY category, name");
$success = $success ?? '';
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manage Menu - Mist & Bliss Cafe</title>
  <link rel="stylesheet" href="../assets/style.css">
  <script src="../assets/app.js"></script>
  <style>
    .form-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 1rem;
      margin-bottom: 1rem;
    }
    .menu-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
      gap: 1.5rem;
      margin: 2rem 0;
    }
    .menu-card {
      background: white;
      border-radius: 8px;
      padding: 1rem;
      box-shadow: var(--shadow-soft);
      border-top: 4px solid var(--cafe-tan);
      transition: all 0.3s ease;
    }
    .menu-card:hover {
      transform: translateY(-4px);
      box-shadow: var(--shadow-medium);
    }
    .menu-card h3 {
      margin: 0 0 0.5rem 0;
      color: var(--cafe-brown);
    }
    .price {
      font-size: 1.5rem;
      color: var(--accent-warm);
      font-weight: bold;
    }
    .category-badge {
      display: inline-block;
      background: var(--cafe-tan);
      color: white;
      padding: 0.3rem 0.8rem;
      border-radius: 20px;
      font-size: 0.8rem;
      margin-bottom: 0.5rem;
    }
    .status-badge {
      padding: 0.3rem 0.8rem;
      border-radius: 20px;
      font-size: 0.8rem;
    }
    .available { background: #10B981; color: white; }
    .unavailable { background: #999; color: white; }
    .menu-actions {
      margin-top: 1rem;
      display: flex;
      gap: 0.5rem;
    }
    .menu-actions a {
      flex: 1;
      padding: 0.5rem;
      text-align: center;
      border-radius: 4px;
      font-size: 0.9rem;
      margin: 0;
    }
    .delete-btn { background: #DC2626; color: white; }
    .toggle-btn { background: var(--cafe-tan); color: white; }
  </style>
</head>
<body class="has-sidebar">
  <?php include __DIR__ . '/../includes/admin_nav.php'; ?>

  <div class="container">
    <h1>📋 Manage Menu Items</h1>

    <?php if(!empty($error)): ?>
      <div class="error">⚠️ <?= $error ?></div>
    <?php endif; ?>

    <?php if(!empty($success)): ?>
      <div class="success">✅ <?= $success ?></div>
    <?php endif; ?>

    <!-- Add Menu Form -->
    <div class="card">
      <h2>Add New Item</h2>
      <form method="post" enctype="multipart/form-data">
        <div class="grid-responsive gap-1">
          <div class="form-group">
            <label for="name">Item Name</label>
            <input type="text" id="name" name="name" placeholder="e.g., Iced Latte" required>
          </div>
          <div class="form-group">
            <label for="category">Category</label>
            <select id="category" name="category" required>
              <option value="">Select Category</option>
              <option value="coffee">☕ Coffee</option>
              <option value="tea">🍵 Tea</option>
              <option value="pastry">🥐 Pastries</option>
              <option value="sandwich">🥪 Sandwiches</option>
              <option value="dessert">🍰 Desserts</option>
              <option value="drink">🥤 Beverages</option>
            </select>
          </div>
          <div class="form-group">
            <label for="price">Price (₱)</label>
            <input type="number" id="price" name="price" step="0.01" placeholder="0.00" required>
          </div>
          <div class="form-group" style="grid-column: 1 / -1;">
            <label for="desc">Description</label>
            <textarea id="desc" name="desc" placeholder="Brief description of the item..." rows="2" style="resize: vertical;"></textarea>
          </div>
          <div class="form-group">
            <label for="image">Image (optional)</label>
            <input type="file" id="image" name="image" accept="image/*">
          </div>
        </div>
        <?= csrf_input() ?>
        <button type="submit" name="add" class="btn-primary btn-block">➕ Add New Item</button>
      </form>
    </div>

    <!-- Menu Grid -->
    <h2 class="mt-3">Current Menu</h2>
    <div class="menu-grid">
      <?php if ($menuItems): while($item = $menuItems->fetch_assoc()): ?>
      <div class="menu-card">
        <div class="flex-row justify-between items-start mb-05">
          <span class="category-badge"><?= ucfirst($item['category']) ?></span>
          <span class="status-badge <?= $item['is_available'] ? 'available' : 'unavailable' ?>">
            <?= $item['is_available'] ? '✓ Available' : '✗ Unavailable' ?>
          </span>
        </div>
        <?php
          // Prefer thumbnail for admin preview when available
          $admin_img = '';
          if (!empty($item['image_thumb_url'])) { $admin_img = '../' . ltrim($item['image_thumb_url'], '/'); }
          elseif (!empty($item['image_url'])) { $admin_img = '../' . ltrim($item['image_url'], '/'); }
        ?>
        <?php if (!empty($admin_img)): ?>
          <div class="img-cover-sm">
            <img src="<?= htmlspecialchars($admin_img) ?>" alt="<?= htmlspecialchars($item['name']) ?>" class="img-cover">
          </div>
        <?php endif; ?>
        <!-- Upload/Change image for existing item -->
        <div style="margin-top:0.5rem; display:flex; gap:0.5rem; align-items:center;">
          <form method="POST" enctype="multipart/form-data" style="margin:0; display:flex; gap:0.5rem; align-items:center; flex:1;">
            <?= csrf_input() ?>
            <input type="hidden" name="item_id" value="<?= (int)$item['id'] ?>">
            <input type="file" name="image" accept="image/*" style="flex:1;">
            <button type="submit" name="upload_image" class="btn btn-secondary btn-sm">Upload</button>
          </form>
          <?php if (!empty($item['image_url']) || !empty($item['image_thumb_url'])): ?>
            <form method="POST" style="margin:0;">
              <?= csrf_input() ?>
              <input type="hidden" name="item_id" value="<?= (int)$item['id'] ?>">
              <button type="submit" name="remove_image" class="btn btn-danger btn-sm" onclick="return confirm('Remove image for this item?');">Remove</button>
            </form>
          <?php endif; ?>
        </div>
        <h3 class="m-05"><?= htmlspecialchars($item['name']) ?></h3>
        <p class="text-secondary text-sm m-05 lh-relaxed">
          <?= htmlspecialchars(substr($item['description'] ?? '', 0, 70)) ?>
          <?= strlen($item['description'] ?? '') > 70 ? '...' : '' ?>
        </p>
        <div class="price mt-1 mb-1"><?= format_price($item['price']) ?></div>
        <div class="grid-2col gap-05">
          <a href="?toggle=<?= $item['id'] ?>" class="btn btn-secondary btn-flex btn-sm text-center">
            <?= $item['is_available'] ? '❌ Disable' : '✓ Enable' ?>
          </a>
          <a href="?del=<?= $item['id'] ?>" class="btn btn-danger btn-flex btn-sm text-center" onclick="return confirm('Delete this item?');">
            🗑️ Delete
          </a>
        </div>
      </div>
      <?php endwhile; ?>
      <?php endif; ?>
    </div>

    <?php if(!$menuItems || $menuItems->num_rows === 0): ?>
      <div class="text-center p-3">
        <p class="text-lg text-secondary">No menu items yet. Add one to get started!</p>
      </div>
    <?php endif; ?>

    <p class="mt-2"><a href="dashboard.php">← Back to Dashboard</a></p>
  </div>
  <?php /* parser placeholder */ ?>
</body>
</html>