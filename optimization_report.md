# PRAC Project Optimization Roadmap 🚀

This document provides a comprehensive analysis of the **PRAC-Siteweb** project and outlines a strategic roadmap to transform it into a "perfect," production-ready fintech application.

---

## 🔍 Executive Summary: Current Project Health

| Area | Status | Notes |
| :--- | :--- | :--- |
| **Backend (PHP)** | 🟡 Neutral | Solid use of prepared statements; inconsistent balance handling. |
| **Frontend (HTML/JS/CSS)** | 🟢 Good | Clean landing page; manual CSS could be modernized. |
| **Security** | 🟡 Neutral | CSRF and Rate Limiting implemented, but missing MFA and secure logs. |
| **Database** | 🔴 Needs Attention | Major inconsistency between `users` table and `user_balances`. |
| **Architecture** | 🟡 Neutral | Multiple API entry points; needs centralization. |

---

## 🛠️ Phase 1: Critical Fixes (Core Stability)

These items address immediate bugs and architectural weaknesses that could cause data corruption or system failure.

### 1. Database & Balance Normalization
> [!CAUTION]
> **CRITICAL INCONSISTENCY:** The `users` table has hardcoded columns (`wallet_usd`, `wallet_eur`, `wallet_gbp`), but `transaction-api.php` uses a dynamic `user_balances` table. Admin stats still read from the `users` table, meaning the dashboard data is likely incorrect.

- **Action**: Migrate all balances from the `users` table to `user_balances`.
- **Action**: Remove `wallet_usd`, `wallet_eur`, `wallet_gbp` from the `users` table.
- **Action**: Update `api.php` and `admin-api.php` to calculate totals by joining `user_balances`.

### 2. Dependency Management Cleanup
- **Action**: Remove the manual `stripe-php-14.5.0` folder.
- **Action**: Add `stripe/stripe-php` to `composer.json` and run `composer update`. This ensures the project remains maintainable.

### 3. File System Sanitization
- **Action**: Delete development/test files: `signup_test.php`, `signup_test.html`, `test-signup.html`, `create_rate_limit_tables.php`. 
- **Action**: Ensure `logs/` directory exists and is writable by the web server but protected from public access via `.htaccess`.

---

## 🔒 Phase 2: Security Hardening

To be "perfect," a financial app must be impenetrable and fully auditable.

### 1. Multi-Factor Authentication (MFA)
- **Benefit**: Protects accounts even if passwords are leaked.
- **Task**: Implement TOTP (Time-based One-Time Password) using Google Authenticator or similar.

### 2. Centralized Structured Logging
- **Benefit**: Finding bugs in production becomes trivial.
- **Task**: Replace basic `error_log` with a library like **Monolog**. Log every transaction attempt, IP address, and system error in JSON format.

### 3. Secure File Uploads
- **Task**: If implementing profile pictures, ensure files are validated for MIME type, renamed to UUIDs, and served through a proxy or from a separate cloud bucket (S3) to prevent RCE (Remote Code Execution) vulnerabilities.

---

## ✨ Phase 3: Premium Aesthetics & UX

Move from "Good" to "Apple-level" premium design.

### 1. Global CSS Design System
- **Action**: Modernize `style.css` using a full set of CSS Variables for colors, spacing, and shadows.
- **Action**: Implement **Glassmorphism** depth: Use `backdrop-filter: blur(10px)` on cards and modals for a high-end feel.

### 2. Micro-Interactions & Transitions
- **Action**: Add "Progressive Loading" (Skeleton screens) for transaction history and dashboard stats.
- **Action**: Use a library like `Framer Motion` (if moving to React) or `GSAP` to make the UI feel "alive" with fluid motion.

### 3. Real-Time Feedback
- **Action**: Integrate **Pusher** or **WebSockets** so the dashboard updates instantly when a user receives money, without a page refresh.

---

## 🏗️ Phase 4: Engineering Excellence

### 1. Centralized API Router
- **Current State**: Multiple files (`api.php`, `admin-api.php`, etc.).
- **Target**: A single entry point (e.g., `api/v1/index.php`) that uses a router to dispatch requests. This centralizes middleware like authentication and logging.

### 2. Automated Testing
- **Action**: Implement **PHPUnit** for backend logic (especially the 1% fee and auto-conversion logic).
- **Action**: Use **Cypress** or **Playwright** for end-to-end testing of the signup and transfer flows.

---

## 🚀 Phase 5: Missing Feature Roadmap

1. **Dispute Management System**: A portal where users can flag fraudulent transfers.
2. **Transaction Analytics**: Visual charts (Chart.js) showing spending/receiving trends.
3. **Internal Messaging/Notifications**: A dedicated notification center Bell icon that persists across sessions.
4. **Mobile App Wrapper**: Convert the project into a PWA (Progressive Web App) so it can be "installed" on mobile devices.

---

## 📝 Next Steps

1. **Approve this Roadmap**: Review the recommended changes.
2. **Execute Phase 1**: Start with the balance normalization to ensure data integrity.
3. **Implement 18n**: Finish the translations in `main.js` and move them to separate `.json` files.

---
*Generated by Antigravity AI*
