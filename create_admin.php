<?php
/**
 * One-time script to create a new admin user with a securely hashed password.
 *
 * INSTRUCTIONS:
 * 1. Change the $email and $password variables below to your desired credentials.
 * 2. Place this file in your /finance/ directory.
 * 3. Run it once by navigating to http://localhost/finance/create_admin.php in your browser.
 * 4. DELETE THIS FILE IMMEDIATELY AFTER USE FOR SECURITY.
 */

require_once 'db.php';

// --- SET YOUR ADMIN CREDENTIALS HERE ---
$email = 'gweens@example.com';
$password = 'securepassword';
$full_name = 'Finance Admin';
// -----------------------------------------

// Validation
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    die("Invalid email format.");
}
if (strlen($password) < 8) {
    die("Password must be at least 8 characters long.");
}

$password_hash = password_hash($password, PASSWORD_DEFAULT);

try {
    $stmt = $pdo->prepare("INSERT INTO fin_admins (email, password_hash, full_name) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), full_name = VALUES(full_name)");
    $stmt->execute([$email, $password_hash, $full_name]);
    echo "Admin user '{$email}' has been created or updated successfully. Please delete this file now.";
} catch (Exception $e) {
    error_log("Create admin error: " . $e->getMessage());
    echo "Failed to create admin user.";
}