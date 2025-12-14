SET SESSION sql_mode='';
CREATE DATABASE IF NOT EXISTS mist_bliss_cafe CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE mist_bliss_cafe;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS notes TEXT;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS total_amount DECIMAL(10,2);
ALTER TABLE order_items ADD COLUMN IF NOT EXISTS unit_price DECIMAL(10,2);
ALTER TABLE order_items ADD COLUMN IF NOT EXISTS subtotal DECIMAL(10,2);
SELECT 'Schema columns added successfully' as status;
