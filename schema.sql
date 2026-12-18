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
    server_received_at TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_market_area (market_area),
    INDEX idx_full_name (full_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
