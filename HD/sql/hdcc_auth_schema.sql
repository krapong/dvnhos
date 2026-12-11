-- Version 2: only two roles; no changes to tables belonging to other applications.
CREATE TABLE hdcc_users (
  user_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  display_name VARCHAR(128) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','staff') NOT NULL,
  is_active TINYINT UNSIGNED NOT NULL DEFAULT 1,
  must_change_password TINYINT UNSIGNED NOT NULL DEFAULT 1,
  auth_version INT UNSIGNED NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  password_changed_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_hdcc_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE hdcc_login_attempts (
  attempt_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  attempt_key CHAR(64) CHARACTER SET ascii NOT NULL,
  succeeded TINYINT UNSIGNED NOT NULL,
  attempted_at DATETIME NOT NULL,
  KEY ix_hdcc_login_key_time (attempt_key,attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
