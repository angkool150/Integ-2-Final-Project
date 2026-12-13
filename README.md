# ABISO — Community Power Interruption Alert System

**"Stay Informed. Be Prepared."**

ABISO is a centralized **Power Interruption Alert System** built with **PHP (PDO)**, **MySQL**, **HTML5**, **CSS3**, and **Vanilla JavaScript** for XAMPP. It allows barangay administrators to publish scheduled and emergency electricity interruption advisories, automatically notifies residents subscribed to the affected barangay using the **Observer Pattern**, and gives residents a structured way to report unexpected power outages for administrator verification.

---

## Demo Credentials

Imported automatically via `database.sql` (all passwords stored with `password_hash()` bcrypt):

| Role | Email | Password | Seeded Barangay |
| :--- | :--- | :--- | :--- |
| **Administrator** | `admin@abiso.local` | `Admin123!` | All 26 Mati City Barangays |
| **Resident 1** | `juan@abiso.local` | `Resident123!` | Barangay Central |
| **Resident 2** | `maria@abiso.local` | `Resident123!` | Barangay Central |
| **Resident 3** | `carlo@abiso.local` | `Resident123!` | Barangay Dahican |

---

## XAMPP Setup & Installation

1. **Place the project inside `htdocs`**
   Keep this folder inside `C:\xampp\htdocs\Integ-2-Final-Project` (or rename it to `C:\xampp\htdocs\ABISO`—base URLs auto-detect automatically).
2. **Start Apache and MySQL**
   Open **XAMPP Control Panel** and start both **Apache** and **MySQL**.
3. **Import the database**
   - Via phpMyAdmin (`http://localhost/phpmyadmin`): click **Import**, choose `database.sql`, and click **Go**.
   - Or via PowerShell:
     ```powershell
     Get-Content -Raw .\database.sql | C:\xampp\mysql\bin\mysql.exe -u root
     ```
4. **Database configuration**
   Default XAMPP credentials (`127.0.0.1`, port `3306`, DB `abiso_db`, user `root`, empty password) work out of the box in `config/Database.php`. Override via `ABISO_DB_HOST`, `ABISO_DB_PORT`, `ABISO_DB_NAME`, `ABISO_DB_USER`, `ABISO_DB_PASS` if needed.
5. **Open in browser**
   Visit: `http://localhost/Integ-2-Final-Project/`
6. **Optional: Run automated verification**
   ```powershell
   C:\xampp\php\php.exe tests\verify.php
   ```

---

## Implemented Design Patterns

### 1. Singleton Pattern — Database Connection
- **File:** `config/Database.php`
- **How it works:** Uses a `private static ?Database $instance = null`, `private __construct()`, `private __clone()`, and `public static function getInstance(): Database` returning one shared PDO instance (`PDO::ATTR_EMULATE_PREPARES => false`, `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`).
- **Usage everywhere:**
  ```php
  $db = Database::getInstance();
  $conn = $db->getConnection();
  ```

### 2. Observer Pattern — Power Alert Notification System
- **Files:**
  - `patterns/Observer.php` — `Observer` interface (`update(array $announcement): bool`, `getUserId(): int`)
  - `patterns/AnnouncementSubject.php` — Subject managing observers (`attach()`, `detach()`, `publish()`, `notify()`)
  - `patterns/ResidentObserver.php` — Concrete Observer inserting power interruption alert rows into MySQL `notifications`
  - `services/NotificationService.php` — Orchestrates lookup of subscribed residents for the affected `barangay_id`, attaches `ResidentObserver` instances to `AnnouncementSubject`, and triggers `publish()`
- **Real workflow integration:** Executed directly inside `POST api/announcements/index.php` inside a database transaction whenever an administrator publishes a scheduled or emergency power announcement. Only residents subscribed to the affected barangay receive the notification.

---

## REST API Documentation

All endpoints return JSON with proper HTTP status codes (`200`, `201`, `400`, `401`, `403`, `404`, `405`, `409`, `500`). Mutating requests (`POST`, `PUT`, `DELETE`) on authenticated routes require the `X-CSRF-Token` header returned by `/api/auth/login.php` or `<meta name="csrf-token">`.

| Endpoint | Methods | Access | Purpose |
| :--- | :--- | :--- | :--- |
| `api/auth/login.php` | `POST` | Public | Authenticate user, regenerate session ID, return CSRF token |
| `api/auth/register.php` | `POST` | Public | Register resident (always forces `role = 'resident'`) |
| `api/auth/logout.php` | `POST` | Auth + CSRF | End active session |
| `api/auth/profile.php` | `GET`, `PUT` | Auth | View/update profile or change password (blocks role changes) |
| `api/announcements/index.php` | `GET`, `POST`, `PUT`, `DELETE` | GET: Public · Write: Admin | List/filter power announcements, publish (+ Observer notifications), update status/details, delete |
| `api/barangays/index.php` | `GET`, `POST`, `PUT`, `DELETE` | GET: Public · Write: Admin | List barangays (+ resident counts), add, rename, delete when unreferenced (`409` if referenced) |
| `api/subscriptions/index.php` | `GET`, `POST`, `DELETE` | Auth · Write: Resident | View subscription, subscribe/switch (`409` on exact duplicate), remove own subscription |
| `api/notifications/index.php` | `GET`, `PUT` | Auth · PUT: Resident | Resident: fetch own power alerts & unread count, mark one/all read; Admin: delivery history per announcement |
| `api/reports/index.php` | `GET`, `POST`, `PUT` | Auth · POST: Resident · PUT: Admin | Submit power outage report (`Pending`, with date/time observed), view own/all reports + `report_status` audit log, verify/reject/resolve |
| `api/residents/index.php` | `GET`, `PUT`, `DELETE` | Admin | View registered residents and subscriptions, edit or remove resident accounts |

---

## Presentation Demo Guide

### Demo 1 — Scheduled Power Interruption & Observer Pattern
1. Sign in as Resident (`juan@abiso.local` / `Resident123!`) and visit **Barangay Subscription** (`resident/subscriptions.php`) to confirm subscription to **Barangay Central**.
2. In another browser/incognito window, sign in as Admin (`admin@abiso.local` / `Admin123!`), open **Power Announcements → Create Power Announcement**, choose **Barangay Central**, category **Scheduled**, and click **Publish & Notify Residents**.
3. Note the toast showing the exact number of subscribed residents notified via the Observer Pattern.
4. Return to the resident window—within 30 seconds (or on click of the bell icon / refresh), the `POWER INTERRUPTION ALERT:` notification appears with an updated unread badge and links straight to the announcement details.

### Demo 2 — Unexpected Power Outage Report & Verification Flow
1. Sign in as Resident, go to **Report a Power Outage**, fill in Affected Barangay, Location or Street, Date and Time Observed, and Description, then submit—confirm on **My Reports** that it starts in **Pending** status (not automatically published).
2. Switch to Admin → **Outage Reports**, click **Review**, change status to **Verified** with remarks, and click **Save Status** (recorded in `report_status`).
3. Click **Create Emergency Announcement** (pre-filled from the verified report) and publish—subscribed residents of that barangay receive the emergency power alert.

### Demo 3 — REST API, Patterns & Security
1. Open `config/Database.php` (Singleton) and `patterns/` + `services/NotificationService.php` (Observer).
2. Run `C:\xampp\php\php.exe tests\verify.php` in terminal to demonstrate live `GET`, `POST`, `PUT`, and `DELETE` API calls, RBAC enforcement (`403`), CSRF checks (`403`), ownership checks (`404`), and duplicate/FK guards (`409`).

---

## Project Structure

```text
├── admin/          # Admin console pages (dashboard, power announcements, outage reports, barangays, residents, notifications, profile)
├── resident/       # Resident portal pages (dashboard, power announcements, details, notifications, subscriptions, power outage reporting, my reports, profile)
├── api/            # JSON REST API endpoints (auth, announcements, barangays, subscriptions, notifications, reports, residents)
├── config/         # Database.php (Singleton PDO connection)
├── patterns/       # Observer.php, AnnouncementSubject.php, ResidentObserver.php
├── services/       # NotificationService.php
├── includes/       # security.php, auth.php, functions.php, api.php, header.php, footer.php
├── assets/         # css/style.css, js/app.js, images/logo.svg
├── tests/          # verify.php (automated 51-check end-to-end test suite)
├── index.php       # Public landing page with live power advisories
├── login.php       # Sign-in page
├── register.php    # Resident registration page
├── logout.php      # Session logout handler
└── database.sql    # Normalized abiso_db schema & power-only seed data
```


# ABISO — Final Project Presentation & Rubrics Guide

**Course:** ITPE 130 – Integrative Programming and Technologies 2  
**Project:** ABISO — Community Power Interruption Alert System (Mati City, Davao Oriental)  
**Tagline:** *"Stay Informed. Be Prepared."*  
**Stack:** PHP 8.2 (PDO), MySQL (`abiso_db`), HTML5, CSS3, Vanilla JavaScript (XAMPP)

This document maps every feature and code module in **ABISO** directly to the **ITPE 130 Final Project Presentation Rubrics** (150 Core Points + 10 Bonus Points) and the **6 Important Project Requirements** for face-to-face defense.

---

## Rubrics Coverage Matrix

| # | Rubric Criteria | Points | Primary Code Evidence |
| :-: | :--- | :-: | :--- |
| 1 | Project Relevance and Problem-Solving | 25 | `index.php`, `database.sql`, `admin/`, `resident/` |
| 2 | Design Patterns Implementation | 20 | `config/Database.php` (Singleton), `patterns/` + `services/NotificationService.php` (Observer) |
| 3 | API Development (`GET`, `POST`, `PUT`, `DELETE`) | 20 | `api/announcements/`, `api/barangays/`, `api/subscriptions/`, `api/notifications/`, `api/reports/`, `api/residents/`, `api/auth/` |
| 4 | API Security | 20 | `includes/api.php`, `includes/security.php`, `includes/auth.php`, `api/auth/login.php`, `api/auth/profile.php` |
| 5 | Authentication and Integration | 15 | `login.php`, `register.php`, `logout.php`, `api/auth/*`, `assets/js/app.js` |
| 6 | Server-Side and Client-Side Scripting | 15 | All PHP pages/APIs + `assets/js/app.js` & page-level Vanilla JS |
| 7 | PHP Control Structures and Functions | 15 | `includes/functions.php`, `includes/auth.php`, `includes/security.php`, `includes/api.php` |
| 8 | System Functionality, Usability, and Integration | 20 | Full Admin & Resident portals, `database.sql`, `tests/verify.php` (`61/61` checks) |
| **B1** | **Bonus: PHP Sessions** | **5** | `includes/security.php` (`ABISO_SESSION`), `includes/auth.php` |
| **B2** | **Bonus: PHP Cookies** | **5** | `includes/security.php` (`abiso_remember_email`), `api/auth/login.php`, `login.php` |
| | **TOTAL** | **150 + 10** | |

---

## Core Rubric Breakdown (150 Points)

### 1. Project Relevance and Problem-Solving (25 pts)
- **The Real-World Problem:** Residents of **Mati City, Davao Oriental** frequently miss scheduled maintenance notices or struggle to confirm unexpected blackouts because power advisories are scattered across social media feeds and group chats, where algorithms bury time-sensitive posts.
- **Who Experiences It:** Households, students, remote workers, and small businesses across all **26 official barangays of Mati City** (`Barangay Badas` through `Barangay Tamisan`), as well as local administrators handling unverified outage reports.
- **Practical Solution:**
  - Centralized power advisory bulletin showing **Scheduled** and **Emergency** power interruptions with start/end windows and live status (`Upcoming`, `Ongoing`, `Resolved`, `Cancelled`).
  - **Barangay-based subscriptions** so residents receive alerts only for their barangay.
  - **Admin-verified outage reporting** so residents can report unexpected blackouts with street location and time observed without causing false alarms (reports always start as `Pending` and require admin verification before an emergency announcement is published).
- **Where to show it:** Landing page Problem & Solution section and Live Public Bulletin (`index.php`).

---

### 2. Design Patterns Implementation (20 pts)

Both patterns are actively wired into production workflows (not isolated demos):

#### A. Singleton Pattern — Database Connection
- **File:** `config/Database.php`
- **Implementation:** `private static ?Database $instance = null`, `private function __construct()`, `private function __clone()`, `__wakeup()` guard, `public static function getInstance(): Database`, and `public function getConnection(): PDO`.
- **Why it improves structure & maintainability:** Prevents opening redundant PDO connections across 40+ PHP files, centralizes DB credentials and PDO options (`ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `EMULATE_PREPARES => false`), and ensures every page, service, and API endpoint shares one connection via `Database::getInstance()->getConnection()`.

#### B. Observer Pattern — Barangay Power Alert Notification System
- **Files:**
  - `patterns/Observer.php` — `Observer` interface (`update(array $announcement): bool`, `getUserId(): int`)
  - `patterns/AnnouncementSubject.php` — Subject managing observers (`attach()`, `detach()`, `publish()`, `notify()`)
  - `patterns/ResidentObserver.php` — Concrete Observer formatting the power alert message and inserting it into `notifications`
  - `services/NotificationService.php` — Queries residents subscribed to the affected `barangay_id`, attaches a `ResidentObserver` per resident to `AnnouncementSubject`, and triggers `$subject->publish($announcement)`
- **Live Integration:** Invoked inside a MySQL transaction in `POST api/announcements/index.php` whenever an administrator publishes a scheduled or emergency power announcement.
- **Why it improves structure & maintainability:** Decouples publishing an announcement from delivering notifications—new notification channels (e.g., email/SMS observers) can be added by implementing `Observer` without modifying the announcement publishing logic.

---

### 3. API Development (20 pts)

All endpoints live under `api/`, return JSON (`Content-Type: application/json`), and use standard HTTP status codes (`200`, `201`, `400`, `401`, `403`, `404`, `405`, `409`, `429`, `500`).

| Endpoint | `GET` | `POST` | `PUT` | `DELETE` |
| :--- | :--- | :--- | :--- | :--- |
| `api/announcements/index.php` | List/filter power advisories | Publish advisory + trigger Observer (`201`) | Update details or status | Delete advisory + linked notifications |
| `api/barangays/index.php` | List 26 Mati City barangays + subscriber counts | Add barangay (`201`) | Rename barangay | Delete unreferenced barangay (`409` if referenced) |
| `api/subscriptions/index.php` | Get active barangay subscription | Subscribe / switch barangay (`409` on exact duplicate) | — | Unsubscribe own barangay |
| `api/notifications/index.php` | Resident: own alerts & unread count · Admin: delivery history | — | Mark single or all notifications read | — |
| `api/reports/index.php` | Resident: own reports · Admin: all reports + audit history | Submit unexpected power outage (`Pending`, `201`) | Admin: verify/reject/resolve + log `report_status` | — |
| `api/residents/index.php` | Admin: list residents & subscriptions | — | Admin: edit resident / reset password | Admin: remove resident account |
| `api/auth/*` | `profile.php` (view profile) | `login.php`, `register.php`, `logout.php` | `profile.php` (update info / change password) | — |

---

### 4. API Security (20 pts)

| Security Control | Implementation |
| :--- | :--- |
| **SQL Injection Prevention** | 100% PDO prepared statements with `PDO::ATTR_EMULATE_PREPARES => false` (`config/Database.php`) |
| **Input Validation & Sanitization** | `clean_string()`, `filter_var(..., FILTER_VALIDATE_EMAIL)`, enum whitelists, `validate_datetime()` (`includes/security.php`, `includes/api.php`) |
| **XSS Prevention** | Output escaping helper `e()` (`htmlspecialchars(..., ENT_QUOTES \| ENT_SUBSTITUTE, 'UTF-8')`) in PHP and `Abiso.escapeHtml()` in JS |
| **CSRF Protection** | Random 32-byte `$_SESSION['csrf_token']`, verified via `hash_equals()` in `api_verify_csrf()` using `X-CSRF-Token` header |
| **Access Control (RBAC)** | `require_role('admin'\|'resident')` for pages and `api_require_role()` (`401`/`403`) for APIs |
| **Ownership & Role Hardening** | Residents can only query/mark their own notifications & reports (`WHERE user_id = :uid`); `register.php` forces `role = 'resident'`; `profile.php` blocks role changes (`403`) |
| **Brute-Force Protection (Rate Limiter)** | DB-backed IP rate limiter (`login_attempts` table in `includes/auth.php`, `api/auth/login.php`): 5 failed login attempts trigger a 60-second HTTP `429` lockout with `Retry-After` header |
| **Sensitive Data & Headers** | Passwords hashed with `password_hash(..., PASSWORD_BCRYPT)`; generic API error messages (`error_log()` server-side); `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy` (`includes/security.php`) |

---

### 5. Authentication and Integration (15 pts)
- **Full Auth Flow:** Resident registration (`register.php` → `POST api/auth/register.php`), login (`login.php` → `POST api/auth/login.php`), password verification via `password_verify()`, session ID regeneration via `session_regenerate_id(true)` (`includes/auth.php`), and logout (`logout.php` / `POST api/auth/logout.php`).
- **Frontend-to-API Integration:** Every Admin and Resident page uses the centralized `Abiso.api()` `fetch()` wrapper in `assets/js/app.js` (automatically sending `X-CSRF-Token`, handling JSON errors, updating CSRF tokens, and showing toast/modal feedback).

---

### 6. Server-Side and Client-Side Scripting (15 pts)
- **Server-Side (PHP):** Routing guards (`require_role`, `require_guest`), PDO transactions (announcement creation + Observer notification delivery; report status update + `report_status` audit log), dynamic server-rendered dashboards, and REST JSON APIs.
- **Client-Side (Vanilla JavaScript — zero frameworks):**
  - `assets/js/app.js`: `Abiso.api()` (`fetch()`), reusable modal & confirmation dialogs, toast notifications, loading spinners, mobile drawer navigation, notification dropdown, and **30-second automatic polling** for unread power alerts.
  - Page scripts: live search/filtering without full page reloads, client-side form validation, live subscriber count preview on `admin/create-announcement.php`, password visibility toggle, and live `MM:SS` lockout countdown that disables all login controls on `login.php`.

---

### 7. PHP Control Structures and Functions (15 pts)
- **Conditionals & `match`:** `badge_class()` (`match` expression in `includes/functions.php`), HTTP method routing (`if ($method === 'GET'|'POST'|'PUT'|'DELETE')` in `api/*/index.php`), role & ownership guards (`includes/auth.php`).
- **Loops:** `foreach` rendering tables, nav menus, barangay lists, and notifying every attached observer in `AnnouncementSubject::notify()`; `for` loop in `tests/verify.php`.
- **Exception & Transaction Handling:** `try / catch (Throwable)` with `$conn->beginTransaction()`, `$conn->commit()`, and `$conn->rollBack()` in `api/announcements/index.php`, `api/reports/index.php`, `api/subscriptions/index.php`, and `api/auth/register.php`.
- **Modular User-Defined Functions:** Organized into `includes/security.php`, `includes/auth.php`, `includes/functions.php`, and `includes/api.php` to avoid code duplication.

---

### 8. System Functionality, Usability, and Integration (20 pts)
- **Normalized MySQL Database (`abiso_db` — 8 tables in `database.sql`):** `users`, `barangays` (all 26 Mati City barangays), `subscriptions`, `announcements`, `notifications`, `outage_reports`, `report_status`, and `login_attempts`.
- **Complete Role Portals:**
  - **Public:** `index.php`, `login.php`, `register.php`, `logout.php`
  - **Admin (`admin/`):** `dashboard.php`, `announcements.php`, `create-announcement.php`, `edit-announcement.php`, `reports.php`, `barangays.php`, `residents.php`, `notifications.php`, `profile.php`
  - **Resident (`resident/`):** `dashboard.php`, `announcements.php`, `announcement-details.php`, `notifications.php`, `subscriptions.php`, `report-outage.php`, `my-reports.php`, `profile.php`
- **Automated End-to-End Verification:** `tests/verify.php` verifies **61/61 checks** across Singleton, Observer, REST CRUD, RBAC/CSRF/ownership security, rate limiting, preference cookies, and all 20 rendered pages.

---

## Bonus Points (10 Points)

### PHP Sessions (5 pts)
- **Files:** `includes/security.php` (`init_session()`), `includes/auth.php` (`login_user()`, `current_user()`, `logout_user()`)
- **What it does:** Configures strict session handling (`ABISO_SESSION`, `HttpOnly`, `SameSite=Lax`, `session.use_strict_mode = 1`, `session.use_only_cookies = 1`), stores authenticated user identity (`$_SESSION['user']`) and per-session CSRF token (`$_SESSION['csrf_token']`), regenerates the session ID on login to prevent session fixation, and destroys session data + expires the cookie on logout.

### PHP Cookies (5 pts)
- **Files:** `includes/security.php` (`set_remember_email_cookie()`, `get_remembered_email()`), `api/auth/login.php`, `login.php`
- **What it does:** Implements a **"Remember my email"** user preference cookie (`abiso_remember_email`, 30-day expiry, `HttpOnly`, `SameSite=Lax`, `Path=/`).
  - When checked at login, PHP calls `setcookie()` to save only the user's email address (never passwords or tokens).
  - After logging out and returning to `login.php`, PHP reads `$_COOKIE['abiso_remember_email']`, validates it with `filter_var()`, pre-fills the Email input, and keeps the checkbox checked.
  - Unchecking it and logging in expires/deletes the cookie.
- **How to show during defense:** Check **Remember my email** → Log in → Open **Browser DevTools → Application → Cookies → `http://localhost`** to show `abiso_remember_email` alongside `ABISO_SESSION` → Log out → Show the email stays pre-filled on `login.php`.

---

## Important Project Requirements — Defense Checklist

1. **Real-World Relevance:** Built specifically for power interruption advisories across Mati City's 26 barangays, not generic CRUD.
2. **Problem Justification:** Walk the panel through the **Problem & Solution** section on `index.php` before logging in.
3. **Practical Solution:** Show targeted alerts, barangay switching, and admin verification of resident outage reports.
4. **Technical Implementation:** Open `config/Database.php`, `patterns/`, `services/NotificationService.php`, `includes/security.php`, `includes/auth.php`, and `api/announcements/index.php` to prove every concept is real code.
5. **Working System:** Start **Apache** and **MySQL** in XAMPP Control Panel and open `http://localhost/Integ-2-Final-Project/`.
6. **Individual Understanding:** Review the 4 quick demo steps below so every member can present any section confidently.

---

## Quick Face-to-Face Presentation Demo Script

**Demo Accounts** (seeded in `database.sql`):
- **Admin:** `admin@abiso.local` / `Admin123!`
- **Resident 1 (Barangay Central):** `juan@abiso.local` / `Resident123!`
- **Resident 3 (Barangay Dahican):** `carlo@abiso.local` / `Resident123!`

1. **Auth, Sessions, Cookies & Rate Limiter (~2 min):**
   - On `login.php`, submit 5 wrong passwords → show attempts counting down `4 → 3 → 2 → 1` and the `01:00` lockout countdown disabling all inputs (clears automatically after 60s, or reset `login_attempts` in phpMyAdmin for demo speed).
   - Check **Remember my email**, sign in as `juan@abiso.local`, inspect `ABISO_SESSION` and `abiso_remember_email` in DevTools → Application → Cookies, then sign out to show email persistence.
2. **Observer Pattern & Scheduled Power Advisory (~2 min):**
   - Resident (`juan@abiso.local`) is subscribed to **Barangay Central**.
   - In another window, sign in as Admin (`admin@abiso.local`) → **Power Announcements → Create Power Announcement** for **Barangay Central** → click **Publish & Notify Residents**.
   - Return to Resident window → notification bell updates automatically (`POWER INTERRUPTION ALERT: ...`) and links to full details; Carlo in **Barangay Dahican** is *not* notified.
3. **Outage Reporting & Admin Verification (~2 min):**
   - Resident submits a power outage via **Report a Power Outage** → appears as `Pending` in **My Reports** (not auto-published).
   - Admin opens **Outage Reports → Review**, marks it **Verified** with remarks (logged in `report_status`), and clicks **Create Emergency Announcement** to alert affected residents.
4. **REST API & Automated Verification (~1 min):**
   - Run in PowerShell to show live `GET`, `POST`, `PUT`, `DELETE`, Singleton, Observer, RBAC (`403`), CSRF (`403`), ownership (`404`), FK protection (`409`), rate limit (`429`), and cookie checks passing:
     ```powershell
     C:\xampp\php\php.exe tests\verify.php
     ```

