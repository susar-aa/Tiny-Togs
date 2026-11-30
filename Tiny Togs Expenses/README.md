# Tiny Togs Shop Expense Management System

A dedicated Expense Management System for Tiny Togs, covering **Shop**, **Town**, and **Café** divisions with a shared Petty Cash fund.

Developed with PHP (PDO), MySQL, Bootstrap 5, and JavaScript for deployment on local XAMPP and live production servers.

---

## 1. System Requirements

- **Server:** Apache / Nginx (XAMPP on Windows supported)
- **PHP Version:** PHP 8.0 or higher with PDO and `pdo_mysql` extension
- **Database:** MySQL 5.7+ / MariaDB 10.4+
- **Frontend:** Modern Browser (HTML5, CSS3, ES6) with Bootstrap 5 CDN

---

## 2. Directory Structure

```text
Tiny Togs Expenses/
├── assets/
│   ├── css/
│   │   └── style.css            # Custom responsive UI styling
│   └── js/
│       └── app.js               # Password visibility, double-submit protection
├── auth/
│   ├── login.php                # Secure admin login interface
│   └── logout.php               # Session termination handler
├── config/
│   ├── config.php               # Central configuration, base paths, security constants
│   └── database.php             # PDO singleton connection handler
├── dashboard/
│   └── index.php                # Stage 1 foundation dashboard
├── database/
│   ├── schema.sql               # Full database schema and initial divisions
│   └── setup_admin.php          # Admin initialization/reset CLI & Web utility
├── expenses/                    # Module scheduled for Stage 2
├── petty_cash/                  # Module scheduled for Stage 3
├── categories/                  # Module scheduled for Stage 4
├── reports/                     # Module scheduled for Stage 5
├── audit/                       # Module scheduled for Stage 6
├── settings/                    # Module scheduled for Stage 7
├── includes/
│   ├── auth.php                 # Authentication & brute-force protection logic
│   ├── functions.php            # XSS sanitizer, flash alerts, formatters
│   ├── session.php              # Session configuration & CSRF tokens
│   ├── header.php               # Bootstrap 5 layout header & navigation
│   └── footer.php               # Layout footer & script inclusions
├── index.php                    # Application entry point router
└── README.md                    # Documentation & setup guide
```

---

## 3. Database Installation

### Option A: Via phpMyAdmin (Local XAMPP or Production)
1. Open phpMyAdmin (`http://localhost/phpmyadmin`).
2. Click on the **Import** tab.
3. Select `database/schema.sql` from this directory.
4. Click **Go** to create database `tiny_togs_expenses` and all required tables with indexes and initial divisions.

### Option B: Via Command Line (XAMPP Windows)
Run in PowerShell / CMD:
```bash
c:\xampp\mysql\bin\mysql.exe -u root < "c:\xampp\htdocs\Tiny Togs\Tiny Togs Expenses\database\schema.sql"
```

---

## 4. Administrator Setup

No default insecure passwords (such as `admin123`) are hardcoded.

### Via Command Line:
Run the setup utility specifying your desired credentials:
```bash
c:\xampp\php\php.exe "c:\xampp\htdocs\Tiny Togs\Tiny Togs Expenses\database\setup_admin.php" admin MySecurePass!2026 "System Administrator"
```
*(If no password is passed, a secure random password will be automatically generated and displayed on the console).*

### Via Web Browser:
Navigate to:
```text
http://localhost/Tiny%20Togs/Tiny%20Togs%20Expenses/database/setup_admin.php
```
Enter your desired Administrator username, full name, and strong password (minimum 8 characters), then click **Create Administrator**.

---

## 5. Security Features Implemented in Stage 1

1. **Password Hashing:** Passwords hashed with `PASSWORD_DEFAULT` (Bcrypt) and verified using `password_verify()`.
2. **SQL Injection Defense:** Strict PDO prepared statements with `PDO::ATTR_EMULATE_PREPARES => false`.
3. **CSRF Protection:** Synchronizer token pattern with `hash_equals()` on all POST requests.
4. **Brute Force Protection:** IP-based rate limiting via `login_attempts` table (locks out for 10 minutes after 5 failed attempts).
5. **Session Fixation Prevention:** Session IDs regenerated on login via `session_regenerate_id(true)`.
6. **XSS Protection:** Contextual HTML escaping helper `e()` applied to all outputs.
7. **Explicit Columns Selection:** Zero `SELECT *` in production queries to utilize covering indexes.
8. **Explicit Foreign Key Constraints:** Strict relational constraints between divisions, categories, subcategories, expenses, petty cash transactions, and audit logs.
