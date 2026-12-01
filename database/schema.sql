-- ============================================================
-- Secure Smart Traffic Light System : database schema (no personal data)
-- MySQL 8.x. Import with HeidiSQL (File > Run SQL file) or phpMyAdmin.
-- Creates an EMPTY system: no users, no audit logs, no password hashes.
-- Create the first Administrator afterwards with:  php tools/create_admin.php
-- ============================================================

CREATE DATABASE IF NOT EXISTS `smart_traffic`
  DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `smart_traffic`;

-- ------------------------------------------------------------
-- roles
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `roles` (
  `role_id`   int NOT NULL AUTO_INCREMENT,
  `role_name` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  PRIMARY KEY (`role_id`),
  UNIQUE KEY `role_name` (`role_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO `roles` (`role_id`, `role_name`) VALUES
  (1, 'Administrator'),
  (2, 'Operator');

-- ------------------------------------------------------------
-- users (per-account lockout columns: failed_attempts, lockout_time, is_admin_locked)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `user_id`         int NOT NULL AUTO_INCREMENT,
  `username`        varchar(50)  COLLATE utf8mb4_general_ci NOT NULL,
  `password_hash`   varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `role_id`         int NOT NULL,
  `full_name`       varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `status`          enum('Active','Inactive') COLLATE utf8mb4_general_ci DEFAULT 'Active',
  `failed_attempts` int NOT NULL DEFAULT 0,
  `lockout_time`    datetime NULL DEFAULT NULL,
  `is_admin_locked` tinyint(1) NOT NULL DEFAULT 0,
  `created_at`      timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `username` (`username`),
  KEY `role_id` (`role_id`),
  CONSTRAINT `users_ibfk_1` FOREIGN KEY (`role_id`) REFERENCES `roles` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ------------------------------------------------------------
-- event_logs (audit trail)
-- event_type values: LOGIN_SUCCESS, LOGIN_FAILED, LOGIN_PENDING_APPROVAL, LOGOUT,
--   SIGNAL_OVERRIDE, OVERRIDE_BLOCKED, MODE_MANUAL, MODE_AUTOMATIC, USER_MANAGEMENT,
--   ACCOUNT_UNLOCKED, POLICY_UPDATED, API_KEY_ROTATED, API_KEY_REVEALED,
--   EMERGENCY_LOCKOUT, LOCKOUT_RELEASED, ROI_CALIBRATED, SYSTEM_STARTUP,
--   CRITICAL_SECURITY_ALERT, ALERT_ACKNOWLEDGED
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `event_logs` (
  `log_id`        int NOT NULL AUTO_INCREMENT,
  `user_id`       int DEFAULT NULL,
  `event_type`    varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  `details`       text COLLATE utf8mb4_general_ci NOT NULL,
  `time_recorded` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`log_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `event_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ------------------------------------------------------------
-- system_settings (state machine, mode, heartbeat, lockout policy, timing, ROI/vision)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `system_settings` (
  `setting_key`   varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  `setting_value` text COLLATE utf8mb4_general_ci NOT NULL,   -- text: roi_boxes holds JSON polygons
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- api_secret_key is NOT seeded: until an Administrator rotates the key on the dashboard,
-- the server uses API_SECRET_KEY from config/db.php.
INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`) VALUES
  ('maintenance_mode',     '0'),
  ('manual_locked',        '0'),
  ('current_phase_index',  '0'),
  ('last_phase_change',    '0'),
  ('esp32_last_seen',      '0'),
  ('lockout_max_attempts', '3'),
  ('lockout_minutes',      '5'),
  ('base_green_sec',       '5'),
  ('extended_green_sec',   '10'),
  ('roi_low_threshold',    '2000'),
  ('roi_high_threshold',   '8000'),
  ('roi_boxes', '{"Road A":[[40,220],[210,220],[210,330],[40,330]],"Road B":[[330,100],[420,100],[420,210],[330,210]],"Road C":[[380,290],[610,290],[610,370],[380,370]]}');

-- ------------------------------------------------------------
-- traffic_status (one row per road)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `traffic_status` (
  `status_id`        int NOT NULL AUTO_INCREMENT,
  `road_name`        varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  `current_phase`    enum('RED','YELLOW','GREEN') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'RED',
  `congestion_level` enum('LOW','MEDIUM','HIGH')  COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'LOW',
  `time_recorded`    timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`status_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Only insert the three roads on a fresh table (running this file twice will not duplicate them)
INSERT INTO `traffic_status` (`road_name`, `current_phase`, `congestion_level`)
SELECT v.road_name, 'RED', 'LOW'
  FROM (SELECT 'Road A' AS road_name UNION ALL SELECT 'Road B' UNION ALL SELECT 'Road C') AS v
 WHERE (SELECT COUNT(*) FROM `traffic_status`) = 0;

-- ------------------------------------------------------------
-- OPTIONAL hardening: a least-privilege database account instead of root.
-- Uncomment, choose a real password, then use these credentials in config/db.php.
-- ------------------------------------------------------------
-- CREATE USER IF NOT EXISTS 'smart_traffic_app'@'localhost' IDENTIFIED BY 'change-this-password';
-- GRANT SELECT, INSERT, UPDATE ON `smart_traffic`.* TO 'smart_traffic_app'@'localhost';
-- FLUSH PRIVILEGES;
