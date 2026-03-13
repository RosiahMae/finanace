CREATE DATABASE IF NOT EXISTS gweens_finance_db;
USE gweens_finance_db;

CREATE TABLE IF NOT EXISTS fin_admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(150) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS fin_accounts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    account_code VARCHAR(20) UNIQUE NOT NULL,
    account_name VARCHAR(100) NOT NULL,
    account_type ENUM('Asset', 'Liability', 'Equity', 'Revenue', 'Expense') NOT NULL
);

CREATE TABLE IF NOT EXISTS fin_contacts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    contact_type ENUM('Customer', 'Supplier') NOT NULL,
    contact_name VARCHAR(150) NOT NULL,
    email VARCHAR(100) NULL,
    phone VARCHAR(50) NULL
);

CREATE TABLE IF NOT EXISTS fin_invoices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    invoice_number VARCHAR(50) UNIQUE NOT NULL,
    contact_id INT NOT NULL,
    type ENUM('Receivable', 'Payable') NOT NULL, 
    issue_date DATE NOT NULL,
    due_date DATE NOT NULL,
    total_amount DECIMAL(12,2) NOT NULL,
    balance_due DECIMAL(12,2) NOT NULL,
    status ENUM('Draft', 'Open', 'Paid', 'Overdue') DEFAULT 'Open',
    description TEXT,
    FOREIGN KEY (contact_id) REFERENCES fin_contacts(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS fin_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    transaction_type ENUM('Collection', 'Disbursement') NOT NULL,
    invoice_id INT NULL, 
    account_id INT NOT NULL, 
    amount DECIMAL(12,2) NOT NULL,
    transaction_date DATE NOT NULL,
    payment_method VARCHAR(50) DEFAULT 'Cash',
    reference_no VARCHAR(100),
    description TEXT,
    FOREIGN KEY (invoice_id) REFERENCES fin_invoices(id) ON DELETE SET NULL,
    FOREIGN KEY (account_id) REFERENCES fin_accounts(id)
);

CREATE TABLE IF NOT EXISTS fin_journal_entries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    entry_date DATE NOT NULL,
    description VARCHAR(255) NOT NULL,
    reference_type VARCHAR(50) NULL, 
    reference_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS fin_journal_lines (
    id INT AUTO_INCREMENT PRIMARY KEY,
    journal_entry_id INT NOT NULL,
    account_id INT NOT NULL,
    debit DECIMAL(12,2) DEFAULT 0.00,
    credit DECIMAL(12,2) DEFAULT 0.00,
    FOREIGN KEY (journal_entry_id) REFERENCES fin_journal_entries(id) ON DELETE CASCADE,
    FOREIGN KEY (account_id) REFERENCES fin_accounts(id)
);

CREATE TABLE IF NOT EXISTS fin_budgets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    account_id INT NOT NULL,
    period_month VARCHAR(7) NOT NULL, 
    budget_amount DECIMAL(12,2) NOT NULL,
    FOREIGN KEY (account_id) REFERENCES fin_accounts(id) ON DELETE CASCADE,
    UNIQUE KEY unique_budget (account_id, period_month)
);

-- ==========================================
-- INSERT UPDATED SETUP DATA (AS REQUESTED)
-- ==========================================

INSERT IGNORE INTO fin_accounts (id, account_code, account_name, account_type) VALUES 
(1, '1000', 'Cash on Hand / Bank', 'Asset'),
(2, '1200', 'Accounts Receivable', 'Asset'),
(3, '2000', 'Accounts Payable', 'Liability'),
(4, '4000', 'Sales Revenue', 'Revenue'),
(5, '5100', 'Core Department Expense', 'Expense'),
(6, '5200', 'HR Department Expense', 'Expense'),
(7, '5300', 'Logistics Department Expense', 'Expense');

INSERT IGNORE INTO fin_contacts (id, contact_type, contact_name) VALUES 
(1, 'Supplier', 'Logistics Partner Co.'),
(2, 'Customer', 'Corporate Client A');

INSERT IGNORE INTO fin_invoices (id, invoice_number, contact_id, type, issue_date, due_date, total_amount, balance_due, status, description) VALUES 
(1, 'BILL-LOG-01', 1, 'Payable', '2026-03-01', '2026-03-30', 15000.00, 15000.00, 'Open', 'Monthly Delivery Fleet Fees'),
(2, 'INV-CORP-01', 2, 'Receivable', '2026-03-10', '2026-03-25', 25000.00, 25000.00, 'Open', 'Catering Event (Core)');

-- Initialize Budgets for the requested departments
INSERT IGNORE INTO fin_budgets (account_id, period_month, budget_amount) VALUES 
(5, DATE_FORMAT(CURRENT_DATE, '%Y-%m'), 100000.00), -- Core Budget
(6, DATE_FORMAT(CURRENT_DATE, '%Y-%m'), 85000.00),  -- HR Budget
(7, DATE_FORMAT(CURRENT_DATE, '%Y-%m'), 40000.00);  -- Logistics Budget