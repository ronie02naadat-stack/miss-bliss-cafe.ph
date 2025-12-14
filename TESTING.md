6) Send Test Email
 - You can send a test email directly from **Admin → Settings** by filling the **Test Email Recipient** field (optional) and clicking **Send test email**. The form saves the SMTP settings first so the test uses the latest configuration, and then attempts delivery. Success/failure is reported as a flash message.

Installing PHPMailer via Composer (helper)
 - If Composer is not available on your system, there's a helper PowerShell script included to guide installation: `scripts/install_phpmailer.ps1`.
 - On Windows/XAMPP you can run (from project root in PowerShell):

```powershell
.\scripts\install_phpmailer.ps1
```

 - Or, if Composer is installed globally, run:

```bash
composer require phpmailer/phpmailer --no-interaction --prefer-dist
```

Once installed, the app will use PHPMailer for SMTP delivery when SMTP host is configured in Admin → Settings. If PHPMailer is not present, the app falls back to PHP's `mail()` and logs a notice.

Test email from Admin
Testing Checklist for Mist & Bliss Cafe

1) Prerequisites
- Run the site under Apache (XAMPP) with PHP and MySQL configured.
- Ensure `assets/menu_items/` and `assets/menu_items/thumbs/` are writable by the web server user.
- The GD extension should be installed for thumbnail generation. Test via `php -m | grep gd` or `phpinfo()`.
- For email testing on local dev, consider using MailHog or Mailtrap and configure `email_smtp_host`/`email_smtp_port` in settings, or set `email_notifications_enabled` to `false` and inspect server logs.
  - For environment checks (GD, OpenSSL, CLI path, etc) use the admin check page: `http://<your-host>/admin/environment.php`.

2) Image Upload / Remove
- Go to `admin/menu.php` and find a menu item card.
- Use the "Choose file" control to upload an image (jpg/png). Submit the upload; you should be redirected and see a success flash message.
- Confirm files:
  - Original image saved under `assets/menu_items/` (filename is sanitized/unique).
  - Thumbnail created under `assets/menu_items/thumbs/` (JPEG).
- Confirm the image shows in:
  - `admin/menu.php` (in the item card)
  - `customer/order.php` (main menu listing) — uploaded images should appear on the product cards so customers see them when placing an order
  - When placing an order and viewing `customer/myorders.php` the item lines should show a thumbnail if present
  - `rider/dashboard.php` and `admin/orders.php` should show thumbnails in order views
  - Confirm `rider/dashboard.php` thumbnail strip prefers generated thumbnails (`assets/menu_items/thumbs/`) so smaller images are used for quick loads
  - `admin/print_order.php` should include a small thumbnail column
- Remove the image using the 'Remove Image' action and confirm the DB fields are cleared and files are deleted.

3) Emails (Order confirmation + Status update)
- Enable `email_notifications_enabled` in site settings or use SMTP settings for a mail catcher (MailHog recommended).
- Place an order with at least one item that has an image.
- Inspect the outbound confirmation email (or MailHog capture):
  - The body should include an "Items:" section listing each item and, if available, an "Image: <absolute URL>" link next to the item.
  - Note: emails are currently plain text. If you want HTML emails with embedded images, see note below.
  - To test embedded thumbnails in emails: enable **Embed thumbnails in order emails** under Admin → Settings and use a mail catcher (MailHog). The email will include inline thumbnails for items with images when enabled.

  Quick email preview (no SMTP required)
  - You can preview how order confirmation emails will look (with thumbnails inlined) using the admin preview page:

    - Open: `http://<your-host>/admin/email_preview.php` (or provide `?order_id=` to preview a specific order)
    - The preview inlines thumbnail images as base64 data URIs so you can visually inspect the HTML without sending an email.

  Use MailHog or your SMTP settings to test actual delivery when you're ready.

  Quick local thumbnail test
  - You can run a small helper to generate a thumbnail from any image file (useful if you can't upload through the UI):

  ```bash
  php bin/test_thumbnail.php /full/path/to/sample.jpg
  ```

  This writes a JPEG thumbnail under `assets/menu_items/thumbs/` and prints the path. It requires the GD extension to be enabled.

  Note: on some Windows XAMPP setups the `php` executable may not be in your PATH. If `php` is not recognized, run it via the full path, for example:

  ```powershell
  "C:\\xampp\\php\\php.exe" bin/test_thumbnail.php C:\full\path\to\sample.jpg
  ```

4) Troubleshooting
- If thumbnails are not created:
  - Confirm GD extension is enabled.
  - Check PHP error logs and `assets/menu_items/thumbs/` file permissions.
- If image URLs in emails are not absolute, ensure the site is running via a web host with `$_SERVER['HTTP_HOST']` set (sending emails from CLI may produce incomplete host info).

5) Next steps (optional)
- Implement HTML multipart emails and embed inline thumbnails using PHPMailer (recommended for richer receipts).
- Add automated PHP linting (CI) and unit tests where feasible.

If you'd like, I can implement the HTML/email embedding step next and add a small `phpunit` test harness for linting and basic behavior checks.