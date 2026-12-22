-- Machinga Census database. Import this in phpMyAdmin (or it runs automatically in Docker).
CREATE DATABASE IF NOT EXISTS machinga_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE machinga_db;

CREATE TABLE IF NOT EXISTS traders (
    id                 INT AUTO_INCREMENT PRIMARY KEY,        -- server row number
    uuid               VARCHAR(36)   NOT NULL UNIQUE,         -- same id as on the phone (stops duplicates)
    full_name          VARCHAR(100)  NOT NULL,
    phone              VARCHAR(10)   NOT NULL,
    gender             VARCHAR(10)   NOT NULL,
    business_type      VARCHAR(30)   NOT NULL,
    market_area        VARCHAR(30)   NOT NULL,
    daily_capital      DECIMAL(14,2) NOT NULL,
    registration_date  BIGINT        NOT NULL,                -- millis, like on the phone
    photo_file         VARCHAR(255)  NULL,                    -- file name inside /uploads
    latitude           DECIMAL(10,7) NOT NULL,
    longitude          DECIMAL(10,7) NOT NULL,
    created_at         BIGINT        NOT NULL,                -- millis, set on the phone
    updated_at         BIGINT        NOT NULL,                -- millis, set on the phone
    officer_id         INT           NULL,                    -- users.id of the officer who registered the trader
    server_received_at TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_officer (officer_id),
    INDEX idx_market_area (market_area),
    INDEX idx_full_name (full_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Login tables. After importing, run: php tools/setup.php  (creates the first field officer)
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    phone VARCHAR(10) NOT NULL UNIQUE,
    zone VARCHAR(50) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('officer','supervisor') NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_tokens (
    token_hash CHAR(64) PRIMARY KEY,
    user_id INT NOT NULL,
    last_used TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
    phone VARCHAR(10) PRIMARY KEY,
    fails INT NOT NULL,
    last_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
