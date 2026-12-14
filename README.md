# Seventy Five Inn

A PHP and MySQL reservation website for a fictional Makati hotel. It includes the public site, customer portal and staff console. The supplied visual reference guided the typography, colors, 75 emblem, navigation, search bar and page layouts. The bundled property photographs are generated illustrations. Names, contact details, policies, reviews, rates, transactions and example stays are fictional.

## This computer

The database is already imported into the local XAMPP MariaDB instance. A dedicated local database user has SELECT, INSERT, UPDATE and DELETE on this schema. Its generated password lives only in the untracked `config/local.php`. Keep that file private. Skip the fresh installation instructions on this machine.

- **XAMPP** — Start Apache and MySQL, then open [localhost/SLD - PROJECT/](http://localhost/SLD%20-%20PROJECT/) in Chrome. Apache serves the copy at `C:\xampp\htdocs\SLD - PROJECT`. Edit that copy in VS Code for changes to appear there. Keep the root `.htaccess` in place. It routes the folder address into `public/` and blocks access to private files. No separate PHP terminal is needed.
- **Standalone PHP** — Start MySQL, open this folder in VS Code and run `.\start-local.ps1` in its PowerShell terminal. Open [the hotel on port 8769](http://127.0.0.1:8769/). Keep the terminal open. Stop with Ctrl+C. If PowerShell script execution is disabled, use the direct PHP command below.
- The two copies can share the database. Files, uploaded photographs and session cookies are separate. For password reset links on XAMPP set `APP_URL` in the Apache copy's `config/local.php` to `http://localhost/SLD%20-%20PROJECT/`. For image uploads, enable `extension=gd` in the Apache PHP configuration and restart Apache.
- To set up hotel management, follow the administrator step below. There are no default passwords.
- Use Sign In → Create Account with a different email to test guest bookings. Use separate browser profiles to keep different logins active simultaneously.

## First administrator

From the project root, replace the example address and name with the administrator's own details.

```powershell
& C:\xampp\php\php.exe bin/account.php init "manager@example.org" "Hotel Manager"
```

The CLI prints a randomly generated password once. Save it privately, sign in at the normal sign-in page and change the password in Settings. The change signs you out. The setup command refuses a second administrator. Create staff accounts in Settings, provide the initial credentials privately, then have staff change their password under My Account. Deactivating a staff account invalidates its sessions.

## Fresh installation

1. Install PHP 8.2+ with PDO MySQL, mbstring, fileinfo, session and GD. Use MySQL 8.0.16+ or compatible MariaDB with InnoDB. The tested setup used XAMPP PHP 8.5.13 and MariaDB 10.11.19 on Windows. VS Code is convenient. Apache and phpMyAdmin are needed for the browser-based database import. No Composer or Node build is required.
2. Start MySQL and Apache in XAMPP. Open [phpMyAdmin](http://localhost/phpmyadmin/). Check that `hotel_reservation_system` is unused. The SQL script targets a fresh database. Never reimport over an existing installation.
3. Select the server's Import tab, choose `database/hotel_reservation_system.sql`, set UTF-8 and SQL, and click Import. The script creates and selects the database. If your hosting account cannot create databases, create that name with utf8mb4_unicode_ci in phpMyAdmin first, then import a copy without the CREATE DATABASE line. Confirm 24 tables, 10 rooms and six sample reservations. No users or passwords are seeded.
4. In phpMyAdmin, create a local database user with a unique long password. Give it only SELECT, INSERT, UPDATE and DELETE on this database. Copy `config/local.example.php` to `config/local.php` and fill in host, port, username and password. The same environment variable names override the local file. Keep secrets, backups, SQL and sessions outside the web root.
5. Grant the web process write access to `storage/` and `public/uploads/`. Only `public/` should be served. Run the PowerShell launcher or the equivalent command below. Omit the GD option if GD is already enabled.

```powershell
New-Item -ItemType Directory -Force -Path storage | Out-Null
& C:\xampp\php\php.exe -d extension=gd -d "upload_tmp_dir=$PWD\storage" -S 127.0.0.1:8769 -t public
```

6. Visit the local address for the chosen mode above. For XAMPP folder access, Apache 2.4 must honor `.htaccess` and have mod_rewrite enabled. Verify the configuration file and SQL paths return 403. For production, use a dedicated virtual host pointing only at the absolute public directory, disable directory indexes and script execution inside uploads, and configure GD and the PHP upload directory. Run the administrator command in a terminal.
7. For an empty operational installation, review the fictional inventory, promotions and policies and omit the sample section starting at `INSERT INTO guests` before the first import. Replace the hotel details and photos before taking real bookings. Import the full file for the demo.

## Account registration and email delivery

Guests create an account with one form containing full name, email, password, confirm password and agreement to the hotel policies. Valid email addresses from any provider are accepted. Registration completes immediately and returns the guest to Sign In. Passwords require at least 12 characters and are securely hashed. Duplicate emails are rejected. Registration works without an email sender or a verification code.

On localhost, open **Admin → Settings → Automatic email delivery**. Connect a dedicated Gmail address with a Google App Password and confirm the hotel admin password. The site automatically uses SMTP with STARTTLS on port 587. It tests the sender by emailing itself before saving the configuration. No PHP configuration edits or Apache restart are required for this method. The alternative PHP mail transport is used only when no Gmail sender is connected and `MAIL_ENABLED` is 1.

Protect the server's private `storage/` directory and exclude it from exports. The sender file there contains a retrievable App Password. Disconnect the sender in Settings and revoke its App Password at Google when retiring the connection. For remote password resets, set `APP_URL` to the public HTTPS root with a trailing slash. Localhost links only work on the server computer.

Email delivery is used for password reset messages. The test suite captures these messages locally in a disposable folder.

## Booking and payments

In **Room Management → Room Categories**, choose Public or Private and select **Save Visibility**, or edit **Category visibility** inside the category form. A private category hides every room in that category from guest pages and prevents new bookings through saved links or checkout drafts. Existing reservations and payments remain accessible. Returning the category to Public preserves individual room visibility preferences. Apply database/migrations/003_category_visibility.sql once to an existing installation. New installations include this field.

In **Rooms → Edit Room**, choose **Private** under **Room visibility** to exclude a room number from guest searches and all new allocations. Existing stays and staff inventory remain accessible. A room type stays listed while it has a public, non-archived room. Set visibility back to **Public** to restore it. For an older MariaDB installation, apply [the room visibility migration](database/migrations/001_room_privacy.sql) once to the existing hotel database. New installations include this field.

- Browse and search anonymously. The initial stay uses 1 guest and 1 room so single-occupancy categories appear when browsing. Explicit guest and room counts still filter by combined capacity and actual availability. Sign in before checkout so the reservation belongs to a single verified session. Registration returns you to sign-in, which resumes the selected dates. Each checkout covers 1–10 rooms of one category for up to 90 nights. The guest count must fit the combined capacity. Each room is charged at the nightly rate regardless of guest count. Change room type on Booking Details to compare rates. An unavailable stay still shows an estimate, and checkout requires rooms that are free for the full stay. Dates use Manila time. The booking draft is session-based. Finish one checkout at a time.
- The overlap rule is `existing.arrival < new.departure AND existing.departure > new.arrival`. Pending, confirmed and checked-in stays hold inventory. Checkout day can be the next arrival day. The transaction locks the category and available rooms, repeats availability and pricing checks, then writes the reservation, room assignments, unique room-night rows, payment state and activity. The application releases room-night rows on cancellation or checkout, preserving history. Use the application for booking changes. Direct SQL changes can bypass workflow rules.
- Pricing uses integer centavos. The highest eligible stay discount is applied once, followed by separately rounded tax and service fees. The demo settings are 12% and 5%. They are configurable examples. Prices, running totals and discounts are checked on the server. Changes to dates, quantity or category reprice unpaid bookings. Old amounts and room assignments are logged.
- New bookings require a 10% down payment on the discounted total including taxes and fees, rounded to centavos. Collect it externally at reception or by bank transfer. Guests enter a receipt reference. In Payment Details, check the receipt against hotel records before verifying the deposit, then confirm the reservation. Staff creating a manual reservation must verify the receipt immediately. Record the remaining balance separately to issue an invoice. Cancellation does not transfer money. Record actual refunds separately. A stay with a deposit can only be edited without changing its price. Older reservations without deposit events retain the original full-payment workflow.
- Staff confirm pending bookings, check guests in during their stay, and check them out after recording payment. Pending reservations hold inventory until a staff decision. Review open requests and no-shows daily. Guests submit change and cancellation requests through My Reservations. Staff apply edits and tick approval, cancel a booking, or decline a request. Confirmation pages and invoices offer HTML downloads and Print / Save PDF.
- Every existing room has a Remove Room section on its edit screen. Delete Room permanently removes unused rooms. Archive Room removes previously booked rooms from new bookings and active inventory while retaining reservation and payment history. Active reservations must be completed, cancelled or reassigned first. Use Show Archived Rooms to find an archived room, then set its inventory state to Available and save to restore it.
- Delete an unused category from Room Management or its edit screen. Confirm Delete Category to remove it and its photo and amenity associations. First remove or reassign any rooms without booking history. Categories linked to rooms or guest reviews remain protected, including archived rooms. Deletion is logged, and shared image files are retained.
- Edit photos, prices, capacity, bed type, description and amenities at the category level. Room size is no longer collected or displayed. Existing installations can apply database/migrations/002_optional_legacy_room_size.sql to allow categories without a size. Older values are retained internally for compatibility. Each physical room has a number, category and inventory state. Reserved and occupied are derived from bookings. A previously booked room can be archived when all active stays are cleared. The number and category of a previously booked room are protected. Room photos accept JPEG, PNG and WebP up to 14 megapixels (14,000,000 pixels) and 5 MB. Photo uploads are checked for format, bytes and dimensions and re-encoded as JPEG. The newest upload becomes the cover.
- Reports count reservations by creation date and cash by payment-event date. Net revenue is verified receipts less recorded refunds. Occupancy uses actual checked-in nights against the current sellable inventory over the inclusive date window. Inventory changes can affect historical percentages. Room base value excludes discounts, taxes and fees. Payment event totals include status changes, so use net revenue for cash reporting.

## Password recovery

Email sending is disabled locally. On a trusted machine, after verifying account ownership, generate a private, one-use reset link for an existing account.

```powershell
& C:\xampp\php\php.exe bin/account.php reset "manager@example.org"
```

Use the link within 30 minutes. Do not share it publicly. A new link supersedes the previous one. For email, configure the PHP mail transport, set APP_URL to the canonical HTTPS root with a trailing slash and MAIL_ENABLED to the string 1. Test delivery in your environment. Reset URLs contain secrets, so restrict logs and redact query strings. Customer notifications are in-app and configurable from Settings.

## Tests

Run from the project root with the XAMPP database running and port 8771 free. Python 3.10+ is used only as a standard-library test driver. The driver expects the XAMPP command paths and a local database test user that can create and drop its own randomly named test database. Defaults match local XAMPP. Override PHP_BIN, MYSQL_BIN, TEST_DB_USER and the MySQL client password environment setting for other test setups. The test imports a separate schema, starts a loopback server, uses disposable accounts, then closes the server and drops only its generated test schema.

```powershell
python tests/check.py
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { & C:\xampp\php\php.exe -l $_.FullName }
```

Coverage includes registration, authentication, reset reuse, session permissions, CSRF, multi-room pricing, availability, booking ownership, adjacent stays, concurrent reservations from two PHP processes, guest requests, staff changes, payment verification, refunds, invoice rendering, inventory edits, uploads, calendar pages, settings and CSV export.

For a manual walkthrough, check 390, 768, 1024 and 1440 px widths. Open the mobile menu and room filters, select a stay, change dates and guests, inspect the price, then complete checkout. Verify the reference appears in My Reservations. Use the administrator account to review the same record, verify an offline test payment, view the invoice, and compare the calendar and report. Use a disposable installation for any simulated payments.

## Project map and deployment limits

The main document is [index.html](index.html). Open [the homepage through XAMPP](http://localhost/SLD%20-%20PROJECT/index.html) with Apache and MySQL running. Opening the file directly from disk only previews static content.

Edit the homepage sections, amenities, and asset links in index.html. Keep the two page markers around the homepage. The [layout](views/layout.php) uses those markers to insert other pages and [home.php](views/home.php) supplies the live search form, room cards, offers, and reviews. The project root and public entry point use the same document.

Shared page sections live in [views/partials](views/partials). The main [layout](views/layout.php) loads the header, footer and confirmation dialog. Checkout uses [stay-summary.php](views/stay-summary.php) for live estimates and [reservation-summary.php](views/partials/reservation-summary.php) for saved stays. The project uses four spaces for PHP, HTML, SQL and Python, and two for CSS and JavaScript.

- `public/index.php` handles sessions, request checks, the route allowlist and role enforcement. Routes use `?p=rooms`, `?p=customer/dashboard` and `?p=admin/dashboard` without rewrite rules.
- `app/` contains validation, authentication, availability, checkout, room management, payment transitions and reporting. `views/` contains PHP templates for public, authentication, customer and management pages.
- `public/assets/` bundles Inter, Playfair Display, Lucide and their licenses, the custom 75 emblem, styles, scripts and generated photos. Hearts save room preferences in this browser.
- `config/`, `bin/`, `database/`, `storage/` and `tests/` are private.

The PHP development server is for local use. Before a public launch, configure HTTPS and production hosting, verify email delivery, replace sample records and policies, schedule backups, limit access to logs and local configuration, and review security, privacy, taxes and invoicing with the hotel. Live payment settlement and production mail delivery have not been tested.

The Seventy Five Inn wordmark uses the locally bundled Lobster font under its included Open Font License. The circular 75 emblem and gold script are a clean recreation inspired by the supplied photographed sign.
