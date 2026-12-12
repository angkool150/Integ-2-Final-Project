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
