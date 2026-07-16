-- Baseline migration: ฟีเจอร์ที่เพิ่มหลัง schema v1 (location, restaurant, SaaS)
-- เขียนแบบ idempotent (IF NOT EXISTS) — รันบน DB เดิมที่มีอยู่แล้วได้ปลอดภัย

-- ตำแหน่งล่าสุด (แนะนำร้าน) + ร้านที่กิน
ALTER TABLE users ADD COLUMN IF NOT EXISTS last_lat DECIMAL(10,7) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS last_lng DECIMAL(10,7) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS location_updated_at DATETIME NULL;
ALTER TABLE meal_logs ADD COLUMN IF NOT EXISTS restaurant_name VARCHAR(255) NULL;

-- ประเภทอาหาร (สุ่มเฉพาะ main)
ALTER TABLE menu_master ADD COLUMN IF NOT EXISTS food_type VARCHAR(20) NOT NULL DEFAULT 'main';

-- SaaS: แพ็กเกจ + คอลัมน์แผนของผู้ใช้
ALTER TABLE users ADD COLUMN IF NOT EXISTS plan_code VARCHAR(20) NOT NULL DEFAULT 'free';
ALTER TABLE users ADD COLUMN IF NOT EXISTS plan_expires_at DATETIME NULL;

CREATE TABLE IF NOT EXISTS plans (
    code VARCHAR(20) NOT NULL PRIMARY KEY,
    name VARCHAR(50) NOT NULL,
    price_month INT NOT NULL DEFAULT 0,
    limits JSON NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO plans (code,name,price_month,limits,sort_order) VALUES
  ('free','ฟรี',0, JSON_OBJECT('chef',3,'image',3,'places',5,'history',30,'stats_days',7), 1),
  ('pro','โปร',99, JSON_OBJECT(), 2)
ON DUPLICATE KEY UPDATE name=VALUES(name);

CREATE TABLE IF NOT EXISTS usage_counters (
    user_id BIGINT UNSIGNED NOT NULL,
    feature VARCHAR(30) NOT NULL,
    yday DATE NOT NULL,
    cnt INT NOT NULL DEFAULT 0,
    PRIMARY KEY (user_id, feature, yday),
    KEY idx_yday (yday)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subscriptions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    plan_code VARCHAR(20) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    started_at DATETIME NULL,
    expires_at DATETIME NULL,
    amount INT NOT NULL DEFAULT 0,
    method VARCHAR(30) NULL,
    ref VARCHAR(100) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_sub_user (user_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS places_cache (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    cache_key VARCHAR(64) NOT NULL,
    menu_name VARCHAR(150) NULL,
    lat DECIMAL(10,7) NULL,
    lng DECIMAL(10,7) NULL,
    payload MEDIUMTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cache_key (cache_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
