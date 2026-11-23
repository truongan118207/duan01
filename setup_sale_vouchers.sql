-- Dữ liệu mẫu bảng sales và vouchers chuẩn UTF-8 đầy đủ dấu tiếng Việt
SET NAMES utf8mb4;

USE shop_quan_ao;

DELETE FROM sales;
DELETE FROM vouchers;

INSERT INTO `sales` (`name`, `start_at`, `end_at`) VALUES
('⚡ KHUNG GIỜ VÀNG SĂN SALE', NOW(), DATE_ADD(NOW(), INTERVAL 30 DAY));

INSERT INTO `vouchers` (`code`, `label`, `discount_percent`, `discount_amount`, `start_date`, `end_date`) VALUES
('NIGHTSALE', 'Giảm 40.000đ', 0,  40000, NOW(), DATE_ADD(NOW(), INTERVAL 30 DAY)),
('SALE1111',  'Giảm 30%',     30, 0,     NOW(), DATE_ADD(NOW(), INTERVAL 30 DAY)),
('VIP50K',    'Giảm 50.000đ', 0,  50000, NOW(), DATE_ADD(NOW(), INTERVAL 30 DAY)),
('FREESHIP',  'Giảm 25.000đ', 0,  25000, NOW(), DATE_ADD(NOW(), INTERVAL 30 DAY));
