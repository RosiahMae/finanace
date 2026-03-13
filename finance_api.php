<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Support preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

require_once 'db.php';

$request_body = file_get_contents('php://input');
$data = json_decode($request_body, true) ?: $_POST;
$action = $_GET['action'] ?? $data['action'] ?? '';

switch ($action) {

    case 'admin_login':
        $email = trim($data['email']);
        $password = $data['password'];
        $stmt = $pdo->prepare("SELECT * FROM fin_admins WHERE email = ?");
        $stmt->execute([$email]);
        $admin = $stmt->fetch();

        if ($admin && password_verify($password, $admin['password_hash'])) {
            echo json_encode(["status" => "success", "admin" => ["name" => $admin['full_name']]]);
        } else {
            $count = $pdo->query("SELECT COUNT(*) FROM fin_admins")->fetchColumn();
            if ($count == 0) {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $pdo->prepare("INSERT INTO fin_admins (email, password_hash, full_name) VALUES (?, ?, 'Finance Manager')")->execute([$email, $hash]);
                echo json_encode(["status" => "success", "admin" => ["name" => "Finance Manager"]]);
            } else {
                echo json_encode(["status" => "error", "message" => "Invalid credentials."]);
            }
        }
        break;

    case 'get_dashboard_stats':
        try {
            $cash_balance = $pdo->query("SELECT SUM(l.debit) - SUM(l.credit) FROM fin_journal_lines l JOIN fin_accounts a ON l.account_id = a.id WHERE a.account_code = '1000'")->fetchColumn() ?: 0;
            $ap_balance = $pdo->query("SELECT SUM(balance_due) FROM fin_invoices WHERE type = 'Payable' AND status IN ('Open', 'Overdue')")->fetchColumn() ?: 0;
            $ar_balance = $pdo->query("SELECT SUM(balance_due) FROM fin_invoices WHERE type = 'Receivable' AND status IN ('Open', 'Overdue')")->fetchColumn() ?: 0;
            echo json_encode(["status" => "success", "data" => ["cash_balance" => (float)$cash_balance, "ap_balance" => (float)$ap_balance, "ar_balance" => (float)$ar_balance]]);
        } catch (Exception $e) { echo json_encode(["status" => "error", "message" => $e->getMessage()]); }
        break;

    case 'get_contacts':
        $stmt = $pdo->query("SELECT * FROM fin_contacts ORDER BY contact_type ASC, contact_name ASC");
        echo json_encode(["status" => "success", "data" => $stmt->fetchAll()]);
        break;

    case 'get_invoices':
        $stmt = $pdo->query("SELECT i.*, c.contact_name FROM fin_invoices i JOIN fin_contacts c ON i.contact_id = c.id ORDER BY i.due_date ASC");
        echo json_encode(["status" => "success", "data" => $stmt->fetchAll()]);
        break;

    // NEW: Fetch transaction history since manual creation is removed
    case 'get_transactions':
        $stmt = $pdo->query("
            SELECT t.*, a.account_name, i.invoice_number 
            FROM fin_transactions t 
            LEFT JOIN fin_accounts a ON t.account_id = a.id 
            LEFT JOIN fin_invoices i ON t.invoice_id = i.id 
            ORDER BY t.transaction_date DESC, t.id DESC
        ");
        echo json_encode(["status" => "success", "data" => $stmt->fetchAll()]);
        break;

    case 'process_transaction':
        try {
            $type = $data['transaction_type'] ?? '';
            $amount = max(0, (float)($data['amount'] ?? 0));
            $date = date('Y-m-d');
            $desc = trim($data['description'] ?? '');
            $account_id = !empty($data['account_id']) ? $data['account_id'] : null;
            $invoice_id = !empty($data['invoice_id']) ? $data['invoice_id'] : null;

            if ($amount <= 0) {
                throw new Exception('Amount must be greater than zero.');
            }

            $pdo->beginTransaction();

            if ($invoice_id) {
                $inv = $pdo->prepare("SELECT balance_due, status FROM fin_invoices WHERE id = ? FOR UPDATE");
                $inv->execute([$invoice_id]);
                $invoice = $inv->fetch();

                if (!$invoice) {
                    throw new Exception('Invoice not found.');
                }
                if ($invoice['status'] === 'Paid') {
                    throw new Exception('Invoice is already paid.');
                }
                if ($amount > $invoice['balance_due']) {
                    throw new Exception('Amount cannot exceed the balance due.');
                }

                if (empty($account_id)) {
                    $code = ($type === 'Collection') ? '1200' : '2000';
                    $acct = $pdo->prepare("SELECT id FROM fin_accounts WHERE account_code = ?");
                    $acct->execute([$code]);
                    $account_id = $acct->fetchColumn();
                }
            }

            if (empty($account_id)) {
                throw new Exception('Account information is required for this transaction.');
            }

            $stmt = $pdo->prepare("INSERT INTO fin_transactions (transaction_type, invoice_id, account_id, amount, transaction_date, description) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$type, $invoice_id, $account_id, $amount, $date, $desc]);
            $trans_id = $pdo->lastInsertId();

            if ($invoice_id) {
                $new_balance = $invoice['balance_due'] - $amount;
                $status = ($new_balance <= 0) ? 'Paid' : 'Open';
                $pdo->prepare("UPDATE fin_invoices SET balance_due = ?, status = ? WHERE id = ?")->execute([$new_balance, $status, $invoice_id]);
            }

            $cash_account = $pdo->query("SELECT id FROM fin_accounts WHERE account_code = '1000'")->fetchColumn();
            $pdo->prepare("INSERT INTO fin_journal_entries (entry_date, description, reference_type, reference_id) VALUES (?, ?, 'Transaction', ?)")->execute([$date, $desc, $trans_id]);
            $je_id = $pdo->lastInsertId();

            if ($type === 'Collection') {
                $pdo->prepare("INSERT INTO fin_journal_lines (journal_entry_id, account_id, debit, credit) VALUES (?, ?, ?, 0)")->execute([$je_id, $cash_account, $amount]);
                $pdo->prepare("INSERT INTO fin_journal_lines (journal_entry_id, account_id, debit, credit) VALUES (?, ?, 0, ?)")->execute([$je_id, $account_id, $amount]);
            } else if ($type === 'Disbursement') {
                $pdo->prepare("INSERT INTO fin_journal_lines (journal_entry_id, account_id, debit, credit) VALUES (?, ?, ?, 0)")->execute([$je_id, $account_id, $amount]);
                $pdo->prepare("INSERT INTO fin_journal_lines (journal_entry_id, account_id, debit, credit) VALUES (?, ?, 0, ?)")->execute([$je_id, $cash_account, $amount]);
            }

            $pdo->commit();
            echo json_encode(["status" => "success"]);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(["status" => "error", "message" => $e->getMessage()]);
        }
        break;

    case 'get_gl':
        $stmt = $pdo->query("SELECT je.entry_date, je.description as je_desc, a.account_code, a.account_name, jl.debit, jl.credit FROM fin_journal_entries je JOIN fin_journal_lines jl ON je.id = jl.journal_entry_id JOIN fin_accounts a ON jl.account_id = a.id ORDER BY je.id DESC, jl.debit DESC");
        echo json_encode(["status" => "success", "data" => $stmt->fetchAll()]);
        break;

    case 'get_budgets':
        // Specifically fetches budgets for Core, HR, and Logistics
        $stmt = $pdo->query("
            SELECT b.*, a.account_name, 
                   COALESCE((SELECT SUM(debit) FROM fin_journal_lines jl 
                             JOIN fin_journal_entries je ON jl.journal_entry_id = je.id 
                             WHERE jl.account_id = b.account_id AND DATE_FORMAT(je.entry_date, '%Y-%m') = b.period_month), 0) as actual_spend 
            FROM fin_budgets b 
            JOIN fin_accounts a ON b.account_id = a.id 
            WHERE a.account_name IN ('Core Department Expense', 'HR Department Expense', 'Logistics Department Expense')
            ORDER BY b.period_month DESC
        ");
        echo json_encode(["status" => "success", "data" => $stmt->fetchAll()]);
        break;

    case 'generate_pl':
        try {
            $month = $data['month'] ?? date('Y-m'); 
            $rev_stmt = $pdo->prepare("SELECT a.account_name, SUM(jl.credit) - SUM(jl.debit) as balance FROM fin_journal_lines jl JOIN fin_journal_entries je ON jl.journal_entry_id = je.id JOIN fin_accounts a ON jl.account_id = a.id WHERE a.account_type = 'Revenue' AND DATE_FORMAT(je.entry_date, '%Y-%m') = ? GROUP BY a.id");
            $rev_stmt->execute([$month]);
            $revenues = $rev_stmt->fetchAll();

            $exp_stmt = $pdo->prepare("SELECT a.account_name, SUM(jl.debit) - SUM(jl.credit) as balance FROM fin_journal_lines jl JOIN fin_journal_entries je ON jl.journal_entry_id = je.id JOIN fin_accounts a ON jl.account_id = a.id WHERE a.account_type = 'Expense' AND DATE_FORMAT(je.entry_date, '%Y-%m') = ? GROUP BY a.id");
            $exp_stmt->execute([$month]);
            $expenses = $exp_stmt->fetchAll();

            $total_rev = array_sum(array_column($revenues, 'balance'));
            $total_exp = array_sum(array_column($expenses, 'balance'));
            $net_income = $total_rev - $total_exp;

            echo json_encode(["status" => "success", "data" => ["revenues" => $revenues, "expenses" => $expenses, "total_revenue" => (float)$total_rev, "total_expense" => (float)$total_exp, "net_income" => (float)$net_income]]);
        } catch (Exception $e) { echo json_encode(["status" => "error", "message" => $e->getMessage()]); }
        break;

    default:
        echo json_encode(["status" => "error", "message" => "Invalid action."]);
        break;
}
?>