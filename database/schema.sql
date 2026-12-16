CREATE DATABASE IF NOT EXISTS `securereport`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `securereport`;

CREATE TABLE IF NOT EXISTS `officers` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(100) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_officers_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reports` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `report_code` VARCHAR(20) NOT NULL,
  `tracking_hash` CHAR(64) NOT NULL,
  `category` VARCHAR(60) NOT NULL,
  `status` ENUM('Diajukan', 'Diproses', 'Menunggu Konfirmasi', 'Selesai', 'Ditolak') NOT NULL DEFAULT 'Diajukan',
  `title_ciphertext` TEXT NOT NULL,
  `title_key_id` CHAR(32) NOT NULL,
  `body_ciphertext` MEDIUMTEXT NOT NULL,
  `body_key_id` CHAR(32) NOT NULL,
  `handled_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `has_unread_student_reply` TINYINT(1) NOT NULL DEFAULT 0,
  `solution_given_at` DATETIME NULL DEFAULT NULL,
  `confirmation_deadline_at` DATETIME NULL DEFAULT NULL,
  `closed_at` DATETIME NULL DEFAULT NULL,
  `closure_type` ENUM('confirmed_by_student', 'auto_closed_72h', 'rejected_by_officer') NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reports_code` (`report_code`),
  UNIQUE KEY `uq_reports_tracking_hash` (`tracking_hash`),
  UNIQUE KEY `uq_reports_title_key` (`title_key_id`),
  UNIQUE KEY `uq_reports_body_key` (`body_key_id`),
  KEY `idx_reports_status_created` (`status`, `created_at`),
  KEY `idx_reports_category` (`category`),
  KEY `idx_reports_deadline` (`status`, `confirmation_deadline_at`),
  KEY `idx_reports_handled_by` (`handled_by`),
  CONSTRAINT `fk_reports_officer`
    FOREIGN KEY (`handled_by`) REFERENCES `officers` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `report_activities` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `report_id` BIGINT UNSIGNED NOT NULL,
  `activity_type` ENUM(
    'submitted',
    'processing_started',
    'officer_reply',
    'student_reply',
    'solution_given',
    'solution_accepted',
    'issue_unresolved',
    'rejected',
    'auto_closed'
  ) NOT NULL,
  `actor_role` ENUM('student', 'officer', 'system') NOT NULL,
  `officer_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `content_ciphertext` MEDIUMTEXT NULL DEFAULT NULL,
  `content_key_id` CHAR(32) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_activities_report_created` (`report_id`, `created_at`),
  KEY `idx_activities_type` (`activity_type`),
  KEY `idx_activities_officer` (`officer_id`),
  CONSTRAINT `fk_activities_report`
    FOREIGN KEY (`report_id`) REFERENCES `reports` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT `fk_activities_officer`
    FOREIGN KEY (`officer_id`) REFERENCES `officers` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `report_attachments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `report_id` BIGINT UNSIGNED NOT NULL,
  `activity_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `stored_filename` VARCHAR(64) NOT NULL,
  `mime_type` ENUM('image/jpeg', 'image/png') NOT NULL,
  `file_size` INT UNSIGNED NOT NULL,
  `width` SMALLINT UNSIGNED NOT NULL,
  `height` SMALLINT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_attachments_filename` (`stored_filename`),
  KEY `idx_attachments_report_activity` (`report_id`, `activity_id`),
  CONSTRAINT `fk_attachments_report`
    FOREIGN KEY (`report_id`) REFERENCES `reports` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT `fk_attachments_activity`
    FOREIGN KEY (`activity_id`) REFERENCES `report_activities` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rate_limits` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `scope` VARCHAR(30) NOT NULL,
  `identifier_hash` CHAR(64) NOT NULL,
  `attempts` INT UNSIGNED NOT NULL DEFAULT 1,
  `window_start` DATETIME NOT NULL,
  `blocked_until` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rate_limits_scope_identifier` (`scope`, `identifier_hash`),
  KEY `idx_rate_limits_window` (`window_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
