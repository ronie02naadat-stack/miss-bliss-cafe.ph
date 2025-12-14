# ☕ Mist & Bliss Cafe - POS System

A complete full-stack Point of Sale (POS) system for a café with admin dashboard, customer portal, and real-time order tracking.

## Features

### Admin Features
- **📊 Analytics Dashboard** with charts and metrics
  - Daily/weekly revenue tracking
  - Order status distribution
  - Top-selling items analysis
  - Customer statistics
  - Real-time order monitoring
- **📋 Menu Management**
  - Add/edit/delete menu items
  - Organize items by category
  - Toggle item availability
  - Price management
- **📦 Order Management**
  - Real-time order tracking
  - Update order status (Pending → Preparing → Ready → Completed)
  - Filter orders by status
  - View order details and items
  - Revenue reports

### Customer Features
- **🏠 User Dashboard**
  - View pending and completed orders
  - Total spending statistics
  - Active order monitoring
- **🛒 Ordering System**
  - Browse menu by category
  - Real-time order summary
  - Add items to cart with quantity
  - Live total calculation
- **📦 Order Tracking**
  - Visual order status timeline
  - Order history
  - Detailed order information
  - Order items breakdown

### Security
- User authentication (registration/login)
- Role-based access control (Admin/Customer)
- SQL injection prevention (prepared statements)
- Session management
- Password hashing

## System Architecture

### Database Schema
```
users
├── id (Primary Key)
├── username (Unique)
├── password (Hashed)
├── role (admin/customer)
└── created_at

menu_items
├── id (Primary Key)
├── name
├── description
├── price
├── category
├── image_url
├── is_available
└── created_at

orders
├── id (Primary Key)
├── user_id (Foreign Key)
├── status (pending/preparing/ready/completed/cancelled)
├── total_amount
├── order_time
└── completed_time

order_items
├── id (Primary Key)
├── order_id (Foreign Key)
├── menu_item_id (Foreign Key)
├── quantity
├── unit_price
└── subtotal

audit_log
├── id (Primary Key)
├── user_id (Foreign Key)
├── action
├── details
└── created_at
```

## File Structure

```
Mist & Bliss Cafe/
├── config.php              # Database configuration & utility functions
├── login.php               # User authentication
├── register.php            # User registration
├── logout.php              # Session termination
├── index.php               # Entry point (redirects to login)
├── assets/
│   └── style.css           # Café-themed CSS
├── admin/
│   ├── dashboard.php       # Analytics & charts dashboard
│   ├── menu.php            # Menu management
│   └── orders.php          # Order management & tracking
├── customer/
│   ├── dashboard2.php      # Customer dashboard
│   ├── order.php           # Order placement
│   └── myorders.php        # Order history & tracking
└── api/
    └── stats.php           # API endpoints for chart data
```

## Setup Instructions

### 1. Database Setup
Create a MySQL database named `mist_bliss_cafe`:

```sql
CREATE DATABASE IF NOT EXISTS mist_bliss_cafe;
```

### 2. Installation
1. Place files in `C:\xampp3\htdocs\Mist & Bliss Cafe\`
2. Ensure MySQL is running
3. Navigate to `http://localhost/Mist & Bliss Cafe/`

### 3. First Time Setup
- The system automatically creates all required tables
- Create an admin account through registration and manually update the role in the database:
  ```sql
  UPDATE users SET role='admin' WHERE username='admin_username';
  ```

### 4. Testing
- **Admin**: Use admin credentials to access `/admin/dashboard.php`
- **Customer**: Use customer credentials to access `/customer/dashboard2.php`

## API Endpoints

All API endpoints return JSON and require admin authentication.

### `/api/stats.php?action=daily_revenue&period=7`
Returns daily revenue data for specified period (default: 7 days)

### `/api/stats.php?action=hourly_orders`
Returns hourly order count for today

### `/api/stats.php?action=top_items&limit=10`
Returns top selling items with quantity and revenue

### `/api/stats.php?action=status_distribution&date=2024-01-01`
Returns order count by status for specified date

### `/api/stats.php?action=customer_stats`
Returns total and this-month customer count

### `/api/stats.php?action=revenue_summary`
Returns revenue summary (today, this month, this year)

## Color Scheme (Café Theme)

- **Primary Brown**: #6B4423
- **Tan/Gold**: #D4A574
- **Cream**: #F5EEE6
- **Dark**: #36514E
- **Accent Orange**: #D97706

## Technologies Used

- **Backend**: PHP 7.4+
- **Database**: MySQL 5.7+
- **Frontend**: HTML5, CSS3, JavaScript (Vanilla)
- **Charts**: Chart.js
- **Server**: Apache (XAMPP)

## Key Features Implementation

### Real-time Order Status
Orders flow through: Pending → Preparing → Ready → Completed

Customers see visual timeline of their order status, and admin can update status in real-time.

### Analytics Dashboard
- Line chart for weekly revenue trends
- Doughnut chart for order status distribution
- Table of top-selling items
- Real-time statistics cards

### Cart System
Live JavaScript-based cart with:
- Real-time quantity updates
- Automatic total calculation
- Item removal capability
- Form validation

### Responsive Design
- Mobile-friendly layout
- Adaptive grid system
- Touch-friendly interface
- Tested on mobile, tablet, desktop

## Security Considerations

1. **SQL Injection Prevention**: All queries use prepared statements
2. **Password Security**: Passwords hashed with PASSWORD_DEFAULT
3. **Session Management**: Automatic session destruction on logout
4. **Role-based Access**: Separate authentication for admin/customer
5. **Input Validation**: Server-side validation on all forms

## Future Enhancements

- [ ] Payment gateway integration
- [ ] SMS notifications for order status
- [ ] Email receipts
- [ ] Inventory tracking
- [ ] Staff management
- [ ] Advanced reporting
- [ ] Customer loyalty program
- [ ] Multi-location support
- [ ] QR code ordering
- [ ] Mobile app

## Support & Troubleshooting

### Database Connection Error
- Ensure MySQL is running
- Check credentials in `config.php`
- Verify database `mist_bliss_cafe` exists

### Login Issues
- Clear browser cookies and session cache
- Verify user account exists in database
- Check password is correct

### CSS Not Loading
- Verify file path in HTML headers
- Clear browser cache
- Check file permissions

## License

This system is proprietary to Mist & Bliss Cafe. All rights reserved.

## Developer

Built with ☕ for Mist & Bliss Cafe
