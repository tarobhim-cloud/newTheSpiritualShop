-- The Spiritual Shop: database schema (MySQL 5.7+/8.0, MariaDB 10.3+)
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE roles (
  id TINYINT UNSIGNED PRIMARY KEY,
  name VARCHAR(20) NOT NULL UNIQUE,
  label VARCHAR(40) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO roles VALUES (1,'admin','Super Admin'),(2,'customer','Customer'),(3,'pandit','Pandit');

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role_id TINYINT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  phone VARCHAR(20) NOT NULL DEFAULT '',
  password_hash VARCHAR(255) NOT NULL,
  status ENUM('active','inactive','suspended') NOT NULL DEFAULT 'active',
  session_version INT UNSIGNED NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_users_role (role_id, status),
  KEY idx_users_phone (phone),
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE admin_users (
  user_id INT UNSIGNED PRIMARY KEY,
  designation VARCHAR(80) NOT NULL DEFAULT 'Super Admin',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_admin_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customers (
  user_id INT UNSIGNED PRIMARY KEY,
  gst_number VARCHAR(20) NOT NULL DEFAULT '',
  admin_note TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_customer_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE password_resets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rate_limits (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  bucket CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_rate (bucket, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catalogue ---------------------------------------------------------------
-- A category with a parent_id is a subcategory. Any depth is allowed.
CREATE TABLE product_categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  parent_id INT UNSIGNED NULL,
  name VARCHAR(120) NOT NULL,
  slug VARCHAR(140) NOT NULL UNIQUE,
  image VARCHAR(255) NOT NULL DEFAULT '',
  description TEXT NULL,
  seo_title VARCHAR(190) NOT NULL DEFAULT '',
  meta_description VARCHAR(300) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  status TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_cat_parent (parent_id, status, sort_order),
  CONSTRAINT fk_cat_parent FOREIGN KEY (parent_id) REFERENCES product_categories(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NOT NULL,
  name VARCHAR(190) NOT NULL,
  slug VARCHAR(200) NOT NULL UNIQUE,
  sku VARCHAR(60) NOT NULL UNIQUE,
  type ENUM('physical','digital','service') NOT NULL DEFAULT 'physical',
  short_description VARCHAR(400) NOT NULL DEFAULT '',
  description MEDIUMTEXT NULL,
  video_url VARCHAR(255) NOT NULL DEFAULT '',
  regular_price DECIMAL(10,2) NOT NULL DEFAULT 0,
  selling_price DECIMAL(10,2) NOT NULL DEFAULT 0,
  gst_rate DECIMAL(5,2) NOT NULL DEFAULT 0,
  hsn_code VARCHAR(20) NOT NULL DEFAULT '',
  stock INT NOT NULL DEFAULT 0,
  low_stock INT NOT NULL DEFAULT 5,
  weight_grams INT UNSIGNED NOT NULL DEFAULT 0,
  length_cm DECIMAL(8,2) NOT NULL DEFAULT 0,
  width_cm DECIMAL(8,2) NOT NULL DEFAULT 0,
  height_cm DECIMAL(8,2) NOT NULL DEFAULT 0,
  attributes TEXT NULL COMMENT 'JSON object of label: value',
  shipping_info VARCHAR(400) NOT NULL DEFAULT '',
  packaging_note VARCHAR(255) NOT NULL DEFAULT '',
  extra_shipping DECIMAL(10,2) NOT NULL DEFAULT 0,
  is_plant TINYINT(1) NOT NULL DEFAULT 0,
  digital_file VARCHAR(255) NOT NULL DEFAULT '',
  digital_name VARCHAR(190) NOT NULL DEFAULT '',
  download_limit INT NOT NULL DEFAULT 0 COMMENT '0 = unlimited',
  download_days INT NOT NULL DEFAULT 0 COMMENT '0 = never expires',
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  is_bestseller TINYINT(1) NOT NULL DEFAULT 0,
  is_new TINYINT(1) NOT NULL DEFAULT 0,
  is_sample TINYINT(1) NOT NULL DEFAULT 0,
  status TINYINT(1) NOT NULL DEFAULT 1,
  sales_count INT UNSIGNED NOT NULL DEFAULT 0,
  rating_avg DECIMAL(3,2) NOT NULL DEFAULT 0,
  rating_count INT UNSIGNED NOT NULL DEFAULT 0,
  seo_title VARCHAR(190) NOT NULL DEFAULT '',
  meta_description VARCHAR(300) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_prod_cat (category_id, status),
  KEY idx_prod_flags (status, is_featured, is_bestseller, is_new),
  FULLTEXT KEY ft_prod (name, short_description),
  CONSTRAINT fk_prod_cat FOREIGN KEY (category_id) REFERENCES product_categories(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_images (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  path VARCHAR(255) NOT NULL,
  alt VARCHAR(190) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  KEY idx_img_prod (product_id, sort_order),
  CONSTRAINT fk_img_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_variants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  sku VARCHAR(60) NOT NULL DEFAULT '',
  regular_price DECIMAL(10,2) NOT NULL DEFAULT 0,
  selling_price DECIMAL(10,2) NOT NULL DEFAULT 0,
  stock INT NOT NULL DEFAULT 0,
  status TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  KEY idx_var_prod (product_id, status),
  CONSTRAINT fk_var_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every stock movement. The current quantity lives on products/product_variants.
CREATE TABLE product_inventory (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  variant_id INT UNSIGNED NULL,
  change_qty INT NOT NULL,
  balance INT NOT NULL,
  reason VARCHAR(60) NOT NULL,
  reference VARCHAR(60) NOT NULL DEFAULT '',
  user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_inv_prod (product_id, created_at),
  CONSTRAINT fk_inv_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cart_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  variant_id INT UNSIGNED NOT NULL DEFAULT 0,
  qty INT UNSIGNED NOT NULL DEFAULT 1,
  UNIQUE KEY uq_cart (user_id, product_id, variant_id),
  CONSTRAINT fk_cart_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_cart_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE wishlists (
  user_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, product_id),
  CONSTRAINT fk_wish_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_wish_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE coupons (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL UNIQUE,
  type ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
  value DECIMAL(10,2) NOT NULL,
  min_order DECIMAL(10,2) NOT NULL DEFAULT 0,
  max_discount DECIMAL(10,2) NOT NULL DEFAULT 0,
  usage_limit INT UNSIGNED NOT NULL DEFAULT 0,
  per_user INT UNSIGNED NOT NULL DEFAULT 0,
  starts_on DATE NULL,
  ends_on DATE NULL,
  status TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shipping_addresses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  label VARCHAR(40) NOT NULL DEFAULT 'Home',
  name VARCHAR(120) NOT NULL,
  phone VARCHAR(20) NOT NULL,
  address VARCHAR(400) NOT NULL,
  city VARCHAR(80) NOT NULL,
  state VARCHAR(80) NOT NULL,
  pincode CHAR(6) NOT NULL,
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_addr_user (user_id),
  CONSTRAINT fk_addr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pincode_rules (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pincode_prefix VARCHAR(6) NOT NULL,
  applies_to ENUM('all','plants') NOT NULL DEFAULT 'all',
  rule ENUM('allow','block') NOT NULL DEFAULT 'block',
  extra_charge DECIMAL(10,2) NOT NULL DEFAULT 0,
  note VARCHAR(190) NOT NULL DEFAULT '',
  status TINYINT(1) NOT NULL DEFAULT 1,
  KEY idx_pin (pincode_prefix, applies_to)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Orders ------------------------------------------------------------------
CREATE TABLE orders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_no VARCHAR(30) NOT NULL UNIQUE,
  user_id INT UNSIGNED NOT NULL,
  checkout_key CHAR(32) NOT NULL UNIQUE COMMENT 'stops one checkout form creating two orders',
  status ENUM('pending','paid','processing','packed','shipped','delivered','cancelled','returned','refunded') NOT NULL DEFAULT 'pending',
  payment_status ENUM('unpaid','paid','failed','refund_initiated','partially_refunded','refunded') NOT NULL DEFAULT 'unpaid',
  gateway VARCHAR(20) NOT NULL DEFAULT '',
  subtotal DECIMAL(10,2) NOT NULL,
  discount DECIMAL(10,2) NOT NULL DEFAULT 0,
  coupon_code VARCHAR(40) NOT NULL DEFAULT '',
  shipping DECIMAL(10,2) NOT NULL DEFAULT 0,
  tax DECIMAL(10,2) NOT NULL DEFAULT 0,
  tax_included TINYINT(1) NOT NULL DEFAULT 1,
  total DECIMAL(10,2) NOT NULL,
  needs_shipping TINYINT(1) NOT NULL DEFAULT 1,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(20) NOT NULL,
  address VARCHAR(400) NOT NULL DEFAULT '',
  city VARCHAR(80) NOT NULL DEFAULT '',
  state VARCHAR(80) NOT NULL DEFAULT '',
  pincode VARCHAR(6) NOT NULL DEFAULT '',
  gst_number VARCHAR(20) NOT NULL DEFAULT '',
  customer_note VARCHAR(1000) NOT NULL DEFAULT '',
  admin_note TEXT NULL,
  courier VARCHAR(80) NOT NULL DEFAULT '',
  tracking_no VARCHAR(80) NOT NULL DEFAULT '',
  tracking_url VARCHAR(255) NOT NULL DEFAULT '',
  stock_reserved TINYINT(1) NOT NULL DEFAULT 0,
  paid_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_order_user (user_id, created_at),
  KEY idx_order_status (status, created_at),
  KEY idx_order_paid (paid_at),
  CONSTRAINT fk_order_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NULL,
  variant_id INT UNSIGNED NULL,
  name VARCHAR(190) NOT NULL,
  variant_name VARCHAR(120) NOT NULL DEFAULT '',
  sku VARCHAR(60) NOT NULL DEFAULT '',
  hsn_code VARCHAR(20) NOT NULL DEFAULT '',
  type ENUM('physical','digital','service') NOT NULL,
  price DECIMAL(10,2) NOT NULL,
  qty INT UNSIGNED NOT NULL,
  gst_rate DECIMAL(5,2) NOT NULL DEFAULT 0,
  tax DECIMAL(10,2) NOT NULL DEFAULT 0,
  discount DECIMAL(10,2) NOT NULL DEFAULT 0,
  total DECIMAL(10,2) NOT NULL,
  KEY idx_oi_order (order_id),
  KEY idx_oi_prod (product_id),
  CONSTRAINT fk_oi_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_oi_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE status_history (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  entity ENUM('order','booking') NOT NULL,
  entity_id INT UNSIGNED NOT NULL,
  status VARCHAR(30) NOT NULL,
  note VARCHAR(400) NOT NULL DEFAULT '',
  user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_hist (entity, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE digital_downloads (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  order_item_id INT UNSIGNED NOT NULL UNIQUE,
  product_id INT UNSIGNED NULL,
  max_downloads INT NOT NULL DEFAULT 0,
  downloads INT UNSIGNED NOT NULL DEFAULT 0,
  expires_at DATETIME NULL,
  status ENUM('active','revoked') NOT NULL DEFAULT 'active',
  last_download_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_dl_user (user_id),
  CONSTRAINT fk_dl_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_dl_item FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE CASCADE,
  CONSTRAINT fk_dl_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pandits -----------------------------------------------------------------
CREATE TABLE pandit_categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  parent_id INT UNSIGNED NULL,
  name VARCHAR(120) NOT NULL,
  slug VARCHAR(140) NOT NULL UNIQUE,
  image VARCHAR(255) NOT NULL DEFAULT '',
  description TEXT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  status TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pcat_parent FOREIGN KEY (parent_id) REFERENCES pandit_categories(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pandits (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL UNIQUE,
  slug VARCHAR(140) NOT NULL UNIQUE,
  status ENUM('pending','under_review','approved','rejected','suspended') NOT NULL DEFAULT 'pending',
  is_visible TINYINT(1) NOT NULL DEFAULT 1,
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  is_demo TINYINT(1) NOT NULL DEFAULT 0,
  photo VARCHAR(255) NOT NULL DEFAULT '',
  whatsapp VARCHAR(20) NOT NULL DEFAULT '',
  address VARCHAR(400) NOT NULL DEFAULT '',
  city VARCHAR(80) NOT NULL DEFAULT '',
  state VARCHAR(80) NOT NULL DEFAULT '',
  pincode VARCHAR(6) NOT NULL DEFAULT '',
  languages VARCHAR(190) NOT NULL DEFAULT '',
  experience_years TINYINT UNSIGNED NOT NULL DEFAULT 0,
  specialization VARCHAR(255) NOT NULL DEFAULT '',
  qualification VARCHAR(255) NOT NULL DEFAULT '',
  service_areas VARCHAR(400) NOT NULL DEFAULT '',
  bio TEXT NULL,
  payout_details TEXT NULL COMMENT 'encrypted',
  status_note VARCHAR(400) NOT NULL DEFAULT '',
  rating_avg DECIMAL(3,2) NOT NULL DEFAULT 0,
  rating_count INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_pandit_list (status, is_visible, city),
  CONSTRAINT fk_pandit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pandit_category_map (
  pandit_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (pandit_id, category_id),
  CONSTRAINT fk_pcm_p FOREIGN KEY (pandit_id) REFERENCES pandits(id) ON DELETE CASCADE,
  CONSTRAINT fk_pcm_c FOREIGN KEY (category_id) REFERENCES pandit_categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pandit_documents (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pandit_id INT UNSIGNED NOT NULL,
  doc_type VARCHAR(60) NOT NULL,
  path VARCHAR(255) NOT NULL,
  original_name VARCHAR(190) NOT NULL,
  status ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pdoc FOREIGN KEY (pandit_id) REFERENCES pandits(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pooja_services (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NOT NULL,
  name VARCHAR(150) NOT NULL,
  slug VARCHAR(170) NOT NULL UNIQUE,
  image VARCHAR(255) NOT NULL DEFAULT '',
  description TEXT NULL,
  duration_minutes INT UNSIGNED NOT NULL DEFAULT 120,
  starting_price DECIMAL(10,2) NOT NULL DEFAULT 0,
  required_samagri TEXT NULL,
  service_type ENUM('at_home','online','temple') NOT NULL DEFAULT 'at_home',
  opt_pandit_samagri TINYINT(1) NOT NULL DEFAULT 1,
  opt_customer_samagri TINYINT(1) NOT NULL DEFAULT 1,
  opt_shop_samagri TINYINT(1) NOT NULL DEFAULT 1,
  is_popular TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  status TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ps_cat (category_id, status),
  CONSTRAINT fk_ps_cat FOREIGN KEY (category_id) REFERENCES pandit_categories(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE service_products (
  service_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (service_id, product_id),
  CONSTRAINT fk_sp_s FOREIGN KEY (service_id) REFERENCES pooja_services(id) ON DELETE CASCADE,
  CONSTRAINT fk_sp_p FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pandit_services (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pandit_id INT UNSIGNED NOT NULL,
  service_id INT UNSIGNED NOT NULL,
  price DECIMAL(10,2) NOT NULL,
  status TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_ps (pandit_id, service_id),
  CONSTRAINT fk_pserv_p FOREIGN KEY (pandit_id) REFERENCES pandits(id) ON DELETE CASCADE,
  CONSTRAINT fk_pserv_s FOREIGN KEY (service_id) REFERENCES pooja_services(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pandit_availability (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pandit_id INT UNSIGNED NOT NULL,
  weekday TINYINT UNSIGNED NOT NULL COMMENT '0 = Sunday',
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  KEY idx_avail (pandit_id, weekday),
  CONSTRAINT fk_avail FOREIGN KEY (pandit_id) REFERENCES pandits(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pandit_blocked_dates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pandit_id INT UNSIGNED NOT NULL,
  blocked_date DATE NOT NULL,
  reason VARCHAR(190) NOT NULL DEFAULT '',
  UNIQUE KEY uq_block (pandit_id, blocked_date),
  CONSTRAINT fk_block FOREIGN KEY (pandit_id) REFERENCES pandits(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pandit_bookings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_no VARCHAR(30) NOT NULL UNIQUE,
  checkout_key CHAR(32) NOT NULL UNIQUE,
  user_id INT UNSIGNED NOT NULL,
  pandit_id INT UNSIGNED NOT NULL,
  service_id INT UNSIGNED NOT NULL,
  service_name VARCHAR(150) NOT NULL,
  booking_date DATE NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  proposed_date DATE NULL,
  proposed_time TIME NULL,
  status ENUM('pending_payment','payment_successful','booking_requested','confirmed','accepted','rejected','rescheduled','in_progress','completed','cancelled','refund_pending','refunded') NOT NULL DEFAULT 'pending_payment',
  payment_status ENUM('unpaid','paid','failed','refund_initiated','partially_refunded','refunded') NOT NULL DEFAULT 'unpaid',
  gateway VARCHAR(20) NOT NULL DEFAULT '',
  amount DECIMAL(10,2) NOT NULL,
  samagri_option ENUM('pandit','customer','shop') NOT NULL DEFAULT 'customer',
  name VARCHAR(120) NOT NULL,
  phone VARCHAR(20) NOT NULL,
  email VARCHAR(190) NOT NULL,
  address VARCHAR(400) NOT NULL DEFAULT '',
  city VARCHAR(80) NOT NULL DEFAULT '',
  state VARCHAR(80) NOT NULL DEFAULT '',
  pincode VARCHAR(6) NOT NULL DEFAULT '',
  instructions VARCHAR(1000) NOT NULL DEFAULT '',
  hold_expires_at DATETIME NULL,
  reminder_sent TINYINT(1) NOT NULL DEFAULT 0,
  paid_at DATETIME NULL,
  completed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_book_slot (pandit_id, booking_date, status),
  KEY idx_book_user (user_id, created_at),
  KEY idx_book_status (status, booking_date),
  CONSTRAINT fk_book_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_book_pandit FOREIGN KEY (pandit_id) REFERENCES pandits(id) ON DELETE RESTRICT,
  CONSTRAINT fk_book_service FOREIGN KEY (service_id) REFERENCES pooja_services(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Money -------------------------------------------------------------------
CREATE TABLE payment_gateway_settings (
  gateway VARCHAR(20) PRIMARY KEY,
  enabled TINYINT(1) NOT NULL DEFAULT 0,
  is_primary TINYINT(1) NOT NULL DEFAULT 0,
  environment ENUM('sandbox','production') NOT NULL DEFAULT 'sandbox',
  app_id VARCHAR(190) NOT NULL DEFAULT '',
  secret_enc TEXT NULL,
  webhook_secret_enc TEXT NULL,
  api_version VARCHAR(20) NOT NULL DEFAULT '',
  last_test_at DATETIME NULL,
  last_test_result VARCHAR(255) NOT NULL DEFAULT '',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO payment_gateway_settings (gateway, enabled, is_primary, environment, api_version)
VALUES ('cashfree',0,1,'sandbox','2026-01-01'),('razorpay',0,0,'sandbox','v1');

CREATE TABLE payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  payment_no VARCHAR(40) NOT NULL UNIQUE,
  purpose ENUM('order','booking') NOT NULL,
  order_id INT UNSIGNED NULL,
  booking_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NOT NULL,
  gateway VARCHAR(20) NOT NULL,
  environment VARCHAR(12) NOT NULL DEFAULT 'sandbox',
  gateway_order_id VARCHAR(60) NULL,
  gateway_payment_id VARCHAR(60) NULL,
  session_id TEXT NULL,
  amount DECIMAL(10,2) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'INR',
  method VARCHAR(40) NOT NULL DEFAULT '',
  status ENUM('created','pending','paid','failed','cancelled','refund_initiated','partially_refunded','refunded') NOT NULL DEFAULT 'created',
  reference VARCHAR(80) NOT NULL DEFAULT '' COMMENT 'bank / UTR reference',
  refund_status VARCHAR(30) NOT NULL DEFAULT '',
  refunded_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  gateway_message VARCHAR(255) NOT NULL DEFAULT '',
  paid_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_gateway_order (gateway, gateway_order_id),
  KEY idx_pay_order (order_id), KEY idx_pay_booking (booking_id), KEY idx_pay_status (status, created_at),
  CONSTRAINT fk_pay_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
  CONSTRAINT fk_pay_booking FOREIGN KEY (booking_id) REFERENCES pandit_bookings(id) ON DELETE RESTRICT,
  CONSTRAINT fk_pay_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  payment_id INT UNSIGNED NULL,
  event VARCHAR(60) NOT NULL,
  detail TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_plog (payment_id),
  CONSTRAINT fk_plog FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per transaction attempt Cashfree reports for an order.
CREATE TABLE cashfree_transactions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  payment_id INT UNSIGNED NOT NULL,
  cf_payment_id VARCHAR(60) NOT NULL UNIQUE,
  cf_order_id VARCHAR(60) NOT NULL DEFAULT '',
  status VARCHAR(30) NOT NULL,
  amount DECIMAL(10,2) NOT NULL,
  method VARCHAR(40) NOT NULL DEFAULT '',
  bank_reference VARCHAR(80) NOT NULL DEFAULT '',
  message VARCHAR(255) NOT NULL DEFAULT '',
  transaction_time DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_cft FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Verified webhooks from either gateway. event_key makes repeats harmless.
CREATE TABLE cashfree_webhook_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  gateway VARCHAR(20) NOT NULL DEFAULT 'cashfree',
  event_key CHAR(64) NOT NULL UNIQUE,
  event_type VARCHAR(80) NOT NULL,
  gateway_order_id VARCHAR(60) NOT NULL DEFAULT '',
  payload MEDIUMTEXT NOT NULL,
  processed TINYINT(1) NOT NULL DEFAULT 0,
  result VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE refunds (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  refund_no VARCHAR(40) NOT NULL UNIQUE,
  order_id INT UNSIGNED NULL,
  booking_id INT UNSIGNED NULL,
  payment_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NOT NULL,
  amount DECIMAL(10,2) NOT NULL,
  reason VARCHAR(500) NOT NULL DEFAULT '',
  status ENUM('requested','initiated','refunded','failed','rejected') NOT NULL DEFAULT 'requested',
  gateway_refund_id VARCHAR(60) NOT NULL DEFAULT '',
  gateway_message VARCHAR(255) NOT NULL DEFAULT '',
  admin_note VARCHAR(400) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_ref_status (status),
  CONSTRAINT fk_ref_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
  CONSTRAINT fk_ref_book FOREIGN KEY (booking_id) REFERENCES pandit_bookings(id) ON DELETE RESTRICT,
  CONSTRAINT fk_ref_pay FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE RESTRICT,
  CONSTRAINT fk_ref_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE commission_rules (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  scope ENUM('global','service','pandit') NOT NULL DEFAULT 'global',
  service_id INT UNSIGNED NULL,
  pandit_id INT UNSIGNED NULL,
  type ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
  value DECIMAL(10,2) NOT NULL,
  status TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_cr_s FOREIGN KEY (service_id) REFERENCES pooja_services(id) ON DELETE CASCADE,
  CONSTRAINT fk_cr_p FOREIGN KEY (pandit_id) REFERENCES pandits(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO commission_rules (scope, type, value) VALUES ('global','percent',10);

CREATE TABLE payout_records (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  payout_no VARCHAR(30) NOT NULL UNIQUE,
  pandit_id INT UNSIGNED NOT NULL,
  amount DECIMAL(10,2) NOT NULL,
  method VARCHAR(40) NOT NULL DEFAULT '',
  reference VARCHAR(120) NOT NULL DEFAULT '',
  note VARCHAR(400) NOT NULL DEFAULT '',
  status ENUM('pending','paid','cancelled') NOT NULL DEFAULT 'pending',
  paid_at DATETIME NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pay_pandit FOREIGN KEY (pandit_id) REFERENCES pandits(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE commission_records (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL UNIQUE,
  pandit_id INT UNSIGNED NOT NULL,
  booking_amount DECIMAL(10,2) NOT NULL,
  rule_text VARCHAR(80) NOT NULL,
  commission DECIMAL(10,2) NOT NULL,
  pandit_earning DECIMAL(10,2) NOT NULL,
  status ENUM('pending','in_payout','paid','reversed') NOT NULL DEFAULT 'pending',
  payout_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_comm (pandit_id, status),
  CONSTRAINT fk_comm_b FOREIGN KEY (booking_id) REFERENCES pandit_bookings(id) ON DELETE RESTRICT,
  CONSTRAINT fk_comm_p FOREIGN KEY (pandit_id) REFERENCES pandits(id) ON DELETE RESTRICT,
  CONSTRAINT fk_comm_po FOREIGN KEY (payout_id) REFERENCES payout_records(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Engagement and content ----------------------------------------------------
CREATE TABLE reviews (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NULL,
  pandit_id INT UNSIGNED NULL,
  booking_id INT UNSIGNED NULL,
  rating TINYINT UNSIGNED NOT NULL,
  title VARCHAR(120) NOT NULL DEFAULT '',
  comment VARCHAR(1500) NOT NULL DEFAULT '',
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_rev_prod (user_id, product_id),
  UNIQUE KEY uq_rev_book (booking_id),
  KEY idx_rev (status, created_at),
  CONSTRAINT fk_rev_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_rev_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_rev_pandit FOREIGN KEY (pandit_id) REFERENCES pandits(id) ON DELETE CASCADE,
  CONSTRAINT fk_rev_book FOREIGN KEY (booking_id) REFERENCES pandit_bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  title VARCHAR(190) NOT NULL,
  body VARCHAR(600) NOT NULL DEFAULT '',
  link VARCHAR(255) NOT NULL DEFAULT '',
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_notif (user_id, read_at, created_at),
  CONSTRAINT fk_notif FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE message_queue (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  channel ENUM('email','whatsapp','supabase') NOT NULL,
  recipient VARCHAR(190) NOT NULL,
  subject VARCHAR(190) NOT NULL DEFAULT '',
  body MEDIUMTEXT NOT NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('queued','sending','sent','failed') NOT NULL DEFAULT 'queued',
  error VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_mq (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE support_tickets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  subject VARCHAR(190) NOT NULL,
  message TEXT NOT NULL,
  reply TEXT NULL,
  status ENUM('open','answered','closed') NOT NULL DEFAULT 'open',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_ticket_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contact_messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(20) NOT NULL DEFAULT '',
  subject VARCHAR(190) NOT NULL DEFAULT '',
  message TEXT NOT NULL,
  status ENUM('new','read','replied') NOT NULL DEFAULT 'new',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE newsletter_subscribers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL UNIQUE,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE banners (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  subtitle VARCHAR(300) NOT NULL DEFAULT '',
  image VARCHAR(255) NOT NULL DEFAULT '',
  cta_text VARCHAR(40) NOT NULL DEFAULT '',
  cta_link VARCHAR(255) NOT NULL DEFAULT '',
  cta2_text VARCHAR(40) NOT NULL DEFAULT '',
  cta2_link VARCHAR(255) NOT NULL DEFAULT '',
  theme ENUM('maroon','cream','green','gold') NOT NULL DEFAULT 'maroon',
  sort_order INT NOT NULL DEFAULT 0,
  status TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE home_sections (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type ENUM('categories','bestsellers','featured','new_arrivals','category_products','poojas','book_pandit','pandits','reviews','why_us','founder','newsletter','custom') NOT NULL,
  title VARCHAR(150) NOT NULL DEFAULT '',
  subtitle VARCHAR(300) NOT NULL DEFAULT '',
  category_id INT UNSIGNED NULL,
  item_limit TINYINT UNSIGNED NOT NULL DEFAULT 8,
  content TEXT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  status TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_hs_cat FOREIGN KEY (category_id) REFERENCES product_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(100) NOT NULL UNIQUE,
  title VARCHAR(150) NOT NULL,
  body MEDIUMTEXT NOT NULL,
  seo_title VARCHAR(190) NOT NULL DEFAULT '',
  meta_description VARCHAR(300) NOT NULL DEFAULT '',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE faqs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  question VARCHAR(255) NOT NULL,
  answer TEXT NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  status TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE website_settings (
  setting_key VARCHAR(80) PRIMARY KEY,
  setting_value MEDIUMTEXT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  entity VARCHAR(60) NOT NULL DEFAULT '',
  entity_id VARCHAR(40) NOT NULL DEFAULT '',
  detail VARCHAR(500) NOT NULL DEFAULT '',
  ip VARCHAR(45) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
