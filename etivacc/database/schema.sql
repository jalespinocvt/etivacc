-- EtiVacc database schema (MySQL 8.0+ / MariaDB 10.5+).
CREATE DATABASE IF NOT EXISTS etivacc CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE etivacc;

CREATE TABLE IF NOT EXISTS users (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 username VARCHAR(80) NOT NULL UNIQUE,
 full_name VARCHAR(160) NOT NULL,
 role ENUM('ADMIN','BHW') NOT NULL DEFAULT 'BHW',
 password_hash VARCHAR(255) NOT NULL,
 active TINYINT(1) NOT NULL DEFAULT 1,
 failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 locked_until DATETIME NULL,
 last_login DATETIME NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS vaccines (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(30) NOT NULL UNIQUE,
 name VARCHAR(160) NOT NULL,
 diseases_covered VARCHAR(500) NOT NULL,
 presentation VARCHAR(160) NULL,
 doses_per_vial SMALLINT UNSIGNED NULL,
 minimum_stock INT UNSIGNED NOT NULL DEFAULT 50,
 alert_days SMALLINT UNSIGNED NOT NULL DEFAULT 30,
 active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS batches (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 vaccine_id BIGINT UNSIGNED NOT NULL,
 batch_number VARCHAR(80) NOT NULL,
 manufacturing_date DATE NULL,
 received_date DATE NOT NULL,
 expiration_date DATE NOT NULL,
 quantity_received INT UNSIGNED NOT NULL,
 remaining_doses INT NOT NULL,
 source VARCHAR(180) NULL,
 remarks TEXT NULL,
 status ENUM('active','inactive') NOT NULL DEFAULT 'active',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_batches_vaccine FOREIGN KEY (vaccine_id) REFERENCES vaccines(id),
 CONSTRAINT uq_vaccine_batch UNIQUE (vaccine_id,batch_number),
 CONSTRAINT chk_batch_qty CHECK (quantity_received > 0 AND remaining_doses >= 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS transactions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 type ENUM('stock_in','stock_out','wastage','adjustment') NOT NULL,
 vaccine_id BIGINT UNSIGNED NOT NULL,
 batch_id BIGINT UNSIGNED NULL,
 quantity INT NOT NULL,
 transaction_date DATE NOT NULL,
 reason VARCHAR(500) NULL,
 reference_no VARCHAR(100) NULL,
 user_id BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_tx_vaccine FOREIGN KEY (vaccine_id) REFERENCES vaccines(id),
 CONSTRAINT fk_tx_batch FOREIGN KEY (batch_id) REFERENCES batches(id),
 CONSTRAINT fk_tx_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NULL,
 username VARCHAR(80) NOT NULL,
 action VARCHAR(80) NOT NULL,
 entity VARCHAR(80) NOT NULL,
 entity_id BIGINT UNSIGNED NULL,
 details TEXT NULL,
 ip_address VARCHAR(45) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Inventory transaction and audit history are intentionally append-only.
DELIMITER //
DROP TRIGGER IF EXISTS prevent_transaction_update//
DROP TRIGGER IF EXISTS prevent_transaction_delete//
DROP TRIGGER IF EXISTS prevent_audit_update//
DROP TRIGGER IF EXISTS prevent_audit_delete//
CREATE TRIGGER prevent_transaction_update BEFORE UPDATE ON transactions FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Transaction ledger entries cannot be edited'; END//
CREATE TRIGGER prevent_transaction_delete BEFORE DELETE ON transactions FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Transaction ledger entries cannot be deleted'; END//
CREATE TRIGGER prevent_audit_update BEFORE UPDATE ON audit_logs FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Audit records cannot be edited'; END//
CREATE TRIGGER prevent_audit_delete BEFORE DELETE ON audit_logs FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Audit records cannot be deleted'; END//
DELIMITER ;
