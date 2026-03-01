# Shop Manager

A simple shop management website for **shop owners** and **shop keepers**. Built with HTML, CSS, PHP, and MySQL for use with XAMPP.

## Features

- **Login** — Separate accounts for owner and shop keepers.
- **Price check** — Search products by name to get price.
- **Record sale** — Add items and quantities; stock is reduced automatically.
- **Products** (owner only) — Card-based UI, add/edit/delete products, set reorder levels, and upload/remove product images.
- **Profile settings** — Update full name/username, upload profile photo, and remove profile photo.
- **Low stock** (owner only) — List of products at or below reorder level, dashboard alert, and clear/dismiss action.
- **Reports** (owner only) — Daily total, by product, by date range, by staff, profit summary, top products by margin, dead stock, slow-moving stock; **printable**.
- **Users** (owner only) — Add shop keepers or other owners.
- **Sidebar navigation** — Left-side collapsible sidebar with inline SVG icons (desktop) and mobile menu toggle.

## Requirements

- XAMPP (Apache + MySQL + PHP 7.4+)

## Setup

1. **Copy the project** into XAMPP’s `htdocs` folder, e.g.  
   `C:\xampp\htdocs\Shop Website\`

2. **Start XAMPP** — Start Apache and MySQL.

3. **Create the database**
   - Open phpMyAdmin: http://localhost/phpmyadmin
   - Create a new database or run the SQL file:
   - Import `database.sql` (creates database `shop_db` and tables).

4. **Configure database** (if needed)  
   Edit `config/database.php` and set:
   - `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` (default: `root` with no password).

5. **Set passwords (recommended)**  
   In the browser open:  
   `http://localhost/Shop%20Website/setup_passwords.php`  
   This sets:
   - **owner** / **owner123**
   - **keeper** / **keeper123**  
   Then delete or rename `setup_passwords.php` for security.

6. **Log in**  
   Open: `http://localhost/Shop%20Website/`  
   Use **owner** / **owner123** (or **owner** / **password** if you didn’t run the setup script).

## Default logins (before setup_passwords.php)

- **owner** / **password**
- **keeper** / **password**

## Roles

- **Owner** — Full access: dashboard, price check, record sale, products, low stock, reports, users.
- **Shop keeper** — Price check and record sale only.

## Design

- Blue and white theme.
- Fixed left sidebar on desktop, responsive top menu on smaller screens.
- Toast notifications and lightweight modal interactions.

## File structure

```
Shop Website/
├── config/
│   └── database.php      # DB connection
├── css/
│   └── style.css         # Blue & white styles
├── includes/
│   ├── auth.php          # Login / role checks
│   ├── header.php        # Shared sidebar/top navigation
│   └── footer.php        # Shared closing tags + scripts
├── js/
│   └── app.js            # Navigation, forms, record-sale lines, modal behavior
├── uploads/
│   ├── product_images/   # Uploaded product images
│   └── profile_photos/   # Uploaded profile photos
├── database.sql          # Run in phpMyAdmin
├── setup_passwords.php   # Run once, then remove
├── index.php             # Redirect to login or dashboard
├── login.php
├── logout.php
├── dashboard.php
├── price-check.php
├── record-sale.php
├── products.php          # Owner only
├── low-stock.php         # Owner only
├── reports.php           # Owner only, printable
├── users.php             # Owner only
└── README.md
```

## Printing reports

On the Reports page, choose the report type and date(s), then click **Print report**. The browser print dialog will open; navigation and report controls are hidden when printing.

## Notes

- The app includes runtime schema guards for newer columns (for example, profile photos, product images, and cost-tracking fields) so existing databases can be upgraded automatically on page load.
