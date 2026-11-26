# Project File Structure & Roles

This document provides a comprehensive overview of the files and directories in the **PRAC-Siteweb** project, explaining the specific role and purpose of each component.

## 📂 Core Directories

| Directory | Role | Description |
| :--- | :--- | :--- |
| `assets/` | Frontend Assets | Contains global CSS (`style.css`), client-side JavaScript (`main.js`), and any images or fonts used by the UI. |
| `includes/` | Layout Templates | Reusable HTML/PHP fragments such as `header.php` and `footer.php` to maintain a consistent look across pages. |
| `vendor/` | Third-Party Libraries | External PHP dependencies managed by Composer, including the **Stripe SDK** and **PHPMailer**. |
| `stripe-php-14.5.0/` | Stripe SDK | Local copy of the Stripe PHP library, used for processing payments and fund requests. |

---

## 📄 Root Files

### ⚙️ Configuration & Infrastructure

| File | Role | Description |
| :--- | :--- | :--- |
| `config.php` | **Core Configuration** | The central configuration file. It handles database connections, security headers, CSRF protection logic, and input sanitization helpers. |
| `.env` | Environment | Stores sensitive credentials (DB, SMTP) and environment-specific settings. |
| `.env.StripeCle` | Stripe Keys | Separate environment file specifically for Stripe API keys. |
| `.env.example` | Template | A template for developers to create their own `.env` file. |
| `full_schema.sql` | Database Schema | The SQL script required to build the database structure (tables, relations). |
| `rate_limiter.php` | Security | Implements IP-based rate limiting to prevent brute-force attacks and API abuse. |
| `create_rate_limit_tables.php` | Setup | A one-time script to initialize the database tables required for rate limiting. |
| `diag.php` | Diagnostics | A utility script to check system health, database connectivity, and PHP version. |

### 🔐 Authentication & User Management

| File | Role | Description |
| :--- | :--- | :--- |
| `signup.html` / `.php` | Registration | Interface and logic for new user accounts, including RIB generation and welcome emails. |
| `login.html` / `.php` | Authentication | The gateway for existing users, handling credential verification and session management. |
| `forgot-password.html` / `.php` | Recovery | Allows users to request a 6-digit verification code via email to reset their password. |
| `reset-password.html` / `.php` | Reset | The final step of password recovery where the user sets a new password. |
| `verify-email.php` | Verification | Handles the logic for confirming a user's email address via a secure token. |
| `logout.php` | Session End | Destroys the user session and redirects to the landing page. |
| `profil.html` | Profile UI | The user-facing page for viewing and managing account details. |
| `profile-api.php` | Profile API | Backend endpoint for fetching and updating user profile information. |
| `check-session.php` | Session Check | A lightweight script used by AJAX to verify if a user is still logged in. |
| `session.php` | Session Helpers | Utility functions for managing secure PHP sessions. |

### 💸 Transactions & Payments

| File | Role | Description |
| :--- | :--- | :--- |
| `transaction-api.php` | **Finance Engine** | The core logic for sending money, receiving funds, and converting between USD, EUR, and GBP. |
| `dashboard.html` | User Dashboard | The main interface where users view their balances and recent transaction history. |
| `rates.html` | Exchange Rates | A dedicated UI component for viewing live (or simulated live) currency exchange rates. |
| `stripe-api.php` | Stripe Gateway | Creates checkout sessions for deposits and fund requests via Stripe. |
| `stripe-success.php` | Payment Return | The landing page users reach after a successful Stripe transaction. |
| `get-csrf-token.php` | Security Utility | Returns a fresh CSRF token for the frontend to include in secure API requests. |

### 🛠 Administration & Analytics

| File | Role | Description |
| :--- | :--- | :--- |
| `admin.html` | Admin UI | The management dashboard for authorized administrators. |
| `admin-api.php` | Admin Logic | Provides statistics, user lists, and global transaction data to the Admin UI. |
| `api.php` | Shared API | A general-purpose API endpoint used for various system-level queries. |
| `analytics.html` | Financial Insight | Visualizes income, expenses, and trends using Chart.js. |

### 🌍 Global / Entry Points

| File | Role | Description |
| :--- | :--- | :--- |
| `index.php` | Landing Page | The primary entry point for the website (home page). |
| `README.md` | Project Guide | Technical documentation for developers (features, installation, tech stack). |
| `404.php` | Error Handler | Displays a "Page Not Found" message for invalid URLs. |

---

## 🧪 Miscellaneous / Development

- `signup_test.php` & `test-signup.html`: Scripts used to validate registration logic during development.
- `update_db_rib.php` & `update_db_schema.php`: Migration scripts for updating existing database records or structure.
- `composer.phar`, `composer.json`, `composer.lock`: Files related to managing PHP library dependencies.
