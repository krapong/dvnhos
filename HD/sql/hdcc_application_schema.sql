-- Draft for the selected nursing_center database on 10.0.2.14.
-- Run read-only inventory first. Stop if any hdcc_ table already belongs to another application.
-- No CREATE DATABASE, ALTER, DROP, TRIGGER, or writes to existing application tables.
-- All foreign keys refer exclusively to new hdcc_ tables. Dates/times: Asia/Bangkok.

CREATE TABLE hdcc_schema_versions (
  version_no INT UNSIGNED NOT NULL PRIMARY KEY,
  application_key VARCHAR(64) NOT NULL,
  installed_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE hdcc_patients (
  patient_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  source_system VARCHAR(64) NOT NULL,
  hn VARCHAR(20) NOT NULL,
  full_name VARCHAR(255) NOT NULL,
  source_updated_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_hdcc_patient_hn (source_system,hn)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE hdcc_hd_registry (
  registry_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  patient_id BIGINT UNSIGNED NOT NULL,
  registration_source VARCHAR(64) NOT NULL,
  status_code VARCHAR(32) NOT NULL DEFAULT 'pending_review',
  sync_labs TINYINT UNSIGNED NOT NULL DEFAULT 0,
  effective_from DATE NULL,
  effective_to DATE NULL,
  evidence_text TEXT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY ix_hdcc_registry_patient (patient_id),
  CONSTRAINT fk_hdcc_registry_patient FOREIGN KEY (patient_id) REFERENCES hdcc_patients(patient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE hdcc_import_batches (
  batch_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  import_type VARCHAR(32) NOT NULL,
  original_filename VARCHAR(255) NOT NULL,
  file_sha256 CHAR(64) NOT NULL,
  status_code VARCHAR(32) NOT NULL DEFAULT 'preview',
  row_count INT UNSIGNED NOT NULL DEFAULT 0,
  accepted_count INT UNSIGNED NOT NULL DEFAULT 0,
  review_count INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  committed_at DATETIME NULL,
  UNIQUE KEY uq_hdcc_import_file (import_type,file_sha256)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE hdcc_import_rows (
  import_row_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  batch_id BIGINT UNSIGNED NOT NULL,
  source_sheet VARCHAR(128) NULL,
  source_row_number INT UNSIGNED NOT NULL,
  hn_raw VARCHAR(64) NULL,
  patient_id BIGINT UNSIGNED NULL,
  raw_payload LONGTEXT NOT NULL,
  status_code VARCHAR(32) NOT NULL DEFAULT 'pending_review',
  validation_message TEXT NULL,
  created_at DATETIME NOT NULL,
  KEY ix_hdcc_import_batch (batch_id),
  CONSTRAINT fk_hdcc_import_batch FOREIGN KEY (batch_id) REFERENCES hdcc_import_batches(batch_id),
  CONSTRAINT fk_hdcc_import_patient FOREIGN KEY (patient_id) REFERENCES hdcc_patients(patient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE hdcc_deceased_registry (
  deceased_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  patient_id BIGINT UNSIGNED NOT NULL,
  death_date DATE NULL,
  related_an VARCHAR(32) NULL,
  confirmation_source VARCHAR(64) NOT NULL,
  source_payload LONGTEXT NULL,
  review_required TINYINT UNSIGNED NOT NULL DEFAULT 1,
  import_batch_id BIGINT UNSIGNED NULL,
  verified_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_hdcc_deceased_patient (patient_id),
  KEY ix_hdcc_deceased_date (death_date),
  CONSTRAINT fk_hdcc_deceased_patient FOREIGN KEY (patient_id) REFERENCES hdcc_patients(patient_id),
  CONSTRAINT fk_hdcc_deceased_batch FOREIGN KEY (import_batch_id) REFERENCES hdcc_import_batches(batch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE hdcc_lab_results (
  lab_result_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  patient_id BIGINT UNSIGNED NOT NULL,
  source_system VARCHAR(64) NOT NULL,
  lab_order_number BIGINT UNSIGNED NOT NULL,
  lab_items_code VARCHAR(32) NOT NULL,
  item_name VARCHAR(255) NULL,
  result_raw TEXT NULL,
  unit_text VARCHAR(128) NULL,
  reference_raw TEXT NULL,
  order_date DATE NOT NULL,
  report_at DATETIME NULL,
  approve_at DATETIME NULL,
  result_state VARCHAR(32) NOT NULL,
  source_payload LONGTEXT NOT NULL,
  synced_at DATETIME NOT NULL,
  UNIQUE KEY uq_hdcc_lab_source (source_system,lab_order_number,lab_items_code),
  KEY ix_hdcc_lab_patient_date (patient_id,order_date),
  CONSTRAINT fk_hdcc_lab_patient FOREIGN KEY (patient_id) REFERENCES hdcc_patients(patient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE hdcc_snapshots (
  cache_key CHAR(64) NOT NULL PRIMARY KEY,
  snapshot_type VARCHAR(32) NOT NULL,
  synced_at DATETIME NOT NULL,
  payload LONGTEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE hdcc_sync_log (
  sync_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  sync_type VARCHAR(32) NOT NULL,
  attempted_at DATETIME NOT NULL,
  completed_at DATETIME NULL,
  range_start DATE NULL,
  range_end DATE NULL,
  outcome VARCHAR(32) NOT NULL,
  record_count INT UNSIGNED NULL,
  message_code VARCHAR(64) NULL,
  KEY ix_hdcc_sync_time (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE hdcc_audit_log (
  audit_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  actor_identifier VARCHAR(128) NOT NULL,
  action_code VARCHAR(64) NOT NULL,
  entity_type VARCHAR(64) NOT NULL,
  entity_identifier VARCHAR(128) NULL,
  import_batch_id BIGINT UNSIGNED NULL,
  change_payload LONGTEXT NULL,
  created_at DATETIME NOT NULL,
  KEY ix_hdcc_audit_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO hdcc_schema_versions(version_no,application_key,installed_at)
VALUES (1,'hd-command-center',NOW());

