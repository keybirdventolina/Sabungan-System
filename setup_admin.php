<?php
// Setup Admin User Script
require_once 'config/database.php';

$db = new Database();
$conn = $db->getConnection();

// Generate proper password hash for "admin123"
$password = password_hash('admin123', PASSWORD_DEFAULT);

echo "<h2>Setting up admin user...</h2>";
echo "<p>Password hash: " . $password . "</p>";

try {
    // Delete existing admin if exists
    $stmt = $conn->prepare("DELETE FROM users WHERE username = 'admin'");
    $stmt->execute();
    
    // Insert new admin
    $stmt = $conn->prepare("
        INSERT INTO users (username, password, full_name, role, status) 
        VALUES ('admin', ?, 'System Administrator', 'admin', 'active')
    ");
    $stmt->execute([$password]);
    
    echo "<p style='color: green; font-weight: bold;'>✓ Admin user created successfully!</p>";
    echo "<p>Username: <strong>admin</strong></p>";
    echo "<p>Password: <strong>admin123</strong></p>";
    echo "<p><a href='login.php'>Go to Login Page</a></p>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}
?>
