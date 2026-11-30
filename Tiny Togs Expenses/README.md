# Tiny Togs Shop Expense Management System

A production-grade, secure, and responsive Expense Management System engineered specifically for Tiny Togs to manage day-to-day expenditures across **Shop**, **Town**, and **Café** operational divisions with a unified **Shared Petty Cash fund**.

Built with PHP (PDO), MySQL / MariaDB, HTML5, CSS3, JavaScript, Bootstrap 5, FPDF, and OpenXML XLSX generation.

---

## 1. System Requirements

- **Web Server:** Apache 2.4+ (XAMPP for Windows supported out-of-the-box) or Nginx
- **PHP Version:** PHP 8.0 or higher
- **Required PHP Extensions:**
  - `pdo` & `pdo_mysql` (Database interaction)
  - `zip` (`ZipArchive` for OpenXML XLSX exports)
  - `xml` & `xmlwriter` (Streaming Spreadsheet XML)
  - `mbstring` (Multi-byte UTF-8 string handling)
  - `iconv` (Character set transliteration for PDF)
- **Database Server:** MySQL 5.7+ / MariaDB 10.4+ with InnoDB engine
- **Client Browsers:** Modern Desktop & Mobile browsers (Chrome, Edge, Firefox, Safari)

---

## 2. Directory Structure

```text
Tiny Togs Expenses/
├── assets/
│   ├── css/
│   │   └── style.css            # Custom responsive UI styling & floating bubbles
│   └── js/
│       └── app.js               # Password visibility, modals, forms & double-submit defense
├── audit/
│   └── index.php                # Immutable audit trail & diff inspection module
├── auth/
│   ├── login.php                # Administrator sign-in with brute-force rate limiter
│   └── logout.php               # Secure session termination & cookie destruction
├── categories/
│   └── index.php                # Category & subcategory manager (division-scoped)
├── config/
│   ├── config.php               # Environment constants, paths, security parameters
│   └── database.php             # PDO singleton connection with prepared statements
├── dashboard/
│   └── index.php                # Executive metrics, monthly KPIs, Chart.js breakdown
├── database/
│   ├── schema.sql               # Base schema, foreign keys, and division seeding
│   ├── add_reports_indexes.sql  # Composite indexes for high-speed reporting
│   ├── add_audit_history_enhancements.sql # Stage 10 audit enhancements
│   ├── add_app_settings.sql     # Stage 11 application settings table
│   ├── seed_town_categories.sql # Initial Town division category seed
│   ├── seed_cafe_categories.sql # Initial Café division category seed
│   └── setup_admin.php          # CLI & Web administrator credential setup utility
├── expenses/
│   ├── shop.php                 # Shop division expense management (ID: 1)
│   ├── town.php                 # Town division expense management (ID: 2)
│   ├── cafe.php                 # Café division expense management (ID: 3)
│   └── index.php                # Division router
├── includes/
│   ├── audit_service.php        # Audit logging, diff generator, timeline fetcher
│   ├── auth.php                 # Authentication & brute-force protection logic
│   ├── bottom_nav.php           # Floating navigation bar (Dashboard + Shop/Town/Café)
│   ├── category_service.php     # Category & subcategory CRUD engine
│   ├── dashboard_data.php       # Dashboard analytics & KPI aggregations
│   ├── expense_service.php      # Expense CRUD, validation & petty cash bridge
│   ├── export_service.php       # OpenXML Excel (.xlsx) and printable PDF generator
│   ├── footer.php               # Shared layout footer & Bootstrap scripts
│   ├── functions.php            # Security sanitizers, formatters & flash alerts
│   ├── header.php               # Shared navigation header, branding & user dropdown
│   ├── petty_cash_service.php   # Petty cash ledger & balance calculations
│   ├── reports_service.php      # High-performance reporting queries
│   ├── session.php              # Session hardening & CSRF token manager
│   └── settings_service.php     # Dynamic application configuration provider
├── lib/
│   └── fpdf/                    # Bundled FPDF 1.86 library for PDF generation
├── petty_cash/
│   └── index.php                # Shared petty cash ledger, additions, adjustments
├── reports/
│   ├── export.php               # Centralized Excel/PDF download streaming controller
│   └── index.php                # Comprehensive reporting module with date presets
├── settings/
│   └── index.php                # Application settings (Name, Currency, Date, Timezone)
├── index.php                    # Front router
└── README.md                    # System documentation
```

---

## 3. XAMPP Setup & Local Installation

### Step 1: Place Files in XAMPP
Ensure the project folder is placed in:
```text
C:\xampp\htdocs\Tiny Togs\Tiny Togs Expenses
```

### Step 2: Start Services
Open the **XAMPP Control Panel** and start:
1. **Apache**
2. **MySQL**

### Step 3: Database Installation
Create and migrate the database using either phpMyAdmin or MySQL CLI:

#### Via Command Line (Recommended):
```bash
c:\xampp\mysql\bin\mysql.exe -u root < "c:\xampp\htdocs\Tiny Togs\Tiny Togs Expenses\database\schema.sql"
c:\xampp\mysql\bin\mysql.exe -u root < "c:\xampp\htdocs\Tiny Togs\Tiny Togs Expenses\database\add_reports_indexes.sql"
c:\xampp\mysql\bin\mysql.exe -u root < "c:\xampp\htdocs\Tiny Togs\Tiny Togs Expenses\database\add_audit_history_enhancements.sql"
c:\xampp\mysql\bin\mysql.exe -u root < "c:\xampp\htdocs\Tiny Togs\Tiny Togs Expenses\database\add_app_settings.sql"
```

#### Via phpMyAdmin:
1. Open `http://localhost/phpmyadmin` in your browser.
2. Click **Import**, choose `database/schema.sql`, and execute.
3. Import the incremental migrations (`add_reports_indexes.sql`, `add_audit_history_enhancements.sql`, `add_app_settings.sql`).

---

## 4. Administrator Setup

Initialize or reset administrator credentials via CLI or Web:

### Via Command Line:
```bash
c:\xampp\php\php.exe "c:\xampp\htdocs\Tiny Togs\Tiny Togs Expenses\database\setup_admin.php" admin Admin@TinyTogs2026 "Tiny Togs Administrator"
```

### Via Browser:
Navigate to:
```text
http://localhost/Tiny%20Togs/Tiny%20Togs%20Expenses/database/setup_admin.php
```
Enter your desired Administrator username, full name, and strong password (minimum 8 characters), then click **Create Administrator**.

---

## 5. Configuration

Global configuration is defined in `config/config.php` and can be overridden via system environment variables:

| Constant | Default | Purpose |
| :--- | :--- | :--- |
| `DB_HOST` | `localhost` | MySQL host |
| `DB_PORT` | `3306` | MySQL port |
| `DB_NAME` | `tiny_togs_expenses` | Application database |
| `DB_USER` | `root` | Database username |
| `DB_PASS` | `""` | Database password |
| `SESSION_LIFETIME` | `7200` (2 hrs) | Session expiration |
| `LOGIN_MAX_ATTEMPTS` | `5` | Brute force lockout threshold |
| `LOGIN_LOCKOUT_TIME` | `600` (10 min) | Lockout duration window |

Runtime settings (Application Name, Currency Display, Date Format, Timezone) are managed dynamically via the web interface at **Settings** (`/settings/index.php`).

---

## 6. How to Use the Application

### 1. Dashboard (`/dashboard/index.php`)
- Overview of today's total expenses and this month's combined business expenditure.
- Division breakdown cards for **Shop**, **Town**, and **Café**.
- Real-time **Shared Petty Cash fund balance** with health badges.
- Chart.js category expense distribution and recent 10 transactions.

### 2. Division Expenses (`/expenses/shop.php`, `town.php`, `cafe.php`)
- Separate dedicated workspaces for each business unit.
- Record expenses with payment methods: **Cash**, **Bank Transfer**, **Cheque**, or **Petty Cash**.
- Dynamic cheque details (Cheque Number, Bank Name, Cheque Date) when payment method is Cheque.
- Full server-side pagination, search by payee/description, category filtering, and date range filters.
- **Inspect Expense:** View complete audit history timeline of prior revisions directly inside the modal.

### 3. Shared Petty Cash (`/petty_cash/index.php`)
- **Single Shared Fund:** Covers Shop, Town, and Café simultaneously.
- **Opening Balance:** Set or adjust opening balance with administrative audit trail.
- **Replenishments:** Record cash top-ups from main bank withdrawals.
- **Automated Ledger:** Automatically deducts when any division records an expense as *Petty Cash*.
- **Overdraft Protection:** Prevents negative balances and rejects transactions exceeding available funds.

### 4. Category Management (`/categories/index.php`)
- Manage parent categories and subcategories separately per division.
- Prevent duplicate active category names within the same division.
- Enable or disable categories with active state toggles.

### 5. Reports & Analytics (`/reports/index.php`)
- Report types: Combined Business Summary, Division Reports (Shop, Town, Café), Category Breakdown, Payment Method Analysis, Payee Analysis, and Petty Cash Ledger.
- Quick period presets: *Today, Yesterday, This Week, This Month, Previous Month, Custom Range*.
- Chart.js visual trendlines and percentage shares.

### 6. Excel & PDF Exports (`/reports/export.php`)
- One-click downloads for **Excel (.xlsx)** and **Printable PDF**.
- Exports strictly respect active search, division, category, and date filters without pagination truncation.
- Pure PHP implementations with zero external npm or Node.js dependencies.

### 7. Audit Trail (`/audit/index.php`)
- Complete immutable log of all creates, updates, soft deletes, settings modifications, and petty cash transactions.
- Interactive **Inspect Diff** modal rendering field-by-field before/after comparisons with highlighted alterations.

### 8. Application Settings (`/settings/index.php`)
- Change Application Title, Currency Symbol (`Rs.`), Currency Code (`LKR`), Date Format, and Timezone (`Asia/Colombo`).
- All adjustments are logged to the audit trail.

---

## 7. Security Architecture

1. **Authentication & Session Security:**
   - Password hashing with Bcrypt (`PASSWORD_DEFAULT`).
   - Session fixation defense via `session_regenerate_id(true)`.
   - Cookie flags: `HttpOnly`, `SameSite=Lax`, and conditional `Secure`.
2. **Brute Force Protection:**
   - IP-based rate limiting via `login_attempts` table.
   - Locks out user for 10 minutes upon 5 consecutive failed attempts.
3. **CSRF Protection:**
   - Synchronizer token pattern with `hash_equals()` on all state-altering POST requests.
4. **SQL Injection Prevention:**
   - Strict PDO prepared statements with native driver binding (`PDO::ATTR_EMULATE_PREPARES => false`).
   - Whitelisted table names, column projections, and direction parameters.
5. **XSS Protection:**
   - Contextual UTF-8 HTML escaping helper `e()` applied across all rendered outputs.
6. **Authorization & Route Guards:**
   - Universal `require_login()` enforcement on all application endpoints.
   - Unauthenticated visitors are cleanly redirected to the login interface.
7. **Database Transaction Safety:**
   - Financial operations and linked petty cash ledger adjustments execute within atomic database transactions (`beginTransaction`, `commit`, `rollBack`).

---

## 8. Backup and Restore Instructions

### Database Backup (mysqldump)
Run from PowerShell / CMD:
```bash
c:\xampp\mysql\bin\mysqldump.exe -u root --single-transaction --quick tiny_togs_expenses > "C:\xampp\htdocs\Tiny Togs\backup_tiny_togs_expenses_%date:~10,4%%date:~4,2%%date:~7,2%.sql"
```

### Database Restore
```bash
c:\xampp\mysql\bin\mysql.exe -u root tiny_togs_expenses < "C:\xampp\htdocs\Tiny Togs\backup_tiny_togs_expenses_YYYYMMDD.sql"
```

---

## 9. Troubleshooting

| Issue | Cause | Solution |
| :--- | :--- | :--- |
| **"Database Connection Error"** | MySQL service not running in XAMPP | Open XAMPP Control Panel and start MySQL. Verify port 3306. |
| **"Too many failed login attempts"** | Brute force defense triggered (5 failed attempts) | Wait 10 minutes or clear IP records from `login_attempts` table in MySQL. |
| **"Class ZipArchive not found"** | PHP `zip` extension disabled | In `c:\xampp\php\php.ini`, uncomment `extension=zip` and restart Apache. |
| **"Shared petty cash is not configured"** | Opening balance not initialized | Go to **Shared Petty Cash** and submit the initial opening balance. |
| **"Insufficient petty cash balance"** | Expense amount exceeds fund balance | Replenish petty cash via **Add Petty Cash** or select Cash / Bank Transfer. |
| **Excel export shows corrupt file** | Whitespace before PHP opening tags | Handled by export buffer cleaner `ob_end_clean()`. Verify files contain no BOM. |

---

## 10. License & Intellectual Property
Proprietary software developed exclusively for **Tiny Togs**. All rights reserved.
