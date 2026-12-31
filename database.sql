-- ============================================================
-- CyberShield — Final Database Schema
-- 12 tables: users, audit_logs, categories, reports,
-- report_timeline, evidence_files, notifications,
-- analyst_requests, login_attempts, siem_rules,
-- siem_logs, siem_alerts
-- ============================================================

CREATE DATABASE IF NOT EXISTS cybershield
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
USE cybershield;

-- ------------------------------------------------------------
-- 1. USERS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    phone VARCHAR(20) DEFAULT '',
    role ENUM('user','analyst','admin') DEFAULT 'user',
    status ENUM('active','suspended') DEFAULT 'active',
    last_login DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 2. AUDIT LOGS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS audit_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    username VARCHAR(50) DEFAULT 'guest',
    role VARCHAR(20) DEFAULT 'unknown',
    action VARCHAR(100) NOT NULL,
    module VARCHAR(50) NOT NULL,
    description TEXT NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    user_agent VARCHAR(255) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_created (created_at),
    INDEX idx_action (action)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 3. CATEGORIES
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) UNIQUE NOT NULL,
    description TEXT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 4. REPORTS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_no VARCHAR(20) UNIQUE NOT NULL,
    user_id INT NOT NULL,
    assigned_to INT DEFAULT NULL,
    category_id INT DEFAULT NULL,
    title VARCHAR(200) NOT NULL,
    severity ENUM('Critical','High','Medium','Low') DEFAULT 'Medium',
    description TEXT NOT NULL,
    incident_date DATE NOT NULL,
    suspect_info TEXT NULL,
    status ENUM('New','Assigned','Under Review','In Progress','Resolved','Closed') DEFAULT 'New',
    analyst_remarks TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
    INDEX idx_status (status),
    INDEX idx_assigned (assigned_to)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 5. REPORT TIMELINE
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS report_timeline (
    id INT AUTO_INCREMENT PRIMARY KEY,
    report_id INT NOT NULL,
    user_id INT DEFAULT NULL,
    action VARCHAR(100) NOT NULL,
    note TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE CASCADE,
    INDEX idx_report (report_id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 6. EVIDENCE FILES
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS evidence_files (
    id INT AUTO_INCREMENT PRIMARY KEY,
    report_id INT NOT NULL,
    uploaded_by INT NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    stored_name VARCHAR(255) NOT NULL,
    file_type VARCHAR(50) NOT NULL,
    file_size INT NOT NULL,
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE CASCADE,
    FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_report (report_id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 7. NOTIFICATIONS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    report_id INT DEFAULT NULL,
    message TEXT NOT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_unread (user_id, is_read)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 8. ANALYST REQUESTS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS analyst_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    reason TEXT NOT NULL,
    skills TEXT NULL,
    status ENUM('pending','approved','rejected') DEFAULT 'pending',
    reviewed_by INT DEFAULT NULL,
    reviewed_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 9. LOGIN ATTEMPTS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS login_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    success TINYINT(1) DEFAULT 0,
    cleared TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user (username),
    INDEX idx_ip (ip_address),
    INDEX idx_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ip_blocks (
    ip_address VARCHAR(45) PRIMARY KEY,
    blocked_until DATETIME NOT NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 10. SIEM RULES
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS siem_rules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) UNIQUE NOT NULL,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) NOT NULL,
    severity ENUM('Critical','High','Medium','Info') DEFAULT 'Medium',
    is_active TINYINT(1) DEFAULT 1,
    threshold INT NOT NULL DEFAULT 1,
    window_minutes INT NOT NULL DEFAULT 5
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 11. SIEM LOGS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS siem_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    rule_id INT DEFAULT NULL,
    severity ENUM('Critical','High','Medium','Info') DEFAULT 'Info',
    event_type VARCHAR(100) NOT NULL,
    user_id INT DEFAULT NULL,
    username VARCHAR(255) DEFAULT 'guest',
    attempted_input VARCHAR(100) NULL,
    ip_address VARCHAR(45) NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (rule_id) REFERENCES siem_rules(id) ON DELETE SET NULL,
    INDEX idx_created (created_at),
    INDEX idx_severity (severity)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 12. SIEM ALERTS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS siem_alerts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    rule_id INT DEFAULT NULL,
    log_id INT DEFAULT NULL,
    ip_address VARCHAR(45) NOT NULL,
    severity ENUM('Critical','High','Medium','Info') DEFAULT 'Medium',
    message TEXT NOT NULL,
    status ENUM('New','Acknowledged','Resolved') NOT NULL DEFAULT 'New',
    note TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (rule_id) REFERENCES siem_rules(id) ON DELETE SET NULL,
    FOREIGN KEY (log_id) REFERENCES siem_logs(id) ON DELETE SET NULL,
    INDEX idx_created (created_at),
    INDEX idx_status (status)
) ENGINE=InnoDB;

-- ============================================================
-- SEED DATA
-- ============================================================

-- Default categories
INSERT IGNORE INTO categories (name, description) VALUES
('Cybercrime',           'Social media hacking, phishing, online fraud, identity theft'),
('Security Incident',    'Unauthorized access, suspicious login, data breach, account compromise'),
('Vulnerability Report', 'SQL injection, XSS, weak passwords, security misconfiguration'),
('Bug Report',           'Login errors, broken features, system crashes, data corruption'),
('Online Fraud',         'Financial scams, fake websites, payment fraud, investment fraud'),
('Social Media Abuse',   'Harassment, impersonation, fake profiles, cyberbullying'),
('Ransomware',           'File encryption, ransom demand, malware infection'),
('Other',                'Any cybersecurity issue not listed above');

-- SIEM detection rules (12 total)
INSERT IGNORE INTO siem_rules (code, name, description, severity) VALUES
('failed_login',     'Failed Login',           'A wrong password is entered',                                                 'Medium'),
('brute_force',      'Brute Force Login',      '5 failed logins in a row',                                                    'Critical'),
('account_locked',   'Account Locked Attempt', 'Someone tries to log in to a locked account',                                 'High'),
('blocked_ip',       'Blocked IP Attempt',     'A blocked IP tries to log in',                                                'High'),
('sql_injection',    'SQL Injection Attempt',  'Input contains UNION SELECT, OR 1=1, DROP TABLE and similar',                 'Critical'),
('xss',              'XSS Attempt',            'Input contains <script, onerror=, onload=, javascript:',                      'Critical'),
('path_traversal',   'Path Traversal',         'Input contains ../ or ..\\',                                                  'High'),
('dangerous_upload', 'Dangerous File Upload',  'A file such as .php or .exe, or a double extension',                          'High'),
('file_mismatch',    'File Type Mismatch',     'The real file type does not match its extension',                             'High'),
('access_violation', 'Access Violation',       'A user opens another role''s page',                                           'Medium'),
('manual_unlock',    'Manual Unlock',          'An admin unlocks an account or IP',                                           'Info'),
('csrf_blocked',     'CSRF Blocked',           'A POST request arrived without a valid CSRF token',                           'High');

-- Thresholds and severities
UPDATE siem_rules SET threshold = 5 WHERE code = 'brute_force';
UPDATE siem_rules SET description = '5 failed logins from one IP in 5 minutes', severity = 'High' WHERE code = 'brute_force';
UPDATE siem_rules SET severity = 'High' WHERE code IN ('sql_injection', 'access_violation');
UPDATE siem_rules SET severity = 'Medium' WHERE code IN ('xss', 'dangerous_upload', 'file_mismatch');

-- No default admin. After importing, run:  php tools/create-admin.php
