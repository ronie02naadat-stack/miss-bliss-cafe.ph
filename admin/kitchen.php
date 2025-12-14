<?php
// Permanent redirect: admin/kitchen.php -> /kitchen/login.php
// Provide a human-friendly HTML page and meta-refresh for browsers.
http_response_code(301);
header('Location: ../kitchen/login.php', true, 301);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Kitchen Portal Moved</title>
  <meta http-equiv="refresh" content="3;url=../kitchen/login.php">
  <style>
    body { font-family: system-ui, -apple-system, Segoe UI, Roboto, 'Helvetica Neue', Arial; background:#f8f8f8; color:#333; }
    .box { max-width:700px; margin:6rem auto; background:white; padding:2rem; border-radius:10px; box-shadow:0 8px 30px rgba(0,0,0,0.08); text-align:center; }
    a.button { display:inline-block; margin-top:1rem; padding:0.6rem 1.1rem; background:#8B6F47; color:white; border-radius:6px; text-decoration:none; font-weight:600; }
  </style>
</head>
<body>
  <div class="box">
    <h1>Kitchen Portal Moved</h1>
    <p>The Kitchen Display System has a dedicated portal.</p>
    <p>You will be redirected to the Kitchen login in a few seconds.</p>
    <p>If you are not redirected, <a class="button" href="../kitchen/login.php">click here to go to the Kitchen login</a>.</p>
    <p style="margin-top:1rem;color:#666;font-size:0.9rem">Note: This is a permanent move — update any bookmarks to <code>/kitchen/login.php</code>.</p>
  </div>
</body>
</html>
