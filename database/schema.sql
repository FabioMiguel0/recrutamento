CREATE DATABASE IF NOT EXISTS darcan_recruitment CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE darcan_recruitment;

CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('ADMIN','MANAGER','CANDIDATE') NOT NULL DEFAULT 'CANDIDATE',
  phone VARCHAR(40) NULL,
  whatsapp_opt_in TINYINT(1) NOT NULL DEFAULT 0,
  in_app_notifications TINYINT(1) NOT NULL DEFAULT 1,
  whatsapp_notifications TINYINT(1) NOT NULL DEFAULT 0,
  avatar_data_url LONGTEXT NULL,
  cv_pdf_name VARCHAR(255) NULL,
  cv_pdf_data LONGTEXT NULL,
  bi_pdf_name VARCHAR(255) NULL,
  bi_pdf_data LONGTEXT NULL,
  diploma_pdf_name VARCHAR(255) NULL,
  diploma_pdf_data LONGTEXT NULL,
  last_seen_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS jobs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(190) NOT NULL,
  department VARCHAR(190) NOT NULL,
  description TEXT NOT NULL,
  requirements_json TEXT NULL,
  status ENUM('OPEN','PAUSED','ARCHIVED') NOT NULL DEFAULT 'OPEN',
  deadline DATE NULL,
  test_id VARCHAR(64) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS applications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  job_id BIGINT UNSIGNED NOT NULL,
  candidate_id BIGINT UNSIGNED NOT NULL,
  status ENUM('PENDING_CV','DOCUMENTS_APPROVED','DOCUMENTS_REJECTED','PENDING_TEST','TEST_IN_PROGRESS','PENDING_REVIEW','APPROVED_FOR_INTERVIEW','INTERVIEWED','REJECTED','HIRED') NOT NULL DEFAULT 'PENDING_CV',
  cv_url LONGTEXT NOT NULL,
  test_score INT NULL,
  test_completed_at DATETIME NULL,
  interview_date DATETIME NULL,
  feedback TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_candidate_per_job (job_id, candidate_id),
  CONSTRAINT fk_application_job FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE,
  CONSTRAINT fk_application_candidate FOREIGN KEY (candidate_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS application_documents (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  application_id BIGINT UNSIGNED NOT NULL,
  document_type ENUM('CV','BI','DIPLOMA','OTHER') NOT NULL,
  file_name VARCHAR(255) NULL,
  file_data LONGTEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_application_documents_application (application_id),
  UNIQUE KEY uniq_application_document_type (application_id, document_type),
  CONSTRAINT fk_application_documents_application FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_user_id BIGINT UNSIGNED NULL,
  actor_email VARCHAR(190) NULL,
  action VARCHAR(80) NOT NULL,
  entity_type VARCHAR(80) NOT NULL,
  entity_id VARCHAR(80) NULL,
  details_json TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_created_at (created_at),
  KEY idx_audit_action (action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS communication_messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sender_public_id VARCHAR(64) NOT NULL,
  recipient_public_id VARCHAR(64) NOT NULL,
  message_text TEXT NOT NULL,
  status ENUM('sent','delivered','read') NOT NULL DEFAULT 'sent',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_comm_sender (sender_public_id),
  KEY idx_comm_recipient (recipient_public_id),
  KEY idx_comm_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS online_tests (
  id VARCHAR(64) PRIMARY KEY,
  title VARCHAR(190) NOT NULL,
  time_limit_minutes INT NOT NULL,
  min_pass_score INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS online_test_questions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  test_id VARCHAR(64) NOT NULL,
  public_id VARCHAR(64) NOT NULL,
  question_order INT NOT NULL DEFAULT 0,
  question_text TEXT NOT NULL,
  question_type ENUM('MULTIPLE_CHOICE','TRUE_FALSE','DISCURSIVE') NOT NULL DEFAULT 'TRUE_FALSE',
  options_json TEXT NULL,
  correct_answer VARCHAR(255) NULL,
  points INT NOT NULL DEFAULT 10,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_test_questions_test (test_id),
  FOREIGN KEY (test_id) REFERENCES online_tests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
