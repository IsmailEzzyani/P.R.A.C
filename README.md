# PRAC — Spend Any Currency, Anywhere

PRAC is a state-of-the-art digital banking and wallet platform designed to eliminate the friction of currency conversion in global transactions. By providing a secure, multi-currency environment, PRAC allows users to hold multiple currencies and perform internal transfers or external payments seamlessly, with a core vision of "invisible conversion"—paying in local currency using balances held in other denominations.

---

## 🌟 Core Vision & Principles

The primary objective of **PRAC** is to facilitate a frictionless, borderless payment experience.

1.  **Multi-currency Wallet:** Users can maintain balances in USD, EUR, and GBP without the immediate need for pre-conversion.
2.  **Invisible & Real-time Conversion:** PRAC is designed to eventually automate deductions from a base currency to satisfy a payment in a different local currency, removing the manual "conversion" step for the user.
3.  **Merchant-First Integration:** While users manage their preferred holdings, the transaction engine ensures recipients receive funds in the expected local currency.
4.  **Traditional Banking Replacement:** PRAC eliminates the need for physical exchange kiosks or traditional bank-mediated international transfers, offering better rates and immediate execution.

---

## 🚀 Key Functional Features

### 🏦 Account & Identity Management
-   **RIB Generation:** Every PRAC account is automatically assigned a unique 24-digit **Relevé d'Identité Bancaire (RIB)** upon registration, facilitating precise and secure internal transfers.
-   **Verified Onboarding:** Robust registration flow requiring email verification via secure SMTP-based 6-digit codes to ensure account authenticity.
-   **Profile Control:** Dedicated management interface for tracking personal details, account status, and security settings.

### 💸 Transaction Engine
-   **Peer-to-Peer Transfers:** Instant fund transfers between PRAC users requiring both username and RIB verification to prevent erroneous payments.
-   **Multi-Currency Support:** Native wallet balances for **USD**, **EUR**, and **GBP**.
-   **Manual & Automatable Conversion:** Built-in logic for converting between supported currencies (including MAD exchange rate support) with atomic database transactions.
-   **Stripe Integration:** Dynamic deposit system and fund requests utilizing the Stripe Payment Gateway for secure external-to-internal capital movement.

### 📊 Administrative & Analytics Ecosystem
-   **Executive Dashboard:** A high-level overview for administrators to monitor total users, daily growth, transaction volume, and total platform capital.
-   **Financial Visualization:** Integrated **Chart.js** analytics for users and admins to track income vs. expenses and localized financial trends.

---

## 🔐 Security Framework & Reliability

PRAC is built with a "Security-First" architecture to protect user capital and data:

-   **Rate Limiting:** IP-based protection against brute-force attacks on authentication (exponential bans) and API abuse (120 requests/min cap).
-   **Data Integrity:** Centralized input sanitization (XSS protection), prepared MySQLi statements (SQLi prevention), and robust CSRF token validation for all POST operations.
-   **Session Security:** Secure session cookies, automatic rotation of session IDs every 30 minutes, and strict header enforcement (`X-Frame-Options`, `X-Content-Type-Options`).
-   **Encryption:** Industry-standard **bcrypt** hashing for sensitive user credentials.

---

## 🛠 Technical Architecture

-   **Backend Core:** PHP 7.4+ (Object-Oriented & Procedural Hybrid).
-   **Database Layer:** MySQL / MariaDB (InnoDB engine for ACID compliance).
-   **Frontend Interface:** Modern, responsive UI built with HTML5, CSS3, and Vanilla JavaScript (ES6+).
-   **Core APIs:**
    -   `transaction-api.php`: The central engine for financial logic.
    -   `stripe-api.php`: Gateway integration for external payments.
    -   `admin-api.php`: Systems monitoring and data aggregation.
-   **Dependencies:**
    -   [Stripe PHP SDK](https://github.com/stripe/stripe-php)
    -   [PHPMailer](https://github.com/PHPMailer/PHPMailer)
    -   [Chart.js](https://www.chartjs.org/)

---

## 📁 System Architecture (File Roles)

| Component | Responsibility |
| :--- | :--- |
| `config.php` | Global configuration, security headers, and DB initialization. |
| `transaction-api.php` | Handles core financial logic (send, receive, convert). |
| `rate_limiter.php` | Implements IP-based security and API throttling. |
| `stripe-api.php` | Manages external deposits and payment gateway sessions. |
| `admin-api.php` | Provides system-wide statistics and oversight. |
| `full_schema.sql` | The blueprint for the PRAC relational database. |

---

## ⚙️ Installation & Deployment

### 1. Environment Requirements
-   Web Server (Apache/Nginx with PHP 7.4+).
-   PHP Extensions: `mysqli`, `mbstring`, `curl`, `openssl`.
-   MySQL 5.7+ or MariaDB.

### 2. Setup Procedure
1.  **Database:** Create a database named `prac` and import `full_schema.sql`.
2.  **Environment:** Create a `.env` file referencing `.env.example`.
3.  **Dependencies:** Run `composer install` to fetch SDKs and mailers.
4.  **Tables:** Execute `create_rate_limit_tables.php` to initialize security schemas.

---

## 🛡️ Production Launch Checklist (Real Money)

Before accepting real money, all of the following must be in place.

### 1. SSL Certificate (Let's Encrypt)
-   Obtain a free certificate with Certbot and force HTTPS.
-   Full step-by-step guide: **[`DEPLOY_SSL.md`](DEPLOY_SSL.md)**.
-   Set `APP_ENV=production` in `.env` → `config.php` then forces HTTPS + HSTS.
-   `.htaccess` provides a hardened Apache config (HTTPS redirect block, security
    headers, blocks access to `.env`, `backups/`, `logs/` and internal scripts).

### 2. Stripe Connect (Deposits & Payouts)
-   Configure `STRIPE_SECRET_KEY`, `STRIPE_WEBHOOK_SECRET` and
    `STRIPE_CONNECT_CLIENT_ID` in `.env`.
-   Each user gets an **Express connected account** (`stripe_account_id` on the
    `users` table) through `stripe-api.php`:
    -   `?action=connect_account` — creates the connected account.
    -   `?action=connect_onboarding` — returns the Stripe onboarding URL.
    -   `?action=connect_account_status` — reports verification status.

### 3. Automated Backups & Two-Factor Authentication (2FA)
-   **Backups:** `backup_db.php` creates timestamped, rotated database dumps.
    `backup_scheduler.php` prints/installs the daily cron / Task Scheduler entry,
    and `restore_db.php` restores a backup. Backups live in `backups/` (web-blocked).
-   **2FA:** TOTP-based 2FA (RFC 6238), compatible with Google Authenticator,
    Authy and 1Password. Implemented dependency-free in `totp.php` and exposed
    through `two-factor-api.php`. Users enable/disable it from the Profile →
    Security tab; login is paused for a 6-digit code (`login.php?step=verify_2fa`).

### 4. Error Monitoring (Sentry) & CI/CD Pipeline
-   **Sentry:** set `SENTRY_DSN` in `.env`. `initErrorTracking()` in `config.php`
    reports uncaught exceptions and fatal errors via the Sentry Store API
    (no composer package required).
-   **CI/CD:** GitHub Actions workflow at `.github/workflows/ci.yml` lints every
    PHP file, runs security sanity checks, and auto-deploys `main` over SSH.
    Configure the `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_KEY`, `DEPLOY_PATH`
    repository secrets.

---

## 📈 Roadmap

- [ ] Transition from MySQLi to PDO for enhanced abstraction.
- [x] Implementation of Two-Factor Authentication (2FA) via TOTP.
- [ ] Real-time exchange rate synchronization via external API.
- [ ] Advanced CSV/PDF export for financial reporting.

---
© 2026 PRAC. Developed by Ismail Ezzyani.
