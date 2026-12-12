-- ============================================================================
-- ABISO — Community Power Interruption Alert System
-- Database Schema & Sample Seed Data (MySQL / XAMPP)
-- ============================================================================
-- Demo Credentials:
--   Administrator : admin@abiso.local / Admin123!
--   Resident 1    : juan@abiso.local  / Resident123!
--   Resident 2    : maria@abiso.local / Resident123!
--   Resident 3    : carlo@abiso.local / Resident123!
-- ============================================================================

CREATE DATABASE IF NOT EXISTS abiso_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE abiso_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS login_attempts;
DROP TABLE IF EXISTS report_status;
DROP TABLE IF EXISTS outage_reports;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS announcements;
DROP TABLE IF EXISTS subscriptions;
DROP TABLE IF EXISTS barangays;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- 1. users
-- ----------------------------------------------------------------------------
CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(160) NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'resident') NOT NULL DEFAULT 'resident',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. barangays
-- ----------------------------------------------------------------------------
CREATE TABLE barangays (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    barangay_name VARCHAR(120) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_barangays_name (barangay_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. subscriptions
-- ----------------------------------------------------------------------------
CREATE TABLE subscriptions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    barangay_id INT UNSIGNED NOT NULL,
    subscribed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_subscriptions_user_barangay (user_id, barangay_id),
    KEY idx_subscriptions_barangay (barangay_id),
    CONSTRAINT fk_subscriptions_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_subscriptions_barangay
        FOREIGN KEY (barangay_id) REFERENCES barangays (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. announcements (Power Interruption Advisories)
-- ----------------------------------------------------------------------------
CREATE TABLE announcements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id INT UNSIGNED NOT NULL,
    barangay_id INT UNSIGNED NOT NULL,
    title VARCHAR(180) NOT NULL,
    description TEXT NOT NULL,
    announcement_type ENUM('Scheduled', 'Emergency') NOT NULL,
    start_datetime DATETIME NOT NULL,
    end_datetime DATETIME NOT NULL,
    status ENUM('Upcoming', 'Ongoing', 'Resolved', 'Cancelled') NOT NULL DEFAULT 'Upcoming',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_announcements_barangay_status (barangay_id, status),
    KEY idx_announcements_type_status (announcement_type, status),
    KEY idx_announcements_start (start_datetime),
    CONSTRAINT fk_announcements_admin
        FOREIGN KEY (admin_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_announcements_barangay
        FOREIGN KEY (barangay_id) REFERENCES barangays (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. notifications
-- ----------------------------------------------------------------------------
CREATE TABLE notifications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    announcement_id INT UNSIGNED NOT NULL,
    message VARCHAR(500) NOT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_notifications_user_read (user_id, is_read, created_at),
    KEY idx_notifications_announcement (announcement_id),
    CONSTRAINT fk_notifications_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_notifications_announcement
        FOREIGN KEY (announcement_id) REFERENCES announcements (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. outage_reports (Unexpected Power Outage Reports)
-- ----------------------------------------------------------------------------
CREATE TABLE outage_reports (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    barangay_id INT UNSIGNED NOT NULL,
    location VARCHAR(200) NOT NULL,
    description TEXT NOT NULL,
    observed_datetime DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status ENUM('Pending', 'Verified', 'Rejected', 'Resolved') NOT NULL DEFAULT 'Pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_reports_barangay_status (barangay_id, status),
    KEY idx_reports_user (user_id),
    CONSTRAINT fk_reports_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_reports_barangay
        FOREIGN KEY (barangay_id) REFERENCES barangays (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. report_status (Audit log for power outage report reviews)
-- ----------------------------------------------------------------------------
CREATE TABLE report_status (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    report_id INT UNSIGNED NOT NULL,
    admin_id INT UNSIGNED NOT NULL,
    previous_status ENUM('Pending', 'Verified', 'Rejected', 'Resolved') NOT NULL,
    new_status ENUM('Pending', 'Verified', 'Rejected', 'Resolved') NOT NULL,
    remarks TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_report_status_report (report_id, created_at),
    CONSTRAINT fk_report_status_report
        FOREIGN KEY (report_id) REFERENCES outage_reports (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_report_status_admin
        FOREIGN KEY (admin_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. login_attempts (IP-based login rate limiting)
-- ----------------------------------------------------------------------------
CREATE TABLE login_attempts (
    ip_address VARCHAR(45) NOT NULL PRIMARY KEY,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until INT UNSIGNED NULL DEFAULT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SAMPLE SEED DATA (Power Interruption Records Only)
-- ============================================================================

INSERT INTO users (id, full_name, email, password, role) VALUES
(1, 'Engr. Roberto Santos', 'admin@abiso.local', '$2y$10$2nVK0T4n/Z1CTb/BK38LhuA8JT45qVw9flP0wDnyncdpqLK/9fJDi', 'admin'),
(2, 'Juan Dela Cruz', 'juan@abiso.local', '$2y$10$fefv4Vw5Qp5NfWSodESYveWUwldrroBKdYbKUdwiYgGIx2HjPkstG', 'resident'),
(3, 'Maria Clara Reyes', 'maria@abiso.local', '$2y$10$fefv4Vw5Qp5NfWSodESYveWUwldrroBKdYbKUdwiYgGIx2HjPkstG', 'resident'),
(4, 'Carlo Mendoza', 'carlo@abiso.local', '$2y$10$fefv4Vw5Qp5NfWSodESYveWUwldrroBKdYbKUdwiYgGIx2HjPkstG', 'resident');

INSERT INTO barangays (id, barangay_name) VALUES
(1, 'Barangay Badas'),
(2, 'Barangay Bobon'),
(3, 'Barangay Buso'),
(4, 'Barangay Cabuaya'),
(5, 'Barangay Central'),
(6, 'Barangay Culian'),
(7, 'Barangay Dahican'),
(8, 'Barangay Danao'),
(9, 'Barangay Dawan'),
(10, 'Barangay Don Enrique Lopez'),
(11, 'Barangay Don Martin Marundan'),
(12, 'Barangay Don Salvador Lopez, Sr.'),
(13, 'Barangay Langka'),
(14, 'Barangay Lawigan'),
(15, 'Barangay Libudon'),
(16, 'Barangay Luban'),
(17, 'Barangay Macambol'),
(18, 'Barangay Mamali'),
(19, 'Barangay Matiao'),
(20, 'Barangay Mayo'),
(21, 'Barangay Sainz'),
(22, 'Barangay Sanghay'),
(23, 'Barangay Tagabakid'),
(24, 'Barangay Tagbinonga'),
(25, 'Barangay Taguibo'),
(26, 'Barangay Tamisan');

INSERT INTO subscriptions (user_id, barangay_id) VALUES
(2, 5),
(3, 5),
(4, 7);

INSERT INTO announcements (id, admin_id, barangay_id, title, description, announcement_type, start_datetime, end_datetime, status) VALUES
(1, 1, 5, 'Scheduled Transformer & Line Maintenance along Quezon St.',
 'Routine preventive maintenance and replacement of aging distribution poles along Quezon Street and Purok 1 to Purok 3 in Barangay Central, Mati City. Residents are advised to unplug sensitive appliances and charge essential devices prior to the interruption window.',
 'Scheduled',
 DATE_ADD(NOW(), INTERVAL 1 DAY), DATE_ADD(NOW(), INTERVAL 30 HOUR), 'Upcoming'),

(2, 1, 5, 'Emergency Pole & Overhead Line Repair near Mati Central Elementary School',
 'A primary distribution line tripped after a fallen tree branch damaged a utility pole near Mati Central Elementary School. DORECO line crews are currently on site conducting emergency restoration.',
 'Emergency',
 DATE_SUB(NOW(), INTERVAL 2 HOUR), DATE_ADD(NOW(), INTERVAL 4 HOUR), 'Ongoing'),

(3, 1, 7, 'Scheduled Feeder Breaker Testing & Pole Relocation in Dahican',
 'Preventive testing of distribution circuit breakers and pole relocation along Dahican coastal highway. Please secure backup lighting and turn off heavy appliances ahead of schedule.',
 'Scheduled',
 DATE_ADD(NOW(), INTERVAL 2 DAY), DATE_ADD(NOW(), INTERVAL 54 HOUR), 'Upcoming'),

(4, 1, 19, 'Matiao Substation Feeder Reconductoring Works',
 'Upgrading overhead conductors along the Barangay Matiao feeder line to reduce voltage fluctuations during peak evening hours.',
 'Scheduled',
 DATE_SUB(NOW(), INTERVAL 3 DAY), DATE_SUB(NOW(), INTERVAL 66 HOUR), 'Resolved');

INSERT INTO notifications (user_id, announcement_id, message, is_read) VALUES
(2, 1, 'POWER INTERRUPTION ALERT: A scheduled power interruption will affect Barangay Central - Scheduled Transformer & Line Maintenance along Quezon St. Please prepare accordingly.', 0),
(3, 1, 'POWER INTERRUPTION ALERT: A scheduled power interruption will affect Barangay Central - Scheduled Transformer & Line Maintenance along Quezon St. Please prepare accordingly.', 1),
(2, 2, 'EMERGENCY POWER INTERRUPTION ALERT: An emergency power interruption is affecting Barangay Central - Emergency Pole & Overhead Line Repair near Mati Central Elementary School. Please prepare accordingly.', 0),
(3, 2, 'EMERGENCY POWER INTERRUPTION ALERT: An emergency power interruption is affecting Barangay Central - Emergency Pole & Overhead Line Repair near Mati Central Elementary School. Please prepare accordingly.', 0),
(4, 3, 'POWER INTERRUPTION ALERT: A scheduled power interruption will affect Barangay Dahican - Scheduled Feeder Breaker Testing & Pole Relocation in Dahican. Please prepare accordingly.', 0);

INSERT INTO outage_reports (id, user_id, barangay_id, location, description, observed_datetime, status) VALUES
(1, 2, 5, 'Purok 2, near Mati Central Elementary School', 'Sudden power outage across the block after a tree branch hit the overhead electrical wire during strong wind.', DATE_SUB(NOW(), INTERVAL 3 HOUR), 'Verified'),
(2, 4, 7, 'Purok Baywalk, Dahican Coastal Road', 'Sudden blackout affecting about 15 houses after a loud pop from the corner electric transformer pole.', DATE_SUB(NOW(), INTERVAL 1 HOUR), 'Pending'),
(3, 3, 5, 'Purok 4, Limatoc Street, Barangay Central', 'Flickering lights and persistent low voltage observed since early morning along the whole street.', DATE_SUB(NOW(), INTERVAL 4 HOUR), 'Pending');

INSERT INTO report_status (report_id, admin_id, previous_status, new_status, remarks) VALUES
(1, 1, 'Pending', 'Verified', 'Confirmed damaged primary distribution line near Mati Central Elementary School. Line crew dispatched and emergency power advisory issued.');
