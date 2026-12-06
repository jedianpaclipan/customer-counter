-- For a fresh installation. Existing installations can keep their tables.
CREATE DATABASE IF NOT EXISTS customer_counter CHARACTER SET utf8mb4;
USE customer_counter;
CREATE TABLE IF NOT EXISTS users (
 user_id INT AUTO_INCREMENT PRIMARY KEY, full_name VARCHAR(150) NOT NULL,
 username VARCHAR(80) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL,
 role ENUM('admin','staff') NOT NULL, status ENUM('active','inactive') NOT NULL DEFAULT 'active',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS devices (
 device_id INT AUTO_INCREMENT PRIMARY KEY, device_name VARCHAR(150) NOT NULL,
 reported_mode VARCHAR(12) NULL, mode_seen DATETIME NULL, exit_until DATETIME NULL,
 motion_token VARCHAR(24) NULL, motion_seen DATETIME NULL,
 api_key VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 last_sync DATETIME NULL, alarm_armed TINYINT NOT NULL DEFAULT 0,
 status ENUM('offline','online') NOT NULL DEFAULT 'offline'
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS traffic_records (
 record_id BIGINT AUTO_INCREMENT PRIMARY KEY, device_id INT NOT NULL,
 event_type ENUM('ENTRY','EXIT') NOT NULL, sensor_sequence VARCHAR(12) NOT NULL,
 recorded_at DATETIME NOT NULL, INDEX(recorded_at),
 FOREIGN KEY(device_id) REFERENCES devices(device_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS alarm_events (
 alarm_id BIGINT AUTO_INCREMENT PRIMARY KEY, device_id INT NOT NULL,
 event_type ENUM('ARMED','DISARMED','TRIGGERED') NOT NULL, user_id INT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX(device_id,created_at),
 FOREIGN KEY(device_id) REFERENCES devices(device_id), FOREIGN KEY(user_id) REFERENCES users(user_id)
) ENGINE=InnoDB;
