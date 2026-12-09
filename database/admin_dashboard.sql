CREATE DATABASE IF NOT EXISTS `shop_quan_ao`
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `shop_quan_ao`;
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `products` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(255) NOT NULL,
    `price` DECIMAL(12,2) NOT NULL DEFAULT 0,
    `description` TEXT NULL,
    `image` VARCHAR(500) NOT NULL,
    `stock` INT NOT NULL DEFAULT 50,
    `sizes` VARCHAR(100) NULL DEFAULT 'S, M, L, XL',
    `colors` VARCHAR(100) NULL DEFAULT 'Đen, Trắng',
    `category` VARCHAR(100) NULL DEFAULT 'Áo Sơ Mi',
    `is_hot` TINYINT(1) NULL DEFAULT 0,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `orders` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `fullname` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `address` TEXT NOT NULL,
    `payment_method` VARCHAR(100) NULL DEFAULT 'COD',
    `shipping_fee` DECIMAL(10,2) NULL DEFAULT 0,
    `total_amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
    `coupon_code` VARCHAR(50) NULL DEFAULT NULL,
    `discount_amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
    `status` VARCHAR(50) NULL DEFAULT 'Chờ xác nhận',
    `created_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_orders_status` (`status`),
    KEY `idx_orders_phone` (`phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `order_details` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `order_id` INT NOT NULL,
    `product_id` INT NULL DEFAULT NULL,
    `variant_id` INT NULL DEFAULT NULL,
    `product_name` VARCHAR(255) NOT NULL,
    `price` DECIMAL(12,2) NOT NULL,
    `quantity` INT NOT NULL DEFAULT 1,
    `size` VARCHAR(50) NULL DEFAULT 'M',
    `color` VARCHAR(50) NULL DEFAULT 'Mặc định',
    `subtotal` DECIMAL(12,2) NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_order_details_order` (`order_id`),
    KEY `idx_order_details_product` (`product_id`),
    KEY `idx_order_details_variant` (`variant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_variants` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `product_id` INT NOT NULL,
    `size` VARCHAR(50) NOT NULL,
    `color` VARCHAR(100) NOT NULL,
    `stock` INT NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_product_variant` (`product_id`, `size`, `color`),
    KEY `idx_variant_stock` (`stock`),
    CONSTRAINT `fk_variant_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `consultations` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `code` VARCHAR(32) NULL,
    `user_id` INT NULL DEFAULT NULL,
    `fullname` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `customer_name` VARCHAR(100) NULL,
    `guest_contact` VARCHAR(50) NULL,
    `height` VARCHAR(50) NULL,
    `weight` VARCHAR(50) NULL,
    `color` VARCHAR(100) NULL,
    `product_name` VARCHAR(255) NULL,
    `message` TEXT NULL,
    `style_tag` VARCHAR(100) NULL,
    `budget_range` VARCHAR(100) NULL,
    `status` VARCHAR(30) NOT NULL DEFAULT 'pending',
    `last_customer_ping` DATETIME NULL DEFAULT NULL,
    `last_admin_ping` DATETIME NULL DEFAULT NULL,
    `admin_note` TEXT NULL,
    `reply_message` TEXT NULL,
    `reply_updated_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_consultation_code` (`code`),
    KEY `idx_consultation_status_created` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `consultations`
    ADD COLUMN IF NOT EXISTS `code` VARCHAR(32) NULL,
    ADD COLUMN IF NOT EXISTS `user_id` INT NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `product_name` VARCHAR(255) NULL AFTER `color`,
    ADD COLUMN IF NOT EXISTS `customer_name` VARCHAR(100) NULL,
    ADD COLUMN IF NOT EXISTS `guest_contact` VARCHAR(50) NULL,
    ADD COLUMN IF NOT EXISTS `style_tag` VARCHAR(100) NULL,
    ADD COLUMN IF NOT EXISTS `budget_range` VARCHAR(100) NULL,
    ADD COLUMN IF NOT EXISTS `status` VARCHAR(30) NOT NULL DEFAULT 'pending',
    ADD COLUMN IF NOT EXISTS `last_customer_ping` DATETIME NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `last_admin_ping` DATETIME NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `admin_note` TEXT NULL,
    ADD COLUMN IF NOT EXISTS `reply_message` TEXT NULL,
    ADD COLUMN IF NOT EXISTS `reply_updated_at` DATETIME NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `updated_at` DATETIME NULL DEFAULT NULL;

ALTER TABLE `consultations` ENGINE=InnoDB;

UPDATE `consultations`
SET
    `customer_name` = COALESCE(NULLIF(`customer_name`, ''), `fullname`),
    `guest_contact` = COALESCE(NULLIF(`guest_contact`, ''), `phone`),
    `code` = COALESCE(NULLIF(`code`, ''), CONCAT('TV-', LPAD(`id`, 8, '0'))),
    `updated_at` = COALESCE(`updated_at`, `created_at`),
    `status` = CASE
        WHEN `status` = 'Chờ tư vấn' THEN 'pending'
        WHEN `status` = 'Đã xử lý' THEN 'closed'
        ELSE `status`
    END;

ALTER TABLE `consultations`
    MODIFY `code` VARCHAR(32) NOT NULL,
    MODIFY `status` VARCHAR(30) NOT NULL DEFAULT 'pending',
    MODIFY `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

SET @consultation_code_index_exists = (
    SELECT COUNT(*) FROM `information_schema`.`statistics`
    WHERE `table_schema` = DATABASE()
      AND `table_name` = 'consultations'
      AND `index_name` = 'uq_consultation_code'
);
SET @consultation_code_index_sql = IF(
    @consultation_code_index_exists = 0,
    'ALTER TABLE `consultations` ADD UNIQUE KEY `uq_consultation_code` (`code`)',
    'SELECT 1'
);
PREPARE consultation_code_index_stmt FROM @consultation_code_index_sql;
EXECUTE consultation_code_index_stmt;
DEALLOCATE PREPARE consultation_code_index_stmt;

CREATE TABLE IF NOT EXISTS `consultation_messages` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `consultation_id` INT NOT NULL,
    `sender_type` ENUM('customer', 'shop') NOT NULL,
    `message_text` TEXT NOT NULL,
    `is_auto` TINYINT(1) NOT NULL DEFAULT 0,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_consultation_messages_thread_id` (`consultation_id`, `id`),
    KEY `idx_consultation_messages_unread` (`consultation_id`, `sender_type`, `is_read`),
    CONSTRAINT `fk_consultation_messages_thread` FOREIGN KEY (`consultation_id`) REFERENCES `consultations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @consultation_message_index_exists = (
    SELECT COUNT(*) FROM `information_schema`.`statistics`
    WHERE `table_schema` = DATABASE()
      AND `table_name` = 'consultation_messages'
      AND `index_name` = 'idx_consultation_messages_thread_id'
);
SET @consultation_message_index_sql = IF(
    @consultation_message_index_exists = 0,
    'ALTER TABLE `consultation_messages` ADD KEY `idx_consultation_messages_thread_id` (`consultation_id`, `id`)',
    'SELECT 1'
);
PREPARE consultation_message_index_stmt FROM @consultation_message_index_sql;
EXECUTE consultation_message_index_stmt;
DEALLOCATE PREPARE consultation_message_index_stmt;

CREATE TABLE IF NOT EXISTS `consultation_products` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `message_id` INT NOT NULL,
    `product_id` INT NOT NULL,
    `suggested_size` VARCHAR(50) NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_consultation_message_product` (`message_id`, `product_id`),
    KEY `idx_consultation_products_product` (`product_id`),
    CONSTRAINT `fk_consultation_products_message` FOREIGN KEY (`message_id`) REFERENCES `consultation_messages` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_consultation_products_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `consultation_messages`
    (`consultation_id`, `sender_type`, `message_text`, `is_auto`, `is_read`, `created_at`)
SELECT c.`id`, 'customer',
    CONCAT(
        'Yêu cầu tư vấn trước đây', CHAR(10),
        'Họ tên: ', COALESCE(c.`customer_name`, c.`fullname`, ''), CHAR(10),
        'SĐT/Zalo: ', COALESCE(c.`guest_contact`, c.`phone`, ''), CHAR(10),
        'Chiều cao: ', COALESCE(NULLIF(c.`height`, ''), 'Chưa cung cấp'), CHAR(10),
        'Cân nặng: ', COALESCE(NULLIF(c.`weight`, ''), 'Chưa cung cấp'), CHAR(10),
        'Phong cách: ', COALESCE(NULLIF(c.`style_tag`, ''), 'Chưa cung cấp'), CHAR(10),
        'Ngân sách: ', COALESCE(NULLIF(c.`budget_range`, ''), 'Chưa cung cấp'),
        IF(COALESCE(c.`color`, '') <> '', CONCAT(CHAR(10), 'Màu sắc: ', c.`color`), ''),
        IF(COALESCE(c.`product_name`, '') <> '', CONCAT(CHAR(10), 'Sản phẩm: ', c.`product_name`), ''),
        IF(COALESCE(c.`message`, '') <> '', CONCAT(CHAR(10), 'Nội dung: ', c.`message`), '')
    ),
    0, 1, COALESCE(c.`created_at`, NOW())
FROM `consultations` c
WHERE NOT EXISTS (
    SELECT 1 FROM `consultation_messages` m
    WHERE m.`consultation_id` = c.`id` AND m.`sender_type` = 'customer'
);

INSERT INTO `consultation_messages`
    (`consultation_id`, `sender_type`, `message_text`, `is_auto`, `is_read`, `created_at`)
SELECT c.`id`, 'shop', c.`reply_message`, 0, 1,
    COALESCE(c.`reply_updated_at`, c.`updated_at`, c.`created_at`, NOW())
FROM `consultations` c
WHERE COALESCE(c.`reply_message`, '') <> ''
  AND NOT EXISTS (
    SELECT 1 FROM `consultation_messages` m
    WHERE m.`consultation_id` = c.`id`
      AND m.`sender_type` = 'shop'
      AND m.`message_text` = c.`reply_message`
);

CREATE TABLE IF NOT EXISTS `coupons` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `code` VARCHAR(50) NOT NULL,
    `type` ENUM('percent', 'fixed') NOT NULL DEFAULT 'percent',
    `value` DECIMAL(10,2) NOT NULL,
    `min_order` DECIMAL(10,2) NOT NULL DEFAULT 0,
    `description` VARCHAR(255) NULL,
    `start_hour` INT NULL DEFAULT NULL,
    `end_hour` INT NULL DEFAULT NULL,
    `valid_date` DATE NULL DEFAULT NULL,
    `is_flash_sale` TINYINT(1) NOT NULL DEFAULT 0,
    `usage_limit` INT NULL DEFAULT NULL,
    `used_count` INT NOT NULL DEFAULT 0,
    `expires_at` DATE NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_coupon_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `coupons`
    ADD COLUMN IF NOT EXISTS `usage_limit` INT NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `used_count` INT NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS `expires_at` DATE NULL DEFAULT NULL;

CREATE TABLE IF NOT EXISTS `settings` (
    `setting_key` VARCHAR(100) NOT NULL,
    `setting_value` TEXT NOT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `order_details`
    ADD COLUMN IF NOT EXISTS `product_id` INT NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `variant_id` INT NULL DEFAULT NULL;

ALTER TABLE `orders`
    ADD COLUMN IF NOT EXISTS `status` VARCHAR(50) NULL DEFAULT 'Chờ xác nhận',
    ADD COLUMN IF NOT EXISTS `coupon_code` VARCHAR(50) NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `discount_amount` DECIMAL(12,2) NOT NULL DEFAULT 0;

INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`) VALUES
    ('shipping_fee', '20000'),
    ('free_shipping_threshold', '500000');

INSERT INTO `consultations` (`fullname`, `phone`, `height`, `weight`, `product_name`, `message`, `status`)
SELECT 'Khách hàng mẫu', '0900000000', '172 cm', '68 kg', 'Áo Sơ Mi Nam Oxford Trắng', 'Tư vấn giúp tôi chọn size phù hợp.', 'Chờ tư vấn'
WHERE NOT EXISTS (
    SELECT 1 FROM `consultations` WHERE `phone` = '0900000000' AND `message` = 'Tư vấn giúp tôi chọn size phù hợp.'
);

INSERT IGNORE INTO `coupons`
    (`code`, `type`, `value`, `min_order`, `description`, `usage_limit`, `used_count`, `expires_at`)
VALUES
    ('CHAOBAN', 'percent', 10, 200000, 'Giảm 10% cho đơn hàng từ 200.000đ', 100, 0, NULL),
    ('GIAM50K', 'fixed', 50000, 500000, 'Giảm 50.000đ cho đơn từ 500.000đ', 50, 0, '2027-12-31');
