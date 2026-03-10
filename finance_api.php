<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *'); 
header('Access-Control-Allow-Methods: POST, GET');

require_once 'db.php';

session_start();

$request_body = file_get_contents('php://input');
$data = json_decode($request_body, true) ?: $_POST;
$action = $_GET['action'] ?? $data['action'] ?? '';

/**
 * Check if admin is logged in
 */
function requireAuth() {
    if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
        echo json_encode(["status" => "error", "message" => "Unauthorized access."]);
        exit;
    }
}

/**
 * Log audit actions
 */
function logAudit($pdo, $action, $details = '') {
    if (!isset($_SESSION['admin_id'])) return; // Skip if no admin ID
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $stmt = $pdo->prepare("INSERT INTO fin_audit_logs (admin_id, action, details, ip_address) VALUES (?, ?, ?, ?)");
    $stmt->execute([$_SESSION['admin_id'], $action, $details, $ip]);
}

/**
 * Fetches the complete budget details for a single account in a specific month.
 *
 * @param PDO $pdo The database connection object.
 * @param int $account_id The ID of the account.
 * @param string $period_month The period in 'YYYY-MM' format.
 * @return array|false The budget details or false if not found.
 */
function get_budget_details($pdo, $account_id, $period_month) {
    $start_date = $period_month . '-01';
    $end_date = date('Y-m-t', strtotime($start_date));

    $stmt = $pdo->prepare("
        SELECT
            a.id as account_id,
            a.account_name,
            ? as period_month,
            COALESCE(b.budget_amount, 0.00) as budget_amount,
            COALESCE(j.actual_spend, 0.00) as actual_spend,
            CASE
                WHEN COALESCE(b.budget_amount, 0) > 0 THEN (COALESCE(j.actual_spend, 0) / b.budget_amount) * 100
                ELSE 0.00
            END as percentage_used
        FROM fin_accounts a
        LEFT JOIN fin_budgets b ON a.id = b.account_id AND b.period_month = ?
        LEFT JOIN (
            SELECT jl.account_id, SUM(jl.debit) as actual_spend
            FROM fin_journal_lines jl
            JOIN fin_journal_entries je ON jl.journal_entry_id = je.id
            WHERE je.entry_date BETWEEN ? AND ?
            GROUP BY jl.account_id
        ) j ON a.id = j.account_id
        WHERE a.id = ? AND a.account_type = 'Expense'
    ");
    $stmt->execute([$period_month, $period_month, $start_date, $end_date, $account_id]);
    return $stmt->fetch();
}

switch ($action) {

    // --- AUTHENTICATION ---
    case 'admin_login':
        $email = trim($data['email']);
        $password = $data['password'];
        $stmt = $pdo->prepare("SELECT * FROM fin_admins WHERE email = ?");
        $stmt->execute([$email]);
        $admin = $stmt->fetch();

        if ($admin && password_verify($password, $admin['password_hash'])) {
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_name'] = $admin['full_name'];
            $_SESSION['admin_id'] = $admin['id'];
            logAudit($pdo, 'Admin Login', "Email: $email");
            echo json_encode(["status" => "success", "admin" => ["name" => $admin['full_name']]]);
        } else {
            echo json_encode(["status" => "error", "message" => "Invalid credentials."]);
        }
        break;

    case 'check_session':
        if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
            echo json_encode(["status" => "success", "admin" => ["name" => $_SESSION['admin_name']]]);
        } else {
            echo json_encode(["status" => "error", "message" => "Not logged in."]);
        }
        break;

    case 'admin_logout':
        session_destroy();
        echo json_encode(["status" => "success"]);
        break;

    // --- DASHBOARD STATS ---
    case 'get_dashboard_stats':
        requireAuth();
        try {
            $cash_stmt = $pdo->query("SELECT SUM(l.debit) - SUM(l.credit) as balance FROM fin_journal_lines l JOIN fin_accounts a ON l.account_id = a.id WHERE a.account_code = '1000'");
            $cash_balance = $cash_stmt->fetchColumn() ?: 0;

            $ap_balance = $pdo->query("SELECT SUM(balance_due) FROM fin_invoices WHERE type = 'Payable' AND status IN ('Open', 'Overdue')")->fetchColumn() ?: 0;
            $ar_balance = $pdo->query("SELECT SUM(balance_due) FROM fin_invoices WHERE type = 'Receivable' AND status IN ('Open', 'Overdue')")->fetchColumn() ?: 0;

            echo json_encode(["status" => "success", "data" => ["cash_balance" => (float)$cash_balance, "ap_balance" => (float)$ap_balance, "ar_balance" => (float)$ar_balance]]);
        } catch (Exception $e) {
            error_log("Dashboard stats error: " . $e->getMessage());
            echo json_encode(["status" => "error", "message" => "An error occurred."]);
        }
        break;

    // --- DROPDOWNS ---
    case 'get_dropdown_data':
        requireAuth();
        $accounts = $pdo->query("SELECT * FROM fin_accounts ORDER BY account_code ASC")->fetchAll();
        $contacts = $pdo->query("SELECT * FROM fin_contacts ORDER BY contact_name ASC")->fetchAll();
        echo json_encode(["status" => "success", "data" => ["accounts" => $accounts, "contacts" => $contacts]]);
        break;

    // --- CONTACTS DIRECTORY ---
    case 'get_contacts':
        requireAuth();
        $stmt = $pdo->query("SELECT * FROM fin_contacts ORDER BY contact_type ASC, contact_name ASC");
        echo json_encode(["status" => "success", "data" => $stmt->fetchAll()]);
        break;

    case 'add_contact':
        requireAuth();
        try {
            // --- Input Validation ---
            if (empty($data['contact_name']) || empty($data['contact_type'])) {
                throw new Exception("Contact Name and Type are required.");
            }
            if (!in_array($data['contact_type'], ['Customer', 'Supplier'])) {
                throw new Exception("Invalid Contact Type.");
            }
            if (!empty($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Invalid email format.");
            }
            if (strlen($data['contact_name']) > 150) {
                throw new Exception("Contact name too long.");
            }

            $stmt = $pdo->prepare("INSERT INTO fin_contacts (contact_type, contact_name, email, phone) VALUES (?, ?, ?, ?)");
            $stmt->execute([$data['contact_type'], $data['contact_name'], $data['email'] ?? null, $data['phone'] ?? null]);
            logAudit($pdo, 'Add Contact', "Name: {$data['contact_name']}, Type: {$data['contact_type']}");
            echo json_encode(["status" => "success", "message" => "Contact added successfully."]);
        } catch (Exception $e) {
            error_log("Add contact error: " . $e->getMessage());
            echo json_encode(["status" => "error", "message" => "Failed to add contact."]);
        }
        break;

    // --- ACCOUNTS PAYABLE & RECEIVABLE (INVOICING) ---
    case 'get_invoices':
        requireAuth();
        $stmt = $pdo->query("SELECT i.*, c.contact_name FROM fin_invoices i JOIN fin_contacts c ON i.contact_id = c.id ORDER BY i.due_date ASC");
        echo json_encode(["status" => "success", "data" => $stmt->fetchAll()]);
        break;

    case 'add_invoice':
        requireAuth();
        try {
            // --- Input Validation ---
            if (empty($data['invoice_number']) || empty($data['contact_id']) || empty($data['type']) || empty($data['issue_date']) || empty($data['due_date']) || !isset($data['total_amount'])) {
                throw new Exception("Missing required invoice fields.");
            }
            if (!is_numeric($data['total_amount']) || $data['total_amount'] < 0) {
                throw new Exception("Total amount must be a non-negative number.");
            }
            if (!in_array($data['type'], ['Receivable', 'Payable'])) {
                throw new Exception("Invalid invoice type.");
            }
            if (strlen($data['invoice_number']) > 50) {
                throw new Exception("Invoice number too long.");
            }

            $stmt = $pdo->prepare("INSERT INTO fin_invoices (invoice_number, contact_id, type, issue_date, due_date, total_amount, balance_due, description, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Open')");
            $stmt->execute([
                $data['invoice_number'], 
                $data['contact_id'], 
                $data['type'], 
                $data['issue_date'], 
                $data['due_date'], 
                $data['total_amount'],
                $data['total_amount'], // Balance due starts as the total amount
                $data['description'] ?? ''
            ]);
            logAudit($pdo, 'Add Invoice', "Number: {$data['invoice_number']}, Type: {$data['type']}, Amount: {$data['total_amount']}");
            echo json_encode(["status" => "success"]);
        } catch (Exception $e) {
            error_log("Add invoice error: " . $e->getMessage());
            echo json_encode(["status" => "error", "message" => "Failed to add invoice."]);
        }
        break;

    // --- PROCESS TRANSACTION (COLLECTION / DISBURSEMENT) ---
    case 'process_transaction':
        requireAuth();
        try {
            // --- Input Validation ---
            if (empty($data['transaction_type']) || !isset($data['amount']) || empty($data['description'])) {
                throw new Exception("Transaction Type, Amount, and Description are required.");
            }
            if (!in_array($data['transaction_type'], ['Collection', 'Disbursement'])) {
                throw new Exception("Invalid Transaction Type.");
            }
            if (!is_numeric($data['amount']) || $data['amount'] <= 0) {
                throw new Exception("Transaction amount must be a positive number.");
            }
            if (empty($data['invoice_id']) && empty($data['account_id'])) {
                throw new Exception("Either an Invoice or an expense/revenue Account must be selected.");
            }
            if (strlen($data['description']) > 255) {
                throw new Exception("Description too long.");
            }

            // Improvement: Fetch system account IDs once to improve readability and reduce queries inside the transaction.
            $cash_account_id = $pdo->query("SELECT id FROM fin_accounts WHERE account_code = '1000'")->fetchColumn();
            $ar_account_id = $pdo->query("SELECT id FROM fin_accounts WHERE account_code = '1200'")->fetchColumn();
            $ap_account_id = $pdo->query("SELECT id FROM fin_accounts WHERE account_code = '2000'")->fetchColumn();

            $pdo->beginTransaction();
            
            $type = $data['transaction_type']; 
            $amount = (float)$data['amount'];
            $date = date('Y-m-d');
            $desc = $data['description'];
            $account_id = !empty($data['account_id']) ? $data['account_id'] : null; 
            $invoice_id = !empty($data['invoice_id']) ? $data['invoice_id'] : null;

            // FIX: If this is an invoice payment and no account is specified, assign the correct system account.
            if ($invoice_id && !$account_id) {
                if ($type === 'Collection') {
                    $account_id = $ar_account_id; // Accounts Receivable
                } else { // Disbursement
                    $account_id = $ap_account_id; // Accounts Payable
                }
            }

            // 1. Record Transaction
            $stmt = $pdo->prepare("INSERT INTO fin_transactions (transaction_type, invoice_id, account_id, amount, transaction_date, description) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$type, $invoice_id, $account_id, $amount, $date, $desc]);
            $trans_id = $pdo->lastInsertId();

            // 2. Update AP/AR Invoice Balance
            if ($invoice_id) {
                $inv = $pdo->prepare("SELECT balance_due, type FROM fin_invoices WHERE id = ? FOR UPDATE");
                $inv->execute([$invoice_id]);
                $invoice = $inv->fetch();
                
                $new_balance = $invoice['balance_due'] - $amount;
                $status = ($new_balance <= 0) ? 'Paid' : 'Open';
                
                $pdo->prepare("UPDATE fin_invoices SET balance_due = ?, status = ? WHERE id = ?")->execute([$new_balance, $status, $invoice_id]);
            }

            // 3. General Ledger Double Entry
            $pdo->prepare("INSERT INTO fin_journal_entries (entry_date, description, reference_type, reference_id) VALUES (?, ?, 'Transaction', ?)")->execute([$date, $desc, $trans_id]);
            $je_id = $pdo->lastInsertId();

            if ($type === 'Collection') {
                $credit_acc = $invoice_id ? $ar_account_id : $account_id; // Credit A/R for invoice payment, or another account for direct cash receipt.
                $pdo->prepare("INSERT INTO fin_journal_lines (journal_entry_id, account_id, debit, credit) VALUES (?, ?, ?, 0)")->execute([$je_id, $cash_account_id, $amount]); 
                $pdo->prepare("INSERT INTO fin_journal_lines (journal_entry_id, account_id, debit, credit) VALUES (?, ?, 0, ?)")->execute([$je_id, $credit_acc, $amount]); 
            } else if ($type === 'Disbursement') {
                $debit_acc = $invoice_id ? $ap_account_id : $account_id; // Debit A/P for bill payment, or another account for direct cash expense.
                $pdo->prepare("INSERT INTO fin_journal_lines (journal_entry_id, account_id, debit, credit) VALUES (?, ?, ?, 0)")->execute([$je_id, $debit_acc, $amount]); 
                $pdo->prepare("INSERT INTO fin_journal_lines (journal_entry_id, account_id, debit, credit) VALUES (?, ?, 0, ?)")->execute([$je_id, $cash_account_id, $amount]); 
            }

            $pdo->commit();
            logAudit($pdo, 'Process Transaction', "Type: {$type}, Amount: {$amount}, Description: {$desc}");
            echo json_encode(["status" => "success"]);
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Process transaction error: " . $e->getMessage());
            echo json_encode(["status" => "error", "message" => "Failed to process transaction."]);
        }
        break;

    // --- GENERAL LEDGER ---
    case 'get_gl':
        requireAuth();
        // Improvement: Added pagination for performance on large datasets.
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50; // Default 50 records per page
        $offset = ($page - 1) * $limit;

        // Get total records for pagination metadata
        $total_records = $pdo->query("SELECT COUNT(*) FROM fin_journal_lines")->fetchColumn();
        $total_pages = ceil($total_records / $limit);

        $stmt = $pdo->prepare("SELECT je.entry_date, je.description as je_desc, a.account_code, a.account_name, jl.debit, jl.credit FROM fin_journal_entries je JOIN fin_journal_lines jl ON je.id = jl.journal_entry_id JOIN fin_accounts a ON jl.account_id = a.id ORDER BY je.entry_date DESC, je.id DESC, jl.debit DESC LIMIT :limit OFFSET :offset");
        $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindParam(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        
        echo json_encode([
            "status" => "success", 
            "data" => $stmt->fetchAll(),
            "pagination" => [
                "total_records" => (int)$total_records,
                "total_pages" => (int)$total_pages,
                "current_page" => $page
            ]
        ]);
        break;

    // --- BUDGET MANAGEMENT ---
    case 'get_budgets':
        requireAuth();
        // Improvement: The query now shows all expense accounts for a given month, making the page useful even without budgets set.
        $month = $_GET['month'] ?? date('Y-m');
        $start_date = $month . '-01';
        $end_date = date('Y-m-t', strtotime($start_date));

        $stmt = $pdo->prepare("
            SELECT
                a.id as account_id,
                a.account_name,
                ? as period_month,
                COALESCE(b.budget_amount, 0.00) as budget_amount,
                COALESCE(j.actual_spend, 0.00) as actual_spend,
                -- FIX: Safely calculate percentage used to prevent division by zero (NaN%)
                CASE
                    WHEN COALESCE(b.budget_amount, 0) > 0 THEN (COALESCE(j.actual_spend, 0) / b.budget_amount) * 100
                    ELSE 0.00
                END as percentage_used
            FROM
                fin_accounts a
            LEFT JOIN
                fin_budgets b ON a.id = b.account_id AND b.period_month = ?
            LEFT JOIN
                (SELECT
                    jl.account_id,
                    SUM(jl.debit) as actual_spend -- Performance: Use BETWEEN instead of DATE_FORMAT
                FROM
                    fin_journal_lines jl
                JOIN
                    fin_journal_entries je ON jl.journal_entry_id = je.id
                WHERE
                    je.entry_date BETWEEN ? AND ?
                GROUP BY
                    jl.account_id
                ) j ON a.id = j.account_id
            WHERE
                a.account_type = 'Expense'
            ORDER BY
                a.account_name ASC;
        ");
        $stmt->execute([$month, $month, $start_date, $end_date]);
        echo json_encode(["status" => "success", "data" => $stmt->fetchAll()]);
        break;

    case 'add_budget':
        requireAuth();
        try {
            // Improvement: Added input validation for robustness.
            if (empty($data['account_id']) || empty($data['period_month']) || !isset($data['budget_amount'])) {
                throw new Exception("Account, Period, and Budget Amount are required.");
            }
            if (!preg_match('/^\d{4}-\d{2}$/', $data['period_month'])) {
                throw new Exception("Period must be in YYYY-MM format.");
            }
            if (!is_numeric($data['budget_amount']) || $data['budget_amount'] < 0) {
                throw new Exception("Budget amount must be a non-negative number.");
            }

            // Improvement: Ensure budgets are only set for expense accounts.
            $acc_stmt = $pdo->prepare("SELECT account_type FROM fin_accounts WHERE id = ?");
            $acc_stmt->execute([$data['account_id']]);
            $account = $acc_stmt->fetch();
            if (!$account || $account['account_type'] !== 'Expense') {
                throw new Exception("Budgets can only be set for 'Expense' type accounts.");
            }

            $account_id = $data['account_id'];
            $period_month = $data['period_month'];
            $budget_amount = (float)$data['budget_amount'];

            // 1. Insert or update the budget amount
            $stmt = $pdo->prepare("INSERT INTO fin_budgets (account_id, period_month, budget_amount) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE budget_amount = ?");
            $stmt->execute([$account_id, $period_month, $budget_amount, $budget_amount]);

            // 2. Revision: Fetch the complete, updated budget record using the new helper function for cleaner code.
            $updated_budget = get_budget_details($pdo, $account_id, $period_month);

            logAudit($pdo, 'Add Budget', "Account ID: {$account_id}, Month: {$period_month}, Amount: {$budget_amount}");
            echo json_encode([
                "status" => "success", "message" => "Budget successfully recorded.", "data" => $updated_budget
            ]);
        } catch (Exception $e) {
            error_log("Add budget error: " . $e->getMessage());
            echo json_encode(["status" => "error", "message" => "Failed to add budget."]);
        }
        break;

    // --- PROFIT & LOSS REPORT ---
    case 'generate_pl':
        requireAuth();
        try {
            $month = $data['month'] ?? date('Y-m');
            $start_date = $month . '-01';
            $end_date = date('Y-m-t', strtotime($start_date));

            // Improvement: Combined Revenue and Expense fetching into a single, more efficient query.
            $stmt = $pdo->prepare("
                SELECT 
                    a.account_name, 
                    a.account_type,
                    CASE 
                        WHEN a.account_type = 'Revenue' THEN SUM(jl.credit) - SUM(jl.debit)
                        WHEN a.account_type = 'Expense' THEN SUM(jl.debit) - SUM(jl.credit)
                        ELSE 0 
                    END as balance
                FROM fin_journal_lines jl
                JOIN fin_journal_entries je ON jl.journal_entry_id = je.id
                JOIN fin_accounts a ON jl.account_id = a.id
                WHERE a.account_type IN ('Revenue', 'Expense') AND je.entry_date BETWEEN ? AND ?
                GROUP BY a.id, a.account_name, a.account_type
                HAVING balance <> 0
            ");
            $stmt->execute([$start_date, $end_date]);
            $results = $stmt->fetchAll();

            // Process the combined results in PHP
            $revenues = [];
            $expenses = [];
            $total_rev = 0;
            $total_exp = 0;

            foreach ($results as $row) {
                if ($row['account_type'] == 'Revenue') {
                    $revenues[] = ['account_name' => $row['account_name'], 'balance' => $row['balance']];
                    $total_rev += (float)$row['balance'];
                } else {
                    $expenses[] = ['account_name' => $row['account_name'], 'balance' => $row['balance']];
                    $total_exp += (float)$row['balance'];
                }
            }
            $net_income = $total_rev - $total_exp;

            echo json_encode([
                "status" => "success", 
                "data" => [
                    "revenues" => $revenues,
                    "expenses" => $expenses,
                    "total_revenue" => (float)$total_rev,
                    "total_expense" => (float)$total_exp,
                    "net_income" => (float)$net_income
                ]
            ]);
        } catch (Exception $e) {
            error_log("Generate PL error: " . $e->getMessage());
            echo json_encode(["status" => "error", "message" => "Failed to generate report."]);
        }
        break;

    default:
        echo json_encode(["status" => "error", "message" => "Invalid action."]);
        break;
}
?>