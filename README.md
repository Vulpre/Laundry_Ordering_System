# Laundry Ordering System

A PHP and MySQL web app for a laundry shop. Customers can register, place orders, track order progress, and review order history. Staff can manage orders and customers, update pricing, review reports, and configure notifications. The public landing page presents services, prices, shop hours, and contact information.

## Features

- Public shop landing page with services, pricing, hours, and order call to action
- Customer registration and sign-in
- Customer order placement, status tracking, notifications, and history
- Admin dashboard, order and user management, pricing, reports, and exports
- Order status labels for Received, Washing, Ready, and Picked up
- Responsive interface with shared styles and vector icons
- Optional email notifications through SMTP and PHPMailer
- Session, CSRF, rate-limit, input-validation, and password-hashing helpers

## Technology

- PHP with the `mysqli` extension
- MySQL or MariaDB
- HTML, CSS, and JavaScript
- PHPMailer is included in the repository under `PHPMailer/`

## Requirements

- PHP 8.0 or later recommended
- PHP extensions: `mysqli`, `filter`, `hash`, and `openssl` for secure SMTP
- MySQL or MariaDB server
- A web server with PHP support, such as Apache (XAMPP/WAMP) or PHP's built-in development server

## Setup

1. Clone or download this repository and place it somewhere your PHP server can read it.
2. Create a MySQL database and load a schema compatible with the application. **This repository currently does not include a database schema or seed-data SQL file.** The app expects the core `users`, `orders`, and `price_list` tables. Some notification and email settings tables are created by the app when their admin pages are first used.
3. Configure the database connection using either environment variables or a local config file. The local config is ignored by Git and should never be committed.

   Create `laundry_system/includes/config.local.php` with this shape, replacing the example values:

   ```php
   <?php
   return [
       'DB_HOST' => '127.0.0.1',
       'DB_USER' => 'your_database_user',
       'DB_PASS' => 'your_database_password',
       'DB_NAME' => 'laundry_system',
       'DB_CHARSET' => 'utf8mb4',
   ];
   ```

   The equivalent environment variables are `DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME`, and optionally `DB_CHARSET`. Environment variables take precedence over values in the local config file.

4. Start the app from the `laundry_system` directory:

   ```powershell
   cd laundry_system
   php -S localhost:8000
   ```

5. Open [http://localhost:8000/landing.php](http://localhost:8000/landing.php) for the public shop page or [http://localhost:8000/](http://localhost:8000/) for the sign-in page.

For Apache, point the document root or a virtual host at the `laundry_system` directory. Keep the repository's `PHPMailer` directory at the repository root because the email helper loads it from there.

## First admin account

Public registration creates customer accounts. The admin creation page is protected and requires an existing admin account. Create the first admin directly in the database using the app's password-hash format, or promote a registered account by changing its `role` to `admin` in the `users` table. After signing in as an admin, use **Create Admin** to add more administrators.

## Email notifications (optional)

Sign in as an admin and open **Email & Notification Settings**. Configure the SMTP host, port, username, password or app password, sender address, and notification preferences. SMTP settings are stored in the `email_settings` database table. If SMTP is not configured, the helper may fall back to PHP `mail()`, which requires a working mail transport on the server.

## Project layout

```text
.
├── PHPMailer/                 # Vendored email library
├── laundry_system/
│   ├── admin/                  # Admin pages and reporting tools
│   ├── css/                    # Shared design system and page themes
│   ├── includes/               # Sessions, security, DB helpers, notifications
│   ├── user/                   # Customer ordering and account pages
│   ├── landing.php             # Public shop landing page
│   ├── index.php               # Sign-in page
│   ├── register.php            # Customer registration
│   └── db_connect.php          # Database bootstrap
└── smoke_test.php              # Lightweight helper/security smoke checks
```

## Smoke checks

If PHP CLI is installed, run the included smoke checks from the repository root:

```powershell
php smoke_test.php
```

The smoke script exercises shared helper loading, URL base-path handling, password hashing, sessions, CSRF tokens, and rate limiting. It does not validate a database schema or SMTP delivery.

## Configuration and deployment notes

- Keep `laundry_system/includes/config.local.php` private; it is excluded by `.gitignore`.
- Use HTTPS in production so session cookies and credentials are protected in transit.
- Use a dedicated database account with only the permissions the app needs.
- Set up SMTP using an app password or service credential, not a personal account password.
- Back up the MySQL database and restrict access to reports, exports, and admin pages.
- Replace the sample shop contact details and prices in `laundry_system/landing.php` before publishing the public page.

## Current limitation

The repository has no checked-in schema for the core application tables. A new installation needs the matching database schema from the project owner or an existing deployment before the authenticated ordering and admin features can work. Adding and documenting a canonical schema would make fresh setup reproducible.
