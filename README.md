# Munim360

Munim360 is a single-location inventory and billing app built with Laravel 12, MySQL, Blade, Tailwind CSS, Alpine.js, ApexCharts and Lucide. It includes quick billing, stock history, supplier purchases, customer invoices, partial payments, returns, expenses, and reports.


Developer - Dipankar Raulo 


## Local setup

Use PHP 8.2 or later with `pdo_mysql`, `mbstring`, `dom`, `fileinfo` and `zip`, plus Composer, Node.js 20 or later, and a MySQL database. Create a database and grant a dedicated application user access to it.

```sh
composer install
npm ci
npm run build
cp .env.example .env
php artisan key:generate
```

On PowerShell, use `Copy-Item .env.example .env`. Set `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` in `.env`, then migrate and create your administrator.

```sh
php artisan migrate
php artisan munim360:admin
php artisan serve
```

Sign in at [http://localhost:8000](http://localhost:8000). Staff can use the operational modules. Administrators also manage products and prices, stock adjustments, business settings, users, cancellations, and backups.

On a fresh local database, you can seed sample products, invoices and stock history with `php artisan db:seed --class=DemoSeeder` in place of creating the first administrator. The demo account is `demo@munim360.test` with password `Munim360-Demo!`. The seeder exits if users or products already exist.

## Billing and invoices

Use **F2** to focus product search and **F9** to save a bill. Search by name, SKU, or barcode. Press **Enter** on an exact SKU or barcode to add it. Credit or partial sales require a customer. Invoices can be printed or downloaded in A4 or 80 mm thermal format. Share uses the device’s PDF share sheet where supported and downloads the file otherwise.

The app treats prices as tax-exclusive and stores money in paise and quantities to three decimal places. When a return exceeds the open balance, it records the difference as a refund. Returns can restock sellable items. Cancelling an unpaid invoice or purchase reverses its stock movements.

## PWA and deployment

Point the web server at `public/`, set `APP_URL` to the origin, set `APP_ENV=production` and `APP_DEBUG=false`, and serve the production build over HTTPS. Localhost also supports PWA installation. The service worker caches public assets and displays an offline page. Billing, stock updates, and workspace data require a connection.

Configure `DB_DUMP_BINARY` with the local path to `mysqldump` if it is outside PATH. Administrators can download a SQL database dump from Settings. Keep a separate backup of `storage/app/private` for product images and invoice logos.

## Tests

Run `vendor/bin/phpunit` with the PDO SQLite and ZIP extensions enabled. Tests use an isolated in-memory database.
