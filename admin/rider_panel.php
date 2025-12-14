<?php
require_once '../config.php';
require_admin();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Rider Management - Admin</title>
  <link rel="stylesheet" href="../assets/style.css">
  <style>
    .card-container {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
      gap: 20px;
      margin: 30px 0;
    }
    
    .card {
      background: linear-gradient(135deg, #8B6F47 0%, #A0826D 100%);
      color: white;
      padding: 30px;
      border-radius: 12px;
      box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
      text-align: center;
      transition: transform 0.3s, box-shadow 0.3s;
    }
    
    .card:hover {
      transform: translateY(-5px);
      box-shadow: 0 8px 25px rgba(0, 0, 0, 0.3);
    }
    
    .card h3 {
      font-size: 24px;
      margin-bottom: 10px;
      margin-top: 0;
    }
    
    .card p {
      font-size: 14px;
      margin: 10px 0;
      opacity: 0.95;
    }
    
    .card a {
      display: inline-block;
      margin-top: 15px;
      padding: 10px 25px;
      background: white;
      color: #8B6F47;
      text-decoration: none;
      border-radius: 6px;
      font-weight: 600;
      transition: all 0.3s;
    }
    
    .card a:hover {
      background: #f0f0f0;
      transform: scale(1.05);
    }
    
    .info-section {
      background: #f9f9f9;
      padding: 20px;
      border-radius: 8px;
      margin: 20px 0;
      border-left: 4px solid #8B6F47;
    }
    
    .info-section h4 {
      margin-top: 0;
      color: #8B6F47;
    }
  </style>
</head>
<body>
  <div class="container">
    <header>
      <div class="logo">
        <h1>☕ Mist & Bliss Café</h1>
      </div>
      <nav class="top-nav">
        <a href="../index.php">Home</a>
        <a href="dashboard.php">Dashboard</a>
        <a href="menu.php">Menu</a>
        <a href="orders.php">Orders</a>
        <a href="../kitchen/login.php">Kitchen</a>
        <a href="users.php">Users</a>
        <a href="rider_panel.php" class="active">Rider Management</a>
        <a href="reports.php">Reports</a>
        <a href="../logout.php">Logout</a>
      </nav>
    </header>

    <div class="content">
      <h2>🚴 Rider Management</h2>
      
      <div class="info-section">
        <h4>📌 Rider Panel Access</h4>
        <p>Riders have their own dedicated interface for managing deliveries. Use the link below to access the rider panel or share it with your delivery staff.</p>
      </div>

      <div class="card-container">
        <div class="card">
          <h3>🚗 Rider Dashboard</h3>
          <p>Access the dedicated rider delivery management interface</p>
          <a href="../rider/login.php">Go to Rider Login</a>
        </div>
        
        <div class="card">
          <h3>📋 View All Riders</h3>
          <p>Manage rider accounts and permissions</p>
          <a href="users.php?role=rider">View Riders</a>
        </div>
        
        <div class="card">
          <h3>📊 Delivery Stats</h3>
          <p>View delivery performance and analytics</p>
          <a href="reports.php">View Reports</a>
        </div>
      </div>

      <div class="info-section">
        <h4>ℹ️ How it Works</h4>
        <ul style="margin: 10px 0; text-align: left;">
          <li><strong>Rider Login:</strong> Riders use their own login at the rider portal</li>
          <li><strong>Dashboard:</strong> See all pending deliveries with customer addresses</li>
          <li><strong>Status Updates:</strong> Update delivery status (Pending → Out for Delivery → Delivered)</li>
          <li><strong>Audit Trail:</strong> All status changes are logged for tracking</li>
        </ul>
      </div>

      <div class="info-section">
        <h4>🔗 Quick Links</h4>
        <p>
          <a href="../rider/login.php" style="color: #8B6F47; text-decoration: underline; font-weight: 600;">Rider Portal</a> |
          <a href="users.php" style="color: #8B6F47; text-decoration: underline; font-weight: 600;">Manage Users</a> |
          <a href="dashboard.php" style="color: #8B6F47; text-decoration: underline; font-weight: 600;">Back to Dashboard</a>
        </p>
      </div>
    </div>
  </div>

  <script src="../assets/app.js"></script>
</body>
</html>
