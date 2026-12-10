-- QUADRO HUB database, version 2 (MySQL / MariaDB, XAMPP)
-- FRESH INSTALL. Import in phpMyAdmin or: mysql -u root < database/schema/washhub_db.sql
-- WARNING: this file drops and recreates every table. To upgrade an existing database
-- WITHOUT losing data, do not import this file: just open the website (the app upgrades itself)
-- Existing installations are upgraded automatically when the application is opened.

CREATE DATABASE IF NOT EXISTS washhub_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE washhub_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `activity_logs`;
DROP TABLE IF EXISTS `customers`;
DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `remittances`;
DROP TABLE IF EXISTS `service_prices`;
DROP TABLE IF EXISTS `services`;
DROP TABLE IF EXISTS `settings`;
DROP TABLE IF EXISTS `transaction_items`;
DROP TABLE IF EXISTS `transaction_vehicles`;
DROP TABLE IF EXISTS `transactions`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `vehicle_releases`;
DROP TABLE IF EXISTS `vehicles`;

/*M!999999\- enable the sandbox mode */ 
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `activity_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(60) NOT NULL,
  `entity_type` varchar(30) DEFAULT NULL,
  `entity_id` int(11) DEFAULT NULL,
  `details` varchar(255) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `previous_values` text DEFAULT NULL,
  `new_values` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_log_user` (`user_id`),
  KEY `idx_created` (`created_at`),
  KEY `idx_log_entity` (`entity_type`,`entity_id`),
  KEY `idx_log_action` (`action`),
  CONSTRAINT `fk_log_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `customers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `full_name` varchar(100) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_customers_phone` (`phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `receipt_no` varchar(25) NOT NULL,
  `transaction_id` int(11) NOT NULL,
  `method` enum('cash','ewallet') NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `tendered` decimal(10,2) NOT NULL,
  `change_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `reference_no` varchar(40) NOT NULL DEFAULT '',
  `status` enum('verified','rejected') NOT NULL DEFAULT 'verified',
  `paid_at` datetime NOT NULL DEFAULT current_timestamp(),
  `cashier_id` int(11) DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `idem_key` varchar(40) DEFAULT NULL,
  `ref_unique` varchar(60) DEFAULT NULL,
  `remittance_id` int(11) DEFAULT NULL,
  `remarks` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pay_receipt` (`receipt_no`),
  UNIQUE KEY `uq_pay_idem` (`idem_key`),
  UNIQUE KEY `uq_pay_ref` (`ref_unique`),
  KEY `idx_pay_status_paid` (`status`,`paid_at`),
  KEY `idx_pay_reference` (`reference_no`),
  KEY `idx_pay_txn` (`transaction_id`),
  KEY `idx_pay_cashier` (`cashier_id`,`paid_at`),
  KEY `idx_pay_remit` (`remittance_id`),
  CONSTRAINT `fk_pay_cashier` FOREIGN KEY (`cashier_id`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_pay_remit` FOREIGN KEY (`remittance_id`) REFERENCES `remittances` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_pay_txn` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `remittances` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `remittance_no` varchar(25) NOT NULL,
  `cashier_id` int(11) NOT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `expected_amount` decimal(10,2) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `status` enum('pending','submitted','verified','rejected') NOT NULL DEFAULT 'pending',
  `remarks` varchar(255) DEFAULT NULL,
  `admin_remarks` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `submitted_at` datetime DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_remit_no` (`remittance_no`),
  KEY `idx_remit_status` (`status`,`submitted_at`),
  KEY `idx_remit_cashier` (`cashier_id`),
  KEY `fk_remit_admin` (`admin_id`),
  CONSTRAINT `fk_remit_admin` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_remit_cashier` FOREIGN KEY (`cashier_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `service_prices` (
  `service_id` int(11) NOT NULL,
  `pricing_key` varchar(30) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  PRIMARY KEY (`service_id`,`pricing_key`),
  CONSTRAINT `fk_sp_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `services` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `service_key` varchar(40) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` varchar(255) NOT NULL DEFAULT '',
  `icon` varchar(10) NOT NULL DEFAULT '',
  `price` decimal(10,2) NOT NULL,
  `pricing_mode` enum('fixed','by_size') NOT NULL DEFAULT 'fixed',
  `duration_min` int(11) NOT NULL DEFAULT 30,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 100,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_services_key` (`service_key`),
  KEY `idx_services_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `settings` (
  `setting_key` varchar(60) NOT NULL,
  `setting_value` text NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `transaction_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `transaction_id` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `service_id` int(11) NOT NULL,
  `service_name` varchar(100) NOT NULL,
  `unit_price` decimal(10,2) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `fk_items_vehicle` (`vehicle_id`),
  KEY `fk_items_service` (`service_id`),
  KEY `idx_items_txn` (`transaction_id`),
  CONSTRAINT `fk_items_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`),
  CONSTRAINT `fk_items_txn` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_items_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `transaction_vehicles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `transaction_vehicles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `transaction_id` int(11) NOT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `vehicle_type` varchar(20) NOT NULL,
  `vehicle_size` varchar(20) NOT NULL,
  `motorcycle_class` varchar(20) DEFAULT NULL,
  `wash_package` varchar(10) NOT NULL,
  `base_price` decimal(10,2) NOT NULL,
  `est_minutes` int(11) NOT NULL DEFAULT 0,
  `subtotal` decimal(10,2) NOT NULL DEFAULT 0.00,
  `brand` varchar(50) DEFAULT NULL,
  `model` varchar(50) DEFAULT NULL,
  `plate_number` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_tv_txn` (`transaction_id`),
  KEY `fk_tv_vehicle` (`vehicle_id`),
  CONSTRAINT `fk_tv_txn` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tv_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `transactions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `txn_no` varchar(20) DEFAULT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `cashier_id` int(11) DEFAULT NULL,
  `staff_id` int(11) DEFAULT NULL,
  `status` enum('pending','processing','completed') NOT NULL DEFAULT 'pending',
  `payment_arrangement` enum('pay_now','pay_later') NOT NULL DEFAULT 'pay_now',
  `payment_status` enum('unpaid','paid') NOT NULL DEFAULT 'unpaid',
  `release_status` enum('not_released','released') NOT NULL DEFAULT 'not_released',
  `total` decimal(10,2) NOT NULL DEFAULT 0.00,
  `paid_total` decimal(10,2) NOT NULL DEFAULT 0.00,
  `notes` varchar(255) NOT NULL DEFAULT '',
  `wash_package` varchar(10) DEFAULT NULL,
  `motorcycle_class` varchar(20) DEFAULT NULL,
  `base_price` decimal(10,2) DEFAULT NULL,
  `est_minutes` int(11) DEFAULT NULL,
  `est_completion` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `submitted_at` datetime DEFAULT NULL,
  `started_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `client_token` varchar(40) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `txn_no` (`txn_no`),
  UNIQUE KEY `uq_txn_client_token` (`client_token`),
  KEY `fk_txn_cashier` (`cashier_id`),
  KEY `idx_status` (`status`),
  KEY `idx_created` (`created_at`),
  KEY `idx_staff_status` (`staff_id`,`status`),
  KEY `idx_txn_payment_status` (`payment_status`),
  KEY `idx_txn_customer` (`customer_id`),
  KEY `idx_txn_vehicle` (`vehicle_id`),
  KEY `idx_txn_submitted` (`submitted_at`),
  KEY `fk_txn_updated_by` (`updated_by`),
  CONSTRAINT `fk_txn_cashier` FOREIGN KEY (`cashier_id`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_txn_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  CONSTRAINT `fk_txn_staff` FOREIGN KEY (`staff_id`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_txn_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_txn_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `role` enum('admin','cashier','staff') NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vehicle_releases` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `transaction_id` int(11) NOT NULL,
  `vehicle_details` varchar(255) NOT NULL,
  `released_by` int(11) NOT NULL,
  `released_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_release_txn` (`transaction_id`),
  KEY `fk_release_user` (`released_by`),
  CONSTRAINT `fk_release_txn` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`),
  CONSTRAINT `fk_release_user` FOREIGN KEY (`released_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vehicles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` int(11) NOT NULL,
  `vehicle_type` varchar(20) NOT NULL,
  `motorcycle_class` varchar(20) DEFAULT NULL,
  `brand` varchar(50) DEFAULT NULL,
  `model` varchar(50) DEFAULT NULL,
  `plate_number` varchar(20) DEFAULT NULL,
  `color` varchar(30) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vehicle_plate` (`customer_id`,`plate_number`),
  KEY `idx_vehicle_plate` (`plate_number`),
  KEY `idx_vehicle_customer` (`customer_id`),
  CONSTRAINT `fk_vehicle_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

-- Initial administrator account only. Change this password immediately after first sign-in.
-- Create cashier and staff accounts from Admin > Users when the business is ready.
INSERT INTO `users` (`id`, `username`, `password`, `full_name`, `role`, `is_active`, `created_at`) VALUES
(1,'admin','$2y$10$c9402UgEYwuvVKAocgfGmeasDKIEkA0DU2s97HP8NSiFbnA.BJ29S','Administrator','admin',1,CURRENT_TIMESTAMP);
INSERT INTO `services` (`id`, `service_key`, `name`, `description`, `icon`, `price`, `pricing_mode`, `duration_min`, `is_active`, `sort_order`, `created_at`) VALUES (1,'pkg_basic','Basic Wash','Interior vacuum, soap wash and dry','',100.00,'by_size',30,1,1,'2026-12-06 03:02:52'),
(2,'pkg_premium','Premium Wash','Two-bucket hand wash, degrimming and tire shine','',200.00,'by_size',60,1,2,'2026-12-06 03:02:52'),
(3,'engine_wash','Engine Wash','All sizes','',250.00,'fixed',30,1,13,'2026-12-06 03:02:52'),
(4,'under_wash','Under Wash','All sizes (with shampoo)','',150.00,'fixed',20,1,14,'2026-12-06 03:02:52'),
(5,'interior_dressing','Interior Dressing','All sizes','',50.00,'fixed',10,1,15,'2026-12-06 03:02:52'),
(6,'bac_to_zero','Bac to Zero','All sizes','',500.00,'fixed',45,1,16,'2026-12-06 03:02:52'),
(7,'hand_wax','Hand Wax (Hydrophobic)','All sizes','',250.00,'fixed',45,1,17,'2026-12-06 03:02:52'),
(8,'liquid_wax','Liquid Wax (Carnauba)','All sizes','',150.00,'fixed',30,1,18,'2026-12-06 03:02:52');
INSERT INTO `service_prices` (`service_id`, `pricing_key`, `price`) VALUES (1,'Extra Large',320.00),
(1,'Jumbo',370.00),
(1,'Large',270.00),
(1,'Medium',240.00),
(1,'Motorcycle Big Bike',150.00),
(1,'Motorcycle Standard',100.00),
(1,'Small',200.00),
(2,'Extra Large',1500.00),
(2,'Jumbo',2000.00),
(2,'Large',1000.00),
(2,'Medium',800.00),
(2,'Motorcycle Big Bike',300.00),
(2,'Motorcycle Standard',200.00),
(2,'Small',600.00);
INSERT INTO `settings` (`setting_key`, `setting_value`, `updated_at`) VALUES ('business_address','','2026-12-06 03:02:52'),
('business_email','','2026-12-06 03:02:52'),
('business_logo','public/assets/img/quadro-hub-logo.png','2026-12-06 03:02:52'),
('business_name','QUADRO HUB Car Wash','2026-12-06 03:02:52'),
('business_phone','','2026-12-06 03:02:52'),
('ewallet_account','','2026-12-06 03:02:52'),
('ewallet_name','GCash','2026-12-06 03:02:52'),
('ewallet_qr','','2026-12-06 03:02:52'),
('receipt_footer','Thank you for choosing us!','2026-12-06 03:02:52'),
('schema_version','2','2026-12-06 03:02:52');
SET FOREIGN_KEY_CHECKS = 1;
