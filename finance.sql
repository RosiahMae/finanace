CREATE DATABASE IF NOT EXISTS gweens_finance_db;
USE gweens_finance_db;

-- 1. FINANCE ADMIN TABLE (NEW)
CREATE TABLE IF NOT EXISTS fin_admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(150) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 2. CHART OF ACCOUNTS (COA)
CREATE TABLE IF NOT EXISTS fin_accounts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    account_code VARCHAR(20) UNIQUE NOT NULL,
    account_name VARCHAR(100) NOT NULL,
    account_type ENUM('Asset', 'Liability', 'Equity', 'Revenue', 'Expense') NOT NULL
);

-- 3. CONTACTS (Customers for AR, Suppliers for AP)
CREATE TABLE IF NOT EXISTS fin_contacts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    contact_type ENUM('Customer', 'Supplier') NOT NULL,
    contact_name VARCHAR(150) NOT NULL,
    email VARCHAR(100) NULL,
    phone VARCHAR(50) NULL
);

-- 4. ACCOUNTS PAYABLE / RECEIVABLE (Invoices & Bills)
CREATE TABLE IF NOT EXISTS fin_invoices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    invoice_number VARCHAR(50) UNIQUE NOT NULL,
    contact_id INT NOT NULL,
    type ENUM('Receivable', 'Payable') NOT NULL, 
    issue_date DATE NOT NULL,
    due_date DATE NOT NULL,
    total_amount DECIMAL(12,2) NOT NULL CHECK (total_amount > 0),
    balance_due DECIMAL(12,2) NOT NULL CHECK (balance_due >= 0),
    status ENUM('Draft', 'Open', 'Paid', 'Overdue') DEFAULT 'Open',
    description VARCHAR(500),
    FOREIGN KEY (contact_id) REFERENCES fin_contacts(id) ON DELETE RESTRICT
);

-- 5. COLLECTIONS & DISBURSEMENTS (Cash IN / Cash OUT)
CREATE TABLE IF NOT EXISTS fin_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    transaction_type ENUM('Collection', 'Disbursement') NOT NULL,
    invoice_id INT NULL, 
    account_id INT NOT NULL, 
    amount DECIMAL(12,2) NOT NULL CHECK (amount > 0),
    transaction_date DATE NOT NULL,
    payment_method VARCHAR(50) DEFAULT 'Cash',
    reference_no VARCHAR(100),
    description VARCHAR(255) NOT NULL,
    FOREIGN KEY (invoice_id) REFERENCES fin_invoices(id) ON DELETE SET NULL,
    FOREIGN KEY (account_id) REFERENCES fin_accounts(id)
);

-- 6. GENERAL LEDGER (Journal Entries - Double Entry Engine)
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

-- 7. BUDGET MANAGEMENT
CREATE TABLE IF NOT EXISTS fin_budgets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    account_id INT NOT NULL,
    period_month VARCHAR(7) NOT NULL, 
    budget_amount DECIMAL(12,2) NOT NULL CHECK (budget_amount >= 0),
    FOREIGN KEY (account_id) REFERENCES fin_accounts(id) ON DELETE CASCADE,
    UNIQUE KEY unique_budget (account_id, period_month)
);

-- 8. AUDIT LOGS
CREATE TABLE IF NOT EXISTS fin_audit_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NOT NULL,
    action VARCHAR(255) NOT NULL,
    details TEXT,
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES fin_admins(id) ON DELETE CASCADE
);

-- Indexes for performance
CREATE INDEX idx_entry_date ON fin_journal_entries (entry_date);
CREATE INDEX idx_account_id ON fin_journal_lines (account_id);
CREATE INDEX idx_transaction_date ON fin_transactions (transaction_date);
CREATE INDEX idx_invoice_due ON fin_invoices (due_date);
CREATE INDEX idx_contact_type ON fin_contacts (contact_type);
CREATE INDEX idx_audit_admin ON fin_audit_logs (admin_id);
CREATE INDEX idx_audit_date ON fin_audit_logs (created_at);

-- ==========================================
-- INSERT INITIAL SETUP DATA
-- ==========================================

-- Standard Chart of Accounts
INSERT IGNORE INTO fin_accounts (account_code, account_name, account_type) VALUES 
('1000', 'Cash on Hand / Bank', 'Asset'),
('1200', 'Accounts Receivable', 'Asset'),
('1500', 'Inventory', 'Asset'),
('2000', 'Accounts Payable', 'Liability'),
('3000', 'Owner Equity', 'Equity'),
('4000', 'Sales Revenue', 'Revenue'),
('5000', 'Cost of Goods Sold (Ingredients)', 'Expense'),
('5100', 'Payroll Expense', 'Expense'),
('5200', 'Rent & Utilities Expense', 'Expense'),
('5300', 'Marketing Expense', 'Expense');

-- Mock Contacts
INSERT IGNORE INTO fin_contacts (id, contact_type, contact_name) VALUES 
(1, 'Supplier', 'Manila Coffee Roasters Inc.'),
(2, 'Supplier', 'Premium Flour & Sugar Co.'),
(3, 'Customer', 'TechCorp Inc. (Corporate Catering)');