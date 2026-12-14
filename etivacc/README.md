# EtiVacc — Vaccine Inventory Module (Core PHP)

A framework-free PHP/MySQL starter application for the Barangay Health Center of Medicion I-B. The first implementation focuses on staff login and vaccine inventory operations: catalog, batch receiving, FEFO stock issuance, wastage/adjustments, alerts, transaction ledger, CSV reports, user accounts, and audit history.

## Technology

- PHP 8.1 or newer (Core PHP; no PHP framework)
- MySQL 8.0+ or compatible MariaDB
- PDO MySQL extension
- Apache (XAMPP is the simplest local setup)
- HTML, CSS and vanilla JavaScript

## 1. Programs to install

1. Install **XAMPP**: https://www.apachefriends.org/
2. Install **Visual Studio Code**: https://code.visualstudio.com/
3. Optional: install **Git**: https://git-scm.com/downloads

XAMPP includes Apache, PHP, and MariaDB/MySQL-compatible database tools. You do not need to install a PHP framework.

## 2. Put the project in the web directory

Extract the `etivacc` folder into:

- Windows XAMPP: `C:\xampp\htdocs\etivacc`
- macOS XAMPP: `/Applications/XAMPP/htdocs/etivacc`

Open that folder in VS Code (`File > Open Folder`).

## 3. Start local services

Open XAMPP Control Panel and start **Apache** and **MySQL**. Open phpMyAdmin at http://localhost/phpmyadmin.

## 4. Create the database

In phpMyAdmin, use the Import tab and import `database/schema.sql` first, then `database/seed_vaccines.sql`.

Alternatively, open a terminal in the project folder and use the MySQL client to import those SQL files.

## 5. Configure database access

Open `config/config.php`. The default XAMPP settings are usually:

- host: `127.0.0.1`
- database: `etivacc`
- user: `root`
- password: blank (common local XAMPP default; change if yours differs)
- base_url: `/etivacc/public`

Do not use a blank database password on a public or production server.

## 6. Create the first administrator

From a terminal in the project folder run:

```bash
php database/create_admin.php
```

Initial local credentials:

- Username: `admin`
- Password: `ChangeMe@12345`

Change this password immediately after first login. The installer will not overwrite an existing `admin` account.

## 7. Open EtiVacc

Visit http://localhost/etivacc/public/login.php.

Create BHW accounts under **User accounts**. The administrator can manage the vaccine catalog. BHW accounts can receive stock, issue stock, record wastage and adjustments, view alerts, and generate reports.

## Vaccine catalog starter data

The nine antigen codes are taken from the thesis forecasting benchmark: PENTA, PCV, OPV, IPV, MMR, MR, BCG, TD, and RV. The descriptions are general vaccine identifiers. Product presentation, doses per vial, minimum stock threshold, and near-expiry warning period must be checked and configured against the health center's actual products and authorized inventory records. The seed uses 50 doses and 30 alert days as editable prototype defaults, not verified facility policy.

## Implemented safeguards

- Passwords stored using `password_hash()` and checked with `password_verify()`.
- PDO prepared statements for database operations.
- Role checks for administrator-only catalog and user administration.
- CSRF token validation on state-changing forms.
- Session inactivity timeout after 15 minutes.
- Account lockout after five consecutive failed login attempts (15 minutes).
- FEFO batch suggestion and reason capture when staff select a later-expiring eligible batch.
- Expired batches and batches with insufficient stock cannot be issued.
- Stock receipt, issuance, wastage and adjustment use database transactions.
- Transaction and audit history are designed as append-only records (database triggers).
- All displayed user data is HTML-escaped.

## Functional boundaries / next development phase

This is the first inventory-focused application. It does not yet implement patient registry, resident portal, QR vaccination card, appointments, email reminders, historical consumption CSV import, Random Forest model training, forecast evaluation, or ISO/IEC 25010 evaluation workflows. Those are separate thesis modules and should be added after the inventory workflows are validated.

This local prototype is not ready for deployment with real patient data or public internet exposure. Before production, configure HTTPS, database backups, secure secrets, least-privilege database accounts, server hardening, and a health-center-approved privacy and access policy. Do not enter identifiable patient data into this inventory-only phase.

## Quick acceptance test

1. Sign in as admin; verify the dashboard loads.
2. Add or edit a vaccine and set its minimum stock and alert days.
3. Receive two batches for one antigen with different expiration dates.
4. Issue stock and verify the earliest-expiring eligible batch is selected first.
5. Attempt to issue from an expired batch; the system must reject it.
6. Record wastage; confirm the remaining balance decreases.
7. Record a stock adjustment; confirm the ledger records the reason.
8. Open Alerts and Reports; export each CSV.
9. Create a BHW account; sign in as BHW and verify User accounts and Audit trail are inaccessible.
10. Check that transaction and audit records cannot be edited or deleted.

## File map

```text
etivacc/
├── app/
│   ├── bootstrap.php       # Database, sessions, auth, CSRF, audit and helper functions
│   └── layout.php          # Shared header, sidebar, page layout and flash messages
├── config/
│   └── config.php          # Local database and application configuration
├── database/
│   ├── schema.sql          # Database tables, constraints and append-only triggers
│   ├── seed_vaccines.sql   # Nine thesis antigen starter catalog
│   └── create_admin.php    # One-time local administrator creator
├── public/
│   ├── assets/
│   │   ├── app.js          # Confirmation prompts
│   │   └── style.css       # Government-office visual theme
│   ├── .htaccess
│   ├── login.php
│   ├── logout.php
│   ├── index.php           # Dashboard
│   ├── vaccines.php        # Vaccine catalog
│   ├── receive.php         # Receive stock / create batch
│   ├── batches.php         # Batch balances and expiry
│   ├── issue.php           # FEFO stock issuance
│   ├── wastage.php         # Wastage and stock adjustments
│   ├── transactions.php    # Read-only ledger
│   ├── alerts.php          # Low stock and expiry alerts
│   ├── reports.php         # CSV reports
│   ├── users.php           # Administrator user management
│   └── audit.php           # Administrator audit trail
├── storage/logs/           # Reserved for application logs
├── .htaccess
└── README.md
```

### Database import note

The schema creates append-only triggers. Re-importing `schema.sql` replaces those triggers so they remain current. The `app`, `config`, `database`, and `storage` folders contain access-denial `.htaccess` files; keep them in place. For a hardened deployment, configure the Apache virtual host document root to point directly to `etivacc/public` so application internals are outside the web root.
