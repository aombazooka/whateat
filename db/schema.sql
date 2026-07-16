-- =====================================================================
--  WhatEat – Personal Food Assistant
--  Database schema (MariaDB / MySQL 8)
--  วิธีใช้:  เปิด phpMyAdmin > Import ไฟล์นี้  หรือรันผ่าน CLI:
--           mysql -u root < db/schema.sql
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `whateat`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `whateat`;

-- สำคัญ: บังคับ charset ของ connection เป็น utf8mb4 ก่อน INSERT ภาษาไทย
-- (กันปัญหา mojibake เวลา import ผ่าน mysql CLI บน Windows)
SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
--  users : ผู้ใช้จากทุกแพลตฟอร์ม (LINE / Telegram)
--  เก็บแบบ platform + platform_user_id เพื่อรองรับหลายช่องทางพร้อมกัน
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `platform`         ENUM('line','telegram','web') NOT NULL,
    `platform_user_id` VARCHAR(128) NOT NULL,   -- web: ใช้เป็น username
    `display_name`     VARCHAR(255) NULL,
    `password_hash`    VARCHAR(255) NULL,        -- เฉพาะผู้ใช้เว็บ (platform='web')
    `plan_code`        VARCHAR(20) NOT NULL DEFAULT 'free',  -- แพ็กเกจ SaaS: free/pro
    `plan_expires_at`  DATETIME NULL,            -- null = ไม่หมดอายุ (free)
    `last_lat`         DECIMAL(10,7) NULL,       -- พิกัดล่าสุด (แคชไว้แนะนำร้าน)
    `last_lng`         DECIMAL(10,7) NULL,
    `location_updated_at` DATETIME NULL,
    `created_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_platform_user` (`platform`, `platform_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  menu_master : คลังเมนูกลาง (ใช้สำหรับสุ่มแนะนำ)
--  เมนูถูกเติมอัตโนมัติเมื่อผู้ใช้บันทึกเมนูใหม่ที่ยังไม่เคยมี
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `menu_master` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name`       VARCHAR(150) NOT NULL,
    `food_type`  VARCHAR(20) NOT NULL DEFAULT 'main',  -- ประเภท: main/drink/dessert/snack/other (สุ่มเฉพาะ main)
    `category`   VARCHAR(50) NULL,          -- หมวดย่อย เช่น ข้าว / เส้น / ต้ม / ผัด
    `tags`       VARCHAR(255) NULL,         -- คั่นด้วย comma เช่น "เผ็ด,ต้ม,ไก่"
    `image_url`  VARCHAR(512) NULL,
    `is_active`  TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_menu_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  meal_logs : ประวัติการกิน (หัวใจของระบบ)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `meal_logs` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`    BIGINT UNSIGNED NOT NULL,
    `menu_id`    INT UNSIGNED NULL,         -- อ้างอิง menu_master (ถ้าจับคู่ได้)
    `menu_name`  VARCHAR(150) NOT NULL,     -- เก็บชื่อดิบไว้เสมอ กันกรณีแก้ menu_master
    `restaurant_name` VARCHAR(255) NULL,    -- ร้านที่กิน (ถ้าเลือกจากที่ระบบแนะนำ)
    `meal_type`  ENUM('breakfast','lunch','dinner','snack') NOT NULL DEFAULT 'lunch',
    `source`     ENUM('text','image') NOT NULL DEFAULT 'text',
    `image_url`  VARCHAR(512) NULL,
    `note`       VARCHAR(255) NULL,
    `logged_at`  DATETIME NOT NULL,         -- เวลาที่ "กิน" (อาจต่างจากเวลาบันทึก)
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_user_time` (`user_id`, `logged_at`),
    KEY `idx_menu` (`menu_id`),
    CONSTRAINT `fk_meal_user` FOREIGN KEY (`user_id`)
        REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_meal_menu` FOREIGN KEY (`menu_id`)
        REFERENCES `menu_master` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  places_cache : แคชผลค้นหาร้านจาก Google Places (ลดค่า API)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `places_cache` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `cache_key`  VARCHAR(64) NOT NULL,       -- hash(เมนู + พิกัดปัดเศษ)
    `menu_name`  VARCHAR(150) NULL,
    `lat`        DECIMAL(10,7) NULL,
    `lng`        DECIMAL(10,7) NULL,
    `payload`    MEDIUMTEXT NULL,            -- JSON ผลร้าน Top N
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_cache_key` (`cache_key`),
    KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  message_logs : บันทึกบทสนทนา (ผู้ใช้พิมพ์อะไร / บอทตอบอะไร)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `message_logs` (
    `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`          BIGINT UNSIGNED NULL,
    `platform`         ENUM('line','telegram') NULL,
    `platform_user_id` VARCHAR(128) NULL,
    `intent`           VARCHAR(32) NULL,     -- log / random / stats / chef / image / help
    `text_in`          TEXT NULL,            -- ข้อความ/คำสั่งที่ผู้ใช้ส่งมา
    `text_out`         MEDIUMTEXT NULL,      -- ข้อความที่บอทตอบกลับ
    `created_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_msg_user` (`user_id`),
    KEY `idx_msg_created` (`created_at`),
    KEY `idx_msg_intent` (`intent`),
    CONSTRAINT `fk_msg_user` FOREIGN KEY (`user_id`)
        REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  SaaS: plans / usage_counters / subscriptions
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `plans` (
    `code`        VARCHAR(20) NOT NULL,
    `name`        VARCHAR(50) NOT NULL,
    `price_month` INT NOT NULL DEFAULT 0,
    `limits`      JSON NULL,                  -- {"chef":3,"image":3,"places":5,"history":30,"stats_days":7} (null/ไม่มี = ไม่จำกัด)
    `is_active`   TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order`  INT NOT NULL DEFAULT 0,
    PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `plans` (`code`,`name`,`price_month`,`limits`,`sort_order`) VALUES
  ('free','ฟรี',0, JSON_OBJECT('chef',3,'image',3,'places',5,'history',30,'stats_days',7), 1),
  ('pro','โปร',99, JSON_OBJECT(), 2)
ON DUPLICATE KEY UPDATE `name`=VALUES(`name`);

CREATE TABLE IF NOT EXISTS `usage_counters` (
    `user_id` BIGINT UNSIGNED NOT NULL,
    `feature` VARCHAR(30) NOT NULL,
    `yday`    DATE NOT NULL,
    `cnt`     INT NOT NULL DEFAULT 0,
    PRIMARY KEY (`user_id`, `feature`, `yday`),
    KEY `idx_yday` (`yday`),
    CONSTRAINT `fk_usage_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `subscriptions` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`    BIGINT UNSIGNED NOT NULL,
    `plan_code`  VARCHAR(20) NOT NULL,
    `status`     VARCHAR(20) NOT NULL DEFAULT 'pending',  -- pending/active/expired/cancelled
    `started_at` DATETIME NULL,
    `expires_at` DATETIME NULL,
    `amount`     INT NOT NULL DEFAULT 0,
    `method`     VARCHAR(30) NULL,           -- manual/promptpay/stripe
    `ref`        VARCHAR(100) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_sub_user` (`user_id`, `status`),
    CONSTRAINT `fk_sub_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  login_attempts : เก็บความพยายาม login (กัน brute-force ราย IP)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scope`      VARCHAR(10) NOT NULL,        -- admin | web
    `ip`         VARCHAR(45) NOT NULL,
    `username`   VARCHAR(64) NULL,
    `success`    TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_throttle` (`scope`, `ip`, `success`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  ข้อมูลตัวอย่าง (seed) – ลบออกได้ถ้าไม่ต้องการ
-- ---------------------------------------------------------------------
INSERT INTO `menu_master` (`name`, `food_type`, `category`, `tags`) VALUES
    ('ข้าวกะเพราไก่ไข่ดาว', 'main', 'ข้าว', 'เผ็ด,ไก่,จานด่วน'),
    ('ก๋วยเตี๋ยวต้มยำหมู',   'main', 'เส้น', 'เผ็ด,เปรี้ยว,หมู'),
    ('ข้าวมันไก่',           'main', 'ข้าว', 'ไก่,ไม่เผ็ด'),
    ('ส้มตำไทย',             'main', 'ของทานเล่น', 'เผ็ด,เปรี้ยว'),
    ('ผัดไทยกุ้งสด',         'main', 'เส้น', 'กุ้ง,ไม่เผ็ด'),
    ('ข้าวหมูกรอบ',          'main', 'ข้าว', 'หมู,ทอด'),
    ('แกงเขียวหวานไก่',      'main', 'ข้าว', 'เผ็ด,กะทิ,ไก่'),
    ('ข้าวผัดปู',            'main', 'ข้าว', 'ปู,ไม่เผ็ด'),
    ('สุกี้น้ำรวมมิตร',       'main', 'เส้น', 'ต้ม,ไม่เผ็ด'),
    ('ข้าวขาหมู',            'main', 'ข้าว', 'หมู,ตุ๋น')
ON DUPLICATE KEY UPDATE `name` = `name`;
