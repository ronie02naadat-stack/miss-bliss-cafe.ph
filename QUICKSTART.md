## Quick Start Guide for Mist & Bliss Cafe POS

### Step 1: Run Database Maintenance
If you encounter any database errors, visit:
```
http://localhost/Mist & Bliss Cafe/maintenance.php
```

This will automatically add any missing columns to your database.

### Step 2: Create Admin Account
1. Go to `http://localhost/Mist & Bliss Cafe/register.php`
2. Register a new account (e.g., username: `admin`, password: `admin123`)
3. Open phpMyAdmin and run:
```sql
UPDATE users SET role='admin' WHERE username='admin';
```

### Step 3: Access the System

**Admin Panel**: `http://localhost/Mist & Bliss Cafe/admin/dashboard.php`
- Login with admin credentials
- Add menu items
- Manage orders
- View analytics

**Customer Portal**: `http://localhost/Mist & Bliss Cafe/customer/dashboard2.php`
- Login with customer credentials
- Place orders
- Track order status

### Step 4: Add Sample Menu Items (via Admin)
1. Go to Menu Management
2. Add items like:
   - Espresso - ₱150
   - Latte - ₱200
   - Cappuccino - ₱200
   - Americano - ₱120
   - Iced Coffee - ₱180

### Troubleshooting

**Error: "Unknown column 'total_amount'"**
- Visit `maintenance.php` to auto-fix database schema

**Can't login**
- Make sure you're registering first at `register.php`
- Check that username/password are correct
- Clear browser cookies

**CSS not showing**
- Hard refresh your browser (Ctrl+Shift+R)
- Check that Apache is running in XAMPP

**Database connection error**
- Make sure MySQL is running in XAMPP
- Check config.php has correct credentials
- Verify database `mist_bliss_cafe` exists

### Default Credentials (After Setup)
- Admin: `admin` / `admin123`
- Customer: `customer` / `customer123`

### Important Notes
- Always run `maintenance.php` first if you get column errors
- The system will auto-create tables on first run
- All passwords are hashed and secure
- Orders are tracked in real-time

Enjoy your Mist & Bliss Cafe POS System! ☕
