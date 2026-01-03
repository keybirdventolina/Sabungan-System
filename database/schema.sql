-- Cockfighting Tournament Management System Database Schema
-- Database: sabungan_db

DROP DATABASE IF EXISTS sabungan_db;
CREATE DATABASE sabungan_db;
USE sabungan_db;

-- Users table (Admin, Teller, Staff)
CREATE TABLE IF NOT EXISTS users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    role ENUM('admin', 'teller', 'staff') NOT NULL,
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Events table
CREATE TABLE IF NOT EXISTS events (
    id INT PRIMARY KEY AUTO_INCREMENT,
    event_name VARCHAR(200) NOT NULL,
    event_date DATE NOT NULL,
    location VARCHAR(200),
    status ENUM('upcoming', 'ongoing', 'completed', 'cancelled') DEFAULT 'upcoming',
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id)
);

-- Fights table
CREATE TABLE IF NOT EXISTS fights (
    id INT PRIMARY KEY AUTO_INCREMENT,
    event_id INT NOT NULL,
    fight_number INT NOT NULL,
    meron_name VARCHAR(100),
    wala_name VARCHAR(100),
    meron_odds DECIMAL(10,2) DEFAULT 1.00,
    wala_odds DECIMAL(10,2) DEFAULT 1.00,
    status ENUM('pending', 'open', 'closed', 'completed', 'cancelled') DEFAULT 'pending',
    winner ENUM('meron', 'wala', 'draw') DEFAULT NULL,
    fight_start_time TIMESTAMP NULL DEFAULT NULL,
    fight_end_time TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
);

-- Petty Cash table
CREATE TABLE IF NOT EXISTS petty_cash (
    id INT PRIMARY KEY AUTO_INCREMENT,
    teller_id INT NOT NULL,
    amount DECIMAL(15,2) NOT NULL,
    transaction_type ENUM('allocation', 'return', 'adjustment') NOT NULL,
    reference_number VARCHAR(50) UNIQUE,
    notes TEXT,
    processed_by INT,
    transferred_from INT,
    status ENUM('pending', 'approved', 'rejected') DEFAULT 'approved',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (teller_id) REFERENCES users(id),
    FOREIGN KEY (processed_by) REFERENCES users(id),
    FOREIGN KEY (transferred_from) REFERENCES users(id)
);

-- Bets table
CREATE TABLE IF NOT EXISTS bets (
    id INT PRIMARY KEY AUTO_INCREMENT,
    fight_id INT NOT NULL,
    teller_id INT NOT NULL,
    bet_number VARCHAR(50) UNIQUE NOT NULL,
    customer_name VARCHAR(100),
    bet_on ENUM('meron', 'wala', 'draw') NOT NULL,
    bet_amount DECIMAL(15,2) NOT NULL,
    potential_payout DECIMAL(15,2) NOT NULL,
    actual_payout DECIMAL(15,2) DEFAULT 0,
    status ENUM('pending', 'won', 'lost', 'cancelled') DEFAULT 'pending',
    placed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (fight_id) REFERENCES fights(id),
    FOREIGN KEY (teller_id) REFERENCES users(id)
);

-- Transactions table
CREATE TABLE IF NOT EXISTS transactions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    transaction_type ENUM('bet', 'payout', 'petty_cash', 'refund') NOT NULL,
    reference_number VARCHAR(50),
    reference_id INT,
    user_id INT,
    amount DECIMAL(15,2) NOT NULL,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id)
);

-- Teller Balance table
CREATE TABLE IF NOT EXISTS teller_balance (
    id INT PRIMARY KEY AUTO_INCREMENT,
    teller_id INT UNIQUE NOT NULL,
    current_balance DECIMAL(15,2) DEFAULT 0,
    total_bets_collected DECIMAL(15,2) DEFAULT 0,
    total_payouts_given DECIMAL(15,2) DEFAULT 0,
    last_updated TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (teller_id) REFERENCES users(id)
);

-- Fight Results History (for slideshow)
CREATE TABLE IF NOT EXISTS fight_results (
    id INT PRIMARY KEY AUTO_INCREMENT,
    fight_id INT NOT NULL,
    event_id INT NOT NULL,
    fight_number INT NOT NULL,
    winner ENUM('meron', 'wala', 'draw') NOT NULL,
    meron_name VARCHAR(100),
    wala_name VARCHAR(100),
    total_bets DECIMAL(15,2) DEFAULT 0,
    completed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (fight_id) REFERENCES fights(id),
    FOREIGN KEY (event_id) REFERENCES events(id)
);

-- Insert default admin user (password: admin123)
-- Password hash generated with: password_hash('admin123', PASSWORD_DEFAULT)
INSERT INTO users (username, password, full_name, role, status) VALUES 
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'System Administrator', 'admin', 'active')
ON DUPLICATE KEY UPDATE password = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

-- Create indexes for better performance
CREATE INDEX idx_fights_event ON fights(event_id);
CREATE INDEX idx_fights_status ON fights(status);
CREATE INDEX idx_bets_fight ON bets(fight_id);
CREATE INDEX idx_bets_teller ON bets(teller_id);
CREATE INDEX idx_transactions_user ON transactions(user_id);
CREATE INDEX idx_petty_cash_teller ON petty_cash(teller_id);
