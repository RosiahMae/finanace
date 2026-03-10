# Gween's Bake n Brew Finance System

A simple web-based financial management system for small businesses, built with PHP, MySQL, HTML, CSS, and JavaScript. Features double-entry bookkeeping, invoice management, budgeting, and reporting.

## Features

- **Authentication**: Secure admin login with session management.
- **Dashboard**: Real-time overview of cash, receivables, and payables.
- **Contacts Directory**: Manage customers and suppliers.
- **Invoice Management**: Create and track AR/AP invoices with payment processing.
- **Transaction Recording**: Log cash collections and disbursements.
- **General Ledger**: Automated double-entry accounting records.
- **Budget Control**: Set and monitor expense budgets.
- **Profit & Loss Reports**: Generate monthly income statements.
- **Audit Logging**: Tracks all sensitive actions for compliance.

## Requirements

- PHP 7.4 or higher
- MySQL 5.7 or higher
- XAMPP (for local development) or a web server with PHP/MySQL support
- Composer (optional, for dependencies)

## Installation

1. **Clone or Download**: Place the project files in your web server's root (e.g., `htdocs/finance` in XAMPP).

2. **Database Setup**:
   - Start MySQL in XAMPP.
   - Run the SQL script: `mysql -u root < finance.sql` (adjust path if needed).
   - This creates the database `gweens_finance_db` with tables and initial data.

3. **Create Admin User**:
   - Edit `create_admin.php` with your desired email, password, and name.
   - Run it via browser: `http://localhost/finance/create_admin.php`.
   - **Important**: Delete `create_admin.php` immediately after use for security.

4. **Configuration** (Optional but Recommended):
   - Create a `.env` file in the project root:
     ```
     DB_HOST=localhost
     DB_NAME=gweens_finance_db
     DB_USER=root
     DB_PASS=
     ```
   - Install `vlucas/phpdotenv` via Composer and update `db.php` to load it.

5. **Access the System**:
   - Open `http://localhost/finance/finance_admin.html` in your browser.
   - Log in with the admin credentials you created.

## Usage

### Login
- Enter your admin email and password.
- Session persists across browser refreshes.

### Dashboard
- View cash balance, AR, and AP summaries.
- Refresh stats with the button.

### Contacts
- Add customers (for receivables) or suppliers (for payables).
- View and manage the directory.

### Invoices
- Create invoices/bills for contacts.
- Process payments to update balances and ledger.

### Transactions
- Record direct cash in/out (e.g., POS sales).
- Select revenue/expense accounts.

### General Ledger
- View all journal entries with debits/credits.
- Paginated for performance.

### Budgets
- Set monthly budgets for expense accounts.
- Monitor actual vs. budgeted spending.

### Reports
- Generate P&L statements for selected months.

## API Endpoints

The system uses a REST-like API via `finance_api.php`. All requests are POST with JSON body. Requires authentication (session-based).

### Authentication
- `admin_login`: { email, password } → Logs in user.
- `check_session`: {} → Checks if logged in.
- `admin_logout`: {} → Logs out.

### Data Fetching
- `get_dashboard_stats`: {} → Returns cash, AR, AP balances.
- `get_dropdown_data`: {} → Returns accounts and contacts.
- `get_contacts`: {} → Lists all contacts.
- `get_invoices`: {} → Lists all invoices.
- `get_gl`: { page?, limit? } → Paginated GL entries.
- `get_budgets`: { month? } → Budget data for month.
- `generate_pl`: { month } → P&L report.

### Actions
- `add_contact`: { contact_type, contact_name, email?, phone? } → Adds contact.
- `add_invoice`: { type, invoice_number, contact_id, issue_date, due_date, total_amount, description } → Creates invoice.
- `process_transaction`: { transaction_type, amount, description, account_id?, invoice_id? } → Records transaction.
- `add_budget`: { account_id, period_month, budget_amount } → Sets budget.

### Response Format
```json
{
  "status": "success" | "error",
  "data": { ... },  // If success
  "message": "..."  // If error
}
```

## Security Notes

- All API endpoints require login.
- Passwords are hashed with `password_hash()`.
- Use HTTPS in production.
- Delete `create_admin.php` after setup.
- Regularly backup the database.

## Troubleshooting

- **Login fails**: Check admin credentials in DB.
- **DB connection error**: Verify MySQL is running and credentials are correct.
- **Blank page**: Ensure PHP errors are enabled (`error_reporting(E_ALL)` in php.ini).
- **Slow performance**: Check DB indexes; consider optimizing queries.

## Contributing

- Report issues or suggest features.
- Follow PHP/MySQL best practices.

## License

This project is for educational/personal use. No warranty provided.</content>
<parameter name="filePath">d:\xammp\htdocs\finance\README.md