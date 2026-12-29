-- ============================================================================
-- PocketSplit - Smart Envelope & Paycheck Allocator Database Schema
-- Compatible with MySQL 5.7+ / MariaDB 10.3+ (XAMPP / WAMP / LAMP)
-- ============================================================================

DROP DATABASE IF EXISTS budgetTracker_db;
CREATE DATABASE budgetTracker_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE budgetTracker_db;

-- ----------------------------------------------------------------------------
-- Users Table
-- ----------------------------------------------------------------------------
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(120) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    currency VARCHAR(10) NOT NULL DEFAULT 'USD',
    theme ENUM('light', 'dark') NOT NULL DEFAULT 'light',
    notifications BOOLEAN NOT NULL DEFAULT TRUE,
    payday_day TINYINT UNSIGNED NOT NULL DEFAULT 1,
    monthly_income_goal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- Envelopes (Spending & Savings Buckets with Paycheck Split Rules)
-- ----------------------------------------------------------------------------
CREATE TABLE envelopes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    icon VARCHAR(30) NOT NULL DEFAULT 'wallet',
    color VARCHAR(16) NOT NULL DEFAULT '#0f766e',
    group_type ENUM('needs', 'wants', 'savings', 'debt') NOT NULL DEFAULT 'needs',
    monthly_limit DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    split_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    is_archived BOOLEAN NOT NULL DEFAULT FALSE,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_envelopes_user (user_id, is_archived)
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- Transactions Ledger (Income, Expenses & Transfers)
-- ----------------------------------------------------------------------------
CREATE TABLE transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    envelope_id INT NULL,
    type ENUM('income', 'expense', 'transfer') NOT NULL,
    category VARCHAR(100) NULL,
    payee VARCHAR(120) NULL,
    amount DECIMAL(12,2) NOT NULL,
    date DATE NOT NULL,
    notes TEXT NULL,
    is_split BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (envelope_id) REFERENCES envelopes(id) ON DELETE SET NULL,
    INDEX idx_tx_user_date (user_id, date),
    INDEX idx_tx_envelope (envelope_id)
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- Envelope Allocations (Audit Trail for Paycheck Splits & Manual Funding)
-- ----------------------------------------------------------------------------
CREATE TABLE envelope_allocations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    transaction_id INT NULL,
    envelope_id INT NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    note VARCHAR(255) NULL,
    allocated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE SET NULL,
    FOREIGN KEY (envelope_id) REFERENCES envelopes(id) ON DELETE CASCADE,
    INDEX idx_alloc_user_env (user_id, envelope_id)
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- Savings Goals
-- ----------------------------------------------------------------------------
CREATE TABLE savings_goals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    envelope_id INT NULL,
    name VARCHAR(120) NOT NULL,
    target_amount DECIMAL(12,2) NOT NULL,
    current_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    target_date DATE NULL,
    color VARCHAR(16) NOT NULL DEFAULT '#0d9488',
    status ENUM('active', 'completed') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (envelope_id) REFERENCES envelopes(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- Recurring Bills & Upcoming Subscriptions
-- ----------------------------------------------------------------------------
CREATE TABLE recurring_bills (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    envelope_id INT NULL,
    name VARCHAR(120) NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    due_day TINYINT UNSIGNED NOT NULL DEFAULT 1,
    frequency ENUM('weekly', 'monthly', 'yearly') NOT NULL DEFAULT 'monthly',
    next_due_date DATE NOT NULL,
    last_paid_date DATE NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (envelope_id) REFERENCES envelopes(id) ON DELETE SET NULL,
    INDEX idx_bills_user_due (user_id, is_active, next_due_date)
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- Password Reset Tokens
-- ----------------------------------------------------------------------------
CREATE TABLE password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(120) NOT NULL,
    token VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_resets_email (email),
    INDEX idx_resets_token (token)
) ENGINE=InnoDB;

-- ============================================================================
-- Demo Seed Data
-- Login: demo@pocketsplit.local / password123
-- ============================================================================
INSERT INTO users (id, name, email, password, currency, theme, notifications, payday_day, monthly_income_goal)
VALUES (
    1,
    'Alex Morgan',
    'demo@pocketsplit.local',
    '$2y$10$SW2FydlecRLyaQn6JFIlJeKbEOh23nnPSdtJ0kkKaDDVHvEZFk8jC',
    'USD',
    'light',
    TRUE,
    1,
    4200.00
);

-- Starter Envelopes (Split percentages total 100%)
INSERT INTO envelopes (id, user_id, name, icon, color, group_type, monthly_limit, split_percent, balance, sort_order) VALUES
(1, 1, 'Housing & Rent',    'home',     '#0f766e', 'needs',   1300.00, 32.00, 144.00, 1),
(2, 1, 'Groceries',         'cart',     '#16a34a', 'needs',    500.00, 12.00, 218.50, 2),
(3, 1, 'Utilities & Bills', 'bolt',     '#2563eb', 'needs',    260.00,  8.00, 114.00, 3),
(4, 1, 'Dining & Fun',      'utensils', '#ea580c', 'wants',    360.00, 14.00, 189.25, 4),
(5, 1, 'Transport',         'car',      '#7c3aed', 'wants',    220.00,  8.00, 162.00, 5),
(6, 1, 'Personal & Health', 'bag',      '#db2777', 'wants',    180.00,  6.00, 148.00, 6),
(7, 1, 'Emergency Fund',    'shield',   '#0d9488', 'savings',  500.00, 12.00, 504.00, 7),
(8, 1, 'Future Goals',      'target',   '#059669', 'savings',  340.00,  8.00, 336.00, 8);

-- Current-month Paycheck & Expenses
INSERT INTO transactions (id, user_id, envelope_id, type, category, payee, amount, date, notes, is_split) VALUES
(1, 1, NULL, 'income',  'Paycheck',          'Acme Corp Payroll', 4200.00, DATE_FORMAT(CURDATE(), '%Y-%m-01'), 'Monthly paycheck auto-split across 8 envelopes', TRUE),
(2, 1, 1,    'expense', 'Housing & Rent',    'Maple Apartments',  1200.00, DATE_FORMAT(CURDATE(), '%Y-%m-02'), 'Monthly rent payment', FALSE),
(3, 1, 2,    'expense', 'Groceries',         'Fresh Market',       142.30, DATE_FORMAT(CURDATE(), '%Y-%m-04'), 'Weekly groceries', FALSE),
(4, 1, 3,    'expense', 'Utilities & Bills', 'City Electric Co',   118.00, DATE_FORMAT(CURDATE(), '%Y-%m-05'), 'Electricity bill', FALSE),
(5, 1, 3,    'expense', 'Utilities & Bills', 'FiberNet ISP',        64.00, DATE_FORMAT(CURDATE(), '%Y-%m-06'), 'Home internet', FALSE),
(6, 1, 4,    'expense', 'Dining & Fun',      'Copper Cafe',         48.75, DATE_FORMAT(CURDATE(), '%Y-%m-07'), 'Dinner with friends', FALSE),
(7, 1, 5,    'expense', 'Transport',         'Metro Fuel',          58.00, DATE_FORMAT(CURDATE(), '%Y-%m-08'), 'Fuel refill', FALSE),
(8, 1, 2,    'expense', 'Groceries',         'Green Grocer',       143.20, CURDATE(),                          'Mid-month groceries restock', FALSE),
(9, 1, 4,    'expense', 'Dining & Fun',      'Cinema Tickets',      36.00, CURDATE(),                          'Weekend movie night', FALSE),
(10, 1, 6,   'expense', 'Personal & Health', 'City Pharmacy',       24.00, CURDATE(),                          'Personal essentials', FALSE),
(11, 1, 4,   'expense', 'Dining & Fun',      'Bistro Corner',       314.00, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'Birthday dinner & hosting', FALSE),
(12, 1, 3,   'expense', 'Utilities & Bills', 'Mobile Plan',         40.00, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'Monthly phone bill', FALSE),
(13, 1, NULL,'income',  'Paycheck',          'Acme Corp Payroll', 4100.00, DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 1 MONTH), 'Last month paycheck', TRUE),
(14, 1, 1,   'expense', 'Housing & Rent',    'Maple Apartments',  1200.00, DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-02'), INTERVAL 1 MONTH), 'Last month rent', FALSE),
(15, 1, 2,   'expense', 'Groceries',         'Fresh Market',       420.00, DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-12'), INTERVAL 1 MONTH), 'Last month groceries', FALSE),
(16, 1, 4,   'expense', 'Dining & Fun',      'Various',            285.00, DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-18'), INTERVAL 1 MONTH), 'Dining & entertainment', FALSE),
(17, 1, 5,   'expense', 'Transport',         'Metro Fuel',         185.00, DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-20'), INTERVAL 1 MONTH), 'Fuel & transit', FALSE),
(18, 1, 3,   'expense', 'Utilities & Bills', 'Utilities Bundle',   230.00, DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-15'), INTERVAL 1 MONTH), 'Power, water, internet', FALSE);

-- Envelope Allocations matching the $4,200 current-month paycheck
INSERT INTO envelope_allocations (user_id, transaction_id, envelope_id, amount, note, allocated_at) VALUES
(1, 1, 1, 1344.00, 'Paycheck split (32%)', DATE_FORMAT(CURDATE(), '%Y-%m-01 09:00:00')),
(1, 1, 2,  504.00, 'Paycheck split (12%)', DATE_FORMAT(CURDATE(), '%Y-%m-01 09:00:00')),
(1, 1, 3,  336.00, 'Paycheck split (8%)',  DATE_FORMAT(CURDATE(), '%Y-%m-01 09:00:00')),
(1, 1, 4,  588.00, 'Paycheck split (14%)', DATE_FORMAT(CURDATE(), '%Y-%m-01 09:00:00')),
(1, 1, 5,  336.00, 'Paycheck split (8%)',  DATE_FORMAT(CURDATE(), '%Y-%m-01 09:00:00')),
(1, 1, 6,  252.00, 'Paycheck split (6%)',  DATE_FORMAT(CURDATE(), '%Y-%m-01 09:00:00')),
(1, 1, 7,  504.00, 'Paycheck split (12%)', DATE_FORMAT(CURDATE(), '%Y-%m-01 09:00:00')),
(1, 1, 8,  336.00, 'Paycheck split (8%)',  DATE_FORMAT(CURDATE(), '%Y-%m-01 09:00:00'));

-- Savings Goals
INSERT INTO savings_goals (user_id, envelope_id, name, target_amount, current_amount, target_date, color, status) VALUES
(1, 7, '6-Month Emergency Fund', 12000.00, 4850.00, DATE_ADD(CURDATE(), INTERVAL 10 MONTH), '#0d9488', 'active'),
(1, 8, 'Summer Coast Trip',       2800.00, 1420.00, DATE_ADD(CURDATE(), INTERVAL 5 MONTH),  '#2563eb', 'active'),
(1, 8, 'Laptop Upgrade',          1600.00,  960.00, DATE_ADD(CURDATE(), INTERVAL 3 MONTH),  '#7c3aed', 'active');

-- Upcoming Recurring Bills
INSERT INTO recurring_bills (user_id, envelope_id, name, amount, due_day, frequency, next_due_date, last_paid_date, is_active) VALUES
(1, 3, 'Water & Waste Service',  38.00, 22, 'monthly', DATE_ADD(CURDATE(), INTERVAL 3 DAY),  DATE_SUB(CURDATE(), INTERVAL 27 DAY), TRUE),
(1, 6, 'Gym Membership',         45.00, 25, 'monthly', DATE_ADD(CURDATE(), INTERVAL 6 DAY),  DATE_SUB(CURDATE(), INTERVAL 24 DAY), TRUE),
(1, 4, 'Music & Cloud Bundle',   19.99, 28, 'monthly', DATE_ADD(CURDATE(), INTERVAL 9 DAY),  DATE_SUB(CURDATE(), INTERVAL 21 DAY), TRUE),
(1, 1, 'Apartment Rent',       1200.00,  2, 'monthly', DATE_ADD(DATE_FORMAT(CURDATE(), '%Y-%m-02'), INTERVAL 1 MONTH), DATE_FORMAT(CURDATE(), '%Y-%m-02'), TRUE),
(1, 5, 'Car Insurance',         110.00, 10, 'monthly', DATE_SUB(CURDATE(), INTERVAL 1 DAY),  DATE_SUB(CURDATE(), INTERVAL 31 DAY), TRUE);
