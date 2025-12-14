<?php
include('../config.php');
require_admin();

$php_version = PHP_VERSION;
$sapi = PHP_SAPI;
$php_binary = defined('PHP_BINARY') ? PHP_BINARY : null;
$gd_loaded = extension_loaded('gd') || function_exists('gd_info');
$gd_info = $gd_loaded ? (function_exists('gd_info') ? gd_info() : []) : [];
$mail_available = function_exists('mail');
$openssl = extension_loaded('openssl');
$mysqli = extension_loaded('mysqli');

?><!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Environment Check - Mist & Bliss Cafe</title>
  <link rel="stylesheet" href="../assets/style.css">
  <style>
    .env-box { background:white; padding:1.5rem; border-radius:8px; box-shadow:var(--shadow-soft); max-width:900px; margin:2rem auto; }
    .ok { color: #065F46; font-weight:700; }
    .warn { color: #854D0E; font-weight:700; }
    .bad { color: #991B1B; font-weight:700; }
    table.env { width:100%; border-collapse: collapse; }
    table.env td { padding:8px; border-bottom:1px solid #eee; }
  </style>
</head>
<body class="has-sidebar">
  <?php include __DIR__ . '/../includes/admin_nav.php'; ?>
  <div class="container">
    <h1>Environment Check</h1>
    <div class="env-box">
      <table class="env">
        <tr><td>PHP Version</td><td><?= htmlspecialchars($php_version) ?> (SAPI: <?= htmlspecialchars($sapi) ?>)</td></tr>
        <tr><td>PHP Binary (CLI)</td><td><?= htmlspecialchars($php_binary ?? 'Not available in this SAPI') ?></td></tr>
        <tr><td>GD extension</td><td><?= $gd_loaded ? '<span class="ok">Available</span>' : '<span class="bad">Not available</span>' ?></td></tr>
        <?php if ($gd_loaded && !empty($gd_info)): ?>
          <tr><td>GD Info</td><td>
            Version: <?= htmlspecialchars($gd_info['GD Version'] ?? 'unknown') ?><br>
            FreeType Support: <?= !empty($gd_info['FreeType Support']) ? 'Yes' : 'No' ?><br>
            PNG Support: <?= !empty($gd_info['PNG Support']) ? 'Yes' : 'No' ?><br>
            JPEG Support: <?= !empty($gd_info['JPEG Support']) ? 'Yes' : 'No' ?><br>
          </td></tr>
        <?php endif; ?>
        <tr><td>mail() available</td><td><?= $mail_available ? '<span class="ok">Yes</span>' : '<span class="warn">No (CLI or config may be required)</span>' ?></td></tr>
        <tr><td>OpenSSL extension</td><td><?= $openssl ? '<span class="ok">Loaded</span>' : '<span class="warn">Not loaded</span>' ?></td></tr>
        <tr><td>MySQLi extension</td><td><?= $mysqli ? '<span class="ok">Loaded</span>' : '<span class="bad">Not loaded</span>' ?></td></tr>
      </table>

      <hr>
      <p><strong>Notes:</strong></p>
      <ul>
        <li>If GD is not available, the app cannot generate thumbnails; enable the <code>gd</code> extension in PHP (XAMPP: enable via php.ini).</li>
        <li>If PHP CLI is not in PATH on Windows, run CLI scripts with the full path such as <code>"C:\\xampp\\php\\php.exe" bin/test_thumbnail.php &lt;path-to-file&gt;</code>.</li>
        <li>Use a mail catcher like MailHog for local email testing; if <code>mail()</code> is not available or unreliable, integrate SMTP/PHPMailer.</li>
      </ul>

    </div>
  </div>
</body>
</html>
