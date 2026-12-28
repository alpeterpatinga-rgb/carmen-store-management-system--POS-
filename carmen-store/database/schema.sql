-- Carmen Store Management System: MySQL / MariaDB schema + sample data
-- Import with phpMyAdmin (Import tab) or:  mysql -u root -p < database/schema.sql
SET NAMES utf8mb4;
SET time_zone = '+08:00';

CREATE DATABASE IF NOT EXISTS carmen_store CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE carmen_store;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(100) NOT NULL,
  username VARCHAR(50) NOT NULL UNIQUE,
  email VARCHAR(120) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('Administrator','Cashier') NOT NULL DEFAULT 'Cashier',
  status ENUM('active','pending','disabled') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  category VARCHAR(50) NOT NULL,
  cost DECIMAL(10,2) NOT NULL DEFAULT 0,
  selling DECIMAL(10,2) NOT NULL DEFAULT 0,
  stock INT NOT NULL DEFAULT 0,
  min_stock INT NOT NULL DEFAULT 5,
  barcode VARCHAR(60) NOT NULL DEFAULT '',
  emoji VARCHAR(16) NOT NULL DEFAULT '📦',
  image VARCHAR(60) NULL,                               -- file name inside uploads/products/
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_category (category)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS customers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  phone VARCHAR(40) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sales (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,           -- receipt number = CS-(1000 + id)
  user_id INT UNSIGNED NULL,
  customer_id INT UNSIGNED NULL,
  payment ENUM('Cash','Credit') NOT NULL,
  subtotal DECIMAL(10,2) NOT NULL,
  discount DECIMAL(10,2) NOT NULL DEFAULT 0,
  total DECIMAL(10,2) NOT NULL,
  cash_tendered DECIMAL(10,2) NOT NULL DEFAULT 0,
  change_given DECIMAL(10,2) NOT NULL DEFAULT 0,
  balance DECIMAL(10,2) NOT NULL DEFAULT 0,             -- unpaid amount on credit sales
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  voided_at DATETIME NULL,
  KEY idx_created (created_at),
  CONSTRAINT fk_sale_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_sale_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sale_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sale_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NULL,
  name VARCHAR(120) NOT NULL,                           -- name/price copied at time of sale
  qty INT NOT NULL,
  price DECIMAL(10,2) NOT NULL,
  CONSTRAINT fk_item_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE,
  CONSTRAINT fk_item_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  amount DECIMAL(10,2) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pay_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
  CONSTRAINT fk_pay_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(50) PRIMARY KEY,
  v TEXT NOT NULL
) ENGINE=InnoDB;

-- ---------- Sample data (safe to delete) ----------
INSERT INTO products (id,name,category,cost,selling,stock,min_stock,barcode,emoji) VALUES
(1,'Sardines (155g)','Canned Goods',18,25,32,8,'480001','🥫'),
(2,'Instant Noodles','Canned Goods',10,15,45,10,'480002','🍜'),
(3,'Bottled Water 500ml','Beverages',9,15,28,8,'480003','💧'),
(4,'Cola 290ml','Beverages',14,20,6,10,'480004','🥤'),
(5,'Potato Chips','Snacks',12,18,24,8,'480005','🍟'),
(6,'Chocolate Wafer','Snacks',7,10,3,8,'480006','🍫'),
(7,'Laundry Soap','Toiletries',17,23,16,5,'480007','🧼'),
(8,'Bath Soap','Toiletries',20,28,12,5,'480008','🧴'),
(9,'Rice (1 kg)','Rice/Grains',48,55,18,8,'480009','🍚'),
(10,'Cooking Oil (250ml)','Rice/Grains',29,38,7,8,'480010','🫗'),
(11,'Corned Beef','Canned Goods',28,38,20,6,'480011','🥫'),
(12,'Coffee Sachet','Beverages',5,8,60,15,'480012','☕');

INSERT INTO customers (id,name,phone) VALUES
(1,'Maria Santos','0917 123 4567'),(2,'Juan Dela Cruz','0928 234 5678'),(3,'Ana Reyes','0995 345 6789');

INSERT INTO sales (id,user_id,customer_id,payment,subtotal,discount,total,cash_tendered,change_given,balance,created_at) VALUES
(1,NULL,NULL,'Cash',95,0,95,100,5,0,NOW() - INTERVAL 35 MINUTE),
(2,NULL,1,'Credit',110,0,110,0,0,110,NOW() - INTERVAL 110 MINUTE),
(3,NULL,NULL,'Cash',96,0,96,100,4,0,NOW() - INTERVAL 1 DAY);

INSERT INTO sale_items (sale_id,product_id,name,qty,price) VALUES
(1,1,'Sardines (155g)',2,25),(1,2,'Instant Noodles',3,15),
(2,9,'Rice (1 kg)',2,55),
(3,3,'Bottled Water 500ml',4,15),(3,5,'Potato Chips',2,18);

-- Placeholder store details shown on the public front page. Edit them in Admin > Store settings.
INSERT INTO settings (k,v) VALUES
('store_name','Carmen Store'),
('tagline','Your neighborhood store for everyday needs.'),
('address','Add your street address in Admin > Store settings'),
('phone',''),
('hours','Daily, 6:00 AM to 9:00 PM');
