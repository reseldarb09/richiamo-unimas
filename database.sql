SET time_zone = '+08:00';

-- 1. Users
CREATE TABLE users (
    user_id         INT AUTO_INCREMENT PRIMARY KEY,
    full_name       VARCHAR(100) NOT NULL,
    email           VARCHAR(120) NOT NULL UNIQUE,
    phone           VARCHAR(20) NULL,
    password_hash   VARCHAR(255) NOT NULL,
    role            ENUM('customer', 'barista', 'admin') NOT NULL DEFAULT 'customer',
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    consent_at      DATETIME NULL,
    failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until    DATETIME NULL,
    reset_token_hash CHAR(64) NULL,          -- password reset (sha256 of the emailed token)
    reset_expires   DATETIME NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 2. Products
CREATE TABLE products (
    product_id   INT AUTO_INCREMENT PRIMARY KEY,
    category     ENUM('Coffee', 'Non-Coffee', 'Food', 'Offers') NOT NULL DEFAULT 'Coffee',
    name         VARCHAR(100) NOT NULL,
    description  TEXT,
    price        DECIMAL(10,2) NOT NULL,
    image_url    VARCHAR(255) DEFAULT 'assets/img/placeholder.png',
    is_available TINYINT(1) NOT NULL DEFAULT 1,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 3. Pickup Slots
CREATE TABLE pickup_slots (
    slot_id   INT AUTO_INCREMENT PRIMARY KEY,
    slot_time DATETIME NOT NULL UNIQUE,
    capacity  INT NOT NULL DEFAULT 5
);

-- 4. Orders
CREATE TABLE orders (
    order_id     INT AUTO_INCREMENT PRIMARY KEY,
    order_code   VARCHAR(20) NOT NULL UNIQUE,
    user_id      INT NULL,
    slot_id      INT NOT NULL,
    total_amount DECIMAL(10,2) NOT NULL,
    status       ENUM('Pending Payment', 'Confirmed', 'Preparing', 'Ready for Pickup', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Pending Payment',
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL,
    FOREIGN KEY (slot_id) REFERENCES pickup_slots(slot_id),
    INDEX idx_orders_created (created_at),
    INDEX idx_orders_status (status)
);

-- 5. Order Items
CREATE TABLE order_items (
    order_item_id INT AUTO_INCREMENT PRIMARY KEY,
    order_id      INT NOT NULL,
    product_id    INT NOT NULL,
    quantity      INT NOT NULL DEFAULT 1,
    unit_price    DECIMAL(10,2) NOT NULL,
    temperature   ENUM('Iced', 'Hot', 'N/A') NOT NULL DEFAULT 'N/A',
    size          ENUM('Regular', 'Large', 'N/A') NOT NULL DEFAULT 'N/A',
    sweetness     ENUM('Normal', 'Less Sweet', 'No Sugar', 'N/A') NOT NULL DEFAULT 'N/A',
    special_notes VARCHAR(255) DEFAULT '',
    FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(product_id)
);

-- 6. Payments
CREATE TABLE payments (
    payment_id     INT AUTO_INCREMENT PRIMARY KEY,
    order_id       INT NOT NULL,
    payment_method ENUM('FPX Online Banking', 'E-Wallet', 'Debit/Credit Card') NOT NULL,
    reference_no   VARCHAR(60) NOT NULL UNIQUE,
    amount         DECIMAL(10,2) NOT NULL,
    payment_status ENUM('Pending', 'Paid', 'Failed') NOT NULL DEFAULT 'Pending',
    paid_at        TIMESTAMP NULL,
    FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE,
    INDEX idx_payments_order (order_id)
);

-- Seed Menu
INSERT INTO products (category, name, description, price, is_available) VALUES
('Coffee', 'Caffè Latte', 'Smooth espresso with steamed milk, made for your campus coffee break.', 10.90, 1),
('Coffee', 'Americano', 'Rich double-shot espresso topped with hot or chilled water.', 8.90, 1),
('Non-Coffee', 'Chocolate', 'Velvety Belgian-style cocoa blended with fresh milk.', 11.90, 1),
('Non-Coffee', 'Matcha Latte', 'Premium Japanese green tea whisked with creamy milk.', 12.90, 1),
('Food', 'Chicken Sandwich', 'Toasted multigrain sandwich with seasoned chicken & greens.', 12.90, 1),
('Food', 'Butter Croissant', 'Flaky, golden-baked French butter pastry.', 6.90, 1);

-- Seed Pickup Slots
INSERT INTO pickup_slots (slot_time, capacity) VALUES
(DATE_ADD(NOW(), INTERVAL 1 HOUR), 5),
(DATE_ADD(NOW(), INTERVAL 2 HOUR), 5),
(DATE_ADD(NOW(), INTERVAL 3 HOUR), 5);

-- Seed Accounts (Replace PASTE_HASH_HERE with password_hash() output)
INSERT INTO users (full_name, email, password_hash, role, consent_at) VALUES
('Aina Abdul', 'aina.student@example.com', '$2y$10$wpeUxbmX7UananpYfFfNWuBHV9MjfwzBTtphCWPrRq1pFQiOBW2gq', 'customer', NOW()),
('Barista', 'barista@richiamo.my',  '$2y$10$wpeUxbmX7UananpYfFfNWuBHV9MjfwzBTtphCWPrRq1pFQiOBW2gq', 'barista',  NOW()),
('Manager Kim', 'admin@richiamo.my',    '$2y$10$wpeUxbmX7UananpYfFfNWuBHV9MjfwzBTtphCWPrRq1pFQiOBW2gq', 'admin',    NOW());