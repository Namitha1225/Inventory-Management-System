# Stockroom Inventory Management System

Standalone PHP 8.2+ MVC application, designed for MySQL 8.0+ (also verified with MariaDB 10.11). It lives in `ims/` so it does not replace the legacy Inventory Management System.

## Project layout

```text
ims/
├── app/
│   ├── Controllers/       # Auth, dashboard, inventory, workflow, reports, integrations
│   ├── Core/              # Router, PDO, auth/session, CSRF, views
│   ├── Models/            # Product and dashboard queries
│   ├── Services/          # Transactional stock, reordering, signed webhooks
│   └── Views/             # Responsive application screens
├── config/config.php      # Environment-based database and session config
├── public/
│   ├── assets/            # Application CSS and vanilla JavaScript
│   ├── .htaccess          # Front-controller rewrite
│   └── index.php          # Application entry point and routes
├── schema.sql             # MySQL schema, triggers, and sample data
├── Dockerfile
└── docker-compose.yml
```

## XAMPP setup (Windows)

1. Start **Apache** and **MySQL** from the XAMPP Control Panel.
2. Import `ims/schema.sql` using phpMyAdmin or the XAMPP shell. For PowerShell:

   ```powershell
   Get-Content -Raw -LiteralPath 'C:\xampp\htdocs\inventory-system\ims\schema.sql' |
     & 'C:\xampp\mysql\bin\mysql.exe' --protocol=TCP -h 127.0.0.1 -u root
   ```

   **Warning:** `schema.sql` creates `stockroom_ims` and drops/recreates its tables. It is a clean-install/demo-data script, not a production upgrade migration. Back up the database before re-importing.

3. Configure `IMS_DB_DSN`, `IMS_DB_USER`, and `IMS_DB_PASSWORD` for Apache if the local MySQL credentials differ from the development defaults (`root` with an empty password). For real deployments, create a dedicated database user limited to `stockroom_ims`; do not use the MySQL root account.
4. Open **`http://localhost/inventory-system/ims/public/`**. Apache must allow `.htaccess` overrides (`AllowOverride All`) for front-controller routes.
5. Sign in with one of the seeded development accounts:

   | Login | Role | Initial password |
   | --- | --- | --- |
   | `admin@inventory.io` | Administrator | `Admin@123` |
   | `warehouse` | Inventory Manager | `admin123` |
   | `clerk` | Staff | `admin123` |

   Change all development passwords immediately using **Change password**. Remove or disable unused demo accounts before deployment. `IMS_APP_KEY` must be set to a persistent random value of at least 32 characters to create webhooks; changing it later makes existing encrypted webhook secrets unreadable.

Generate a key in PowerShell:

```powershell
& 'C:\xampp\php\php.exe' -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Set environment values where the Apache process can read them, then restart Apache. XAMPP installations running Apache as a Windows service may need these variables in the service's environment rather than only the interactive user's environment.

## Authentication and access

The sign-in page includes a Staff self-registration tab. New registrations are limited to the Staff role and assigned an active default location; only administrators can provision or promote accounts through **Users & roles**. Usernames and email addresses are checked against database unique constraints, with a browser-local duplicate hint as an additional convenience. Passwords are hashed, forms use CSRF protection, and new passwords must be at least 12 characters. The demo admin autofill uses `admin@inventory.io` / `Admin@123`; replace demo credentials before deployment.

## Laragon setup

1. Put the project under Laragon's `www` directory, or point an Apache virtual host's document root to `ims/public`.
2. Start Apache and MySQL from Laragon.
3. Import `ims/schema.sql` into the local MySQL/MariaDB server. The script creates the separate `stockroom_ims` database.
4. Set `IMS_DB_DSN`, `IMS_DB_USER`, and `IMS_DB_PASSWORD` for the Apache process. Set `IMS_APP_KEY` before creating webhook endpoints.
5. Browse to the virtual-host URL, or to `http://localhost/<project>/ims/public/` if using the default Laragon host. Ensure Apache rewrite and `.htaccess` overrides are enabled.

## Docker setup

1. Copy `.env.example` to `.env`.
2. Replace all placeholder passwords and generate a persistent `IMS_APP_KEY` (the PowerShell command above works; use `openssl rand -hex 32` where OpenSSL is available).
3. From `ims/`, run:

   ```sh
   docker compose up --build
   ```

4. Open **http://localhost:8080**. MySQL initializes `stockroom_ims` from `schema.sql` on the first run; the database volume keeps data across restarts.

   **Warning:** `docker compose down -v` deletes the database volume. The initialization script is rerun only when creating a fresh volume.

## Implemented workflows

- Session login/logout, password hashing/verification, CSRF-protected forms, per-request active-user/role refresh, three roles, admin user creation/deactivation, location assignments, and location-scoped query/action checks.
- Dashboard metrics, inventory catalog with metadata editing, product/barcode/QR display, stock adjustment, activity ledger filters, and CSV journal export.
- Transactional receiving, sales order reservation/pick/pack/ship, FEFO allocation, inter-location transfers, inspected returns, immutable stock-movement triggers, and non-negative stock/reservation checks.
- 30-day sales-velocity reorder suggestions and supplier/location-grouped draft purchase orders.
- Bearer-key JSON stock query/order intake at `/api/v1/stock-sync`; API keys are stored as SHA-256 hashes and can be location-scoped.
- HMAC-SHA256 webhooks for low-stock and shipped-order events. Webhook secrets are encrypted using `IMS_APP_KEY`; outbound delivery rejects non-public IPv4 targets and does not follow redirects.
- Dashboard charts and barcode/QR generation load Chart.js, JsBarcode, QRCode.js, and Bootstrap 5 from CDNs; those features require browser internet access.

## API examples

Stock query (use the key from the Integrations screen):

```sh
curl -H "Authorization: Bearer sk_<key>" \
  "http://localhost/inventory-system/ims/public/api/v1/stock-sync?location_id=1&sku=KB-MX-001"
```

External order intake reserves stock atomically and is idempotent on `(sales_channel, external_reference)`:

```sh
curl -X POST \
  -H "Authorization: Bearer sk_<key>" \
  -H "Content-Type: application/json" \
  -d '{"location_id":1,"sales_channel":"Web Store","external_reference":"WEB-10023","items":[{"sku":"KB-MX-001","quantity":1}]}' \
  "http://localhost/inventory-system/ims/public/api/v1/stock-sync"
```

## Production hardening still required

This is a functional starter application, not a certified production deployment. Before exposing it publicly: use HTTPS and a dedicated least-privilege DB account; replace development users/passwords; configure backups, monitoring and rate limits; verify policies and accounting mappings; and test against your own concurrency, restore and deployment requirements. Webhook delivery is synchronous and has no retry queue. There are no vendor-specific Shopify/Amazon clients, payment integrations, or complete serial-number pick/scan reconciliation; the generic stock API and FEFO batch allocation are the integration boundary. The turnover denominator uses current inventory valuation as a proxy because historical inventory snapshots are not yet stored.
