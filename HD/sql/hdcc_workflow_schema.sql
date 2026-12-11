-- Version 3: clinical workflow data, exclusively in new HD-owned tables.
CREATE TABLE hdcc_status_events (
 event_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 patient_id BIGINT UNSIGNED NOT NULL,
 status_code VARCHAR(24) NOT NULL,
 effective_date DATE NOT NULL,
 note_text VARCHAR(1000) NOT NULL,
 actor_identifier VARCHAR(128) NOT NULL,
 created_at DATETIME NOT NULL,
 KEY ix_hdcc_status_patient_date(patient_id,effective_date,event_id),
 CONSTRAINT fk_hdcc_status_patient FOREIGN KEY(patient_id) REFERENCES hdcc_patients(patient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE hdcc_dialysis_sessions (
 session_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 patient_id BIGINT UNSIGNED NOT NULL,
 session_date DATE NOT NULL,
 shift_code VARCHAR(16) NOT NULL,
 outcome_code VARCHAR(24) NOT NULL,
 payload LONGTEXT NOT NULL,
 version_no INT UNSIGNED NOT NULL DEFAULT 1,
 is_void TINYINT UNSIGNED NOT NULL DEFAULT 0,
 actor_identifier VARCHAR(128) NOT NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 UNIQUE KEY uq_hdcc_session_slot(patient_id,session_date,shift_code),
 KEY ix_hdcc_session_date(session_date),
 CONSTRAINT fk_hdcc_session_patient FOREIGN KEY(patient_id) REFERENCES hdcc_patients(patient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE hdcc_lab_plans (
 plan_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 patient_id BIGINT UNSIGNED NOT NULL,
 lab_items_code VARCHAR(32) NOT NULL,
 first_due_date DATE NOT NULL,
 interval_days SMALLINT UNSIGNED NOT NULL,
 is_active TINYINT UNSIGNED NOT NULL DEFAULT 1,
 version_no INT UNSIGNED NOT NULL DEFAULT 1,
 note_text VARCHAR(1000) NOT NULL,
 actor_identifier VARCHAR(128) NOT NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 UNIQUE KEY uq_hdcc_plan_item(patient_id,lab_items_code),
 CONSTRAINT fk_hdcc_plan_patient FOREIGN KEY(patient_id) REFERENCES hdcc_patients(patient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
