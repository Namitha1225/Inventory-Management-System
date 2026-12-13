# Stockroom Inventory Management System

A PHP and MySQL inventory application for tracking products, stock levels, and stock movement history. It includes separate administrator and staff workflows, low-stock indicators, and CSV export.

> The main application is served from the repository root. The `ims/` directory contains a separate, standalone MVC application with its own setup instructions in [`ims/README.md`](./ims/README.md).

## Features
- Product catalog with SKU, category, supplier, quantity, and per-product reorder level.
- Administrator and staff roles with role-based access to inventory and user management.
- Stock adjustment history with user attribution, before/after quantities, and notes.
- Dashboard search and filters, low-stock summaries, and CSV export.
- Session-based authentication with password hashing, CSRF checks, and login throttling.

## Requirements
- PHP 8.1 or later with PDO, `pdo_mysql`, and `mbstring`
- MySQL 5.7+ or MariaDB 10.4+

## Local setup

1. Start MySQL from XAMPP, Laragon, or your local MySQL installation.
2. Import [`database.sql`](./database.sql) using phpMyAdmin or the MySQL command line. This creates `inventory_db`, tables, sample products, and a development administrator account. **The script drops and recreates the application tables; back up any existing data before importing it.**
3. If needed, update the connection settings in [`config/db.php`](./config/db.php). XAMPP defaults are `root` with an empty password.
4. Serve the repository root:
   - **XAMPP/Laragon:** place the project under `htdocs` or `www`, then open `http://localhost/inventory-system/` (adjust the URL if the folder has a different name).
   - **PHP built-in server:** from the project directory run `php -S localhost:8000`, then open `http://localhost:8000`.
5. Sign in with the development account **admin / admin123** and change its password before using the app beyond local development.

## Configuration (`config/db.php`)
- `LOW_STOCK_LIMIT` — default reorder level for new products. Each product can have its own reorder level.
- `CURRENCY_SYMBOL` / `CURRENCY_DECIMALS` — currency shown in the dashboard.
- `SESSION_TIMEOUT` — inactivity timeout in seconds.

## Authentication and roles
Sign in or create an account on the combined [`login.php`](./login.php) page using its tabs; `signup.php` redirects to the sign-up tab for compatibility. Sign-in accepts a username or email. New public sign-ups always receive the `staff` role. Staff can view products and record stock movements; administrators can manage inventory and accounts. Admins can create accounts with either role and update other users' roles from **Manage users**. Only an administrator can grant the admin role, and admins cannot change their own role.

The database contains a seeded **admin / admin123** account for a fresh install. To change its password, generate a hash:
```sh
php tools/hash_password.php "your-new-password"
```
Then run `UPDATE users SET password_hash='<output>' WHERE username='admin';` in phpMyAdmin, replacing `<output>` with the generated hash.

For an existing database, back it up and import [`database_migration_rbac.sql`](./database_migration_rbac.sql) in phpMyAdmin instead of re-importing `database.sql` (which drops and recreates tables). This one-time migration gives existing accounts placeholder `.invalid` email addresses and keeps them as administrators, matching their previous full access. They can continue signing in with usernames.

After migration, sign in again so role-based routing uses your account role. Login attempts are limited per session (5 attempts, then a 1-minute pause). For a public server, use HTTPS and add IP-based rate limiting at the web server.

## Stock history
The `stock_movements` table records each stock change with its user, delta, before/after quantities, note and timestamp. Stock adjustments use a row-locked transaction and work through JSON/AJAX or standard POST.

For an existing RBAC database, back it up and import [`database_migration_stock_audit.sql`](./database_migration_stock_audit.sql) once in phpMyAdmin. If the RBAC migration has not yet been applied, run `database_migration_rbac.sql` first. Existing movement records retain their delta and note; before/after quantities and user attribution are unknown for historical rows and therefore remain blank. The stock audit migration is required before using the updated staff dashboard, activity page, or stock adjustment endpoint.

The staff dashboard provides clickable stock summaries, product/SKU search, category/status filters, CSV export and refresh. **Stock activity** includes product/user/date filters and paginated audit history.

## Project layout
- `config/` — database connection and shared validation/authentication helpers
- `includes/auth_check.php` — shared role authorization guard
- `includes/` — shared dashboard functions and navigation
- `pages/` — dashboard view templates
- `actions/` — product and stock POST handlers
- `assets/css/`, `assets/js/` — styles and responsive/live-search behavior
- `tools/` — development utilities

## Deployment notes

This project is intended as a local/demo application unless it has been hardened for your environment. Before exposing it publicly, use HTTPS, replace the default credentials, configure a dedicated least-privilege database user, and set up database backups and server-side rate limiting. Do not commit real credentials or production data to Git.
