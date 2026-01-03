<?php
// Setup First Teller Script - Quick teller account creation
require_once 'config/database.php';

$db = new Database();
$conn = $db->getConnection();

echo "<h2>Setting up teller accounts...</h2>";

// Create sample tellers
$tellers = [
    [
        'username' => 'teller1',
        'password' => 'teller123',
        'full_name' => 'Maria Santos'
    ],
    [
        'username' => 'teller2',
        'password' => 'teller123',
        'full_name' => 'Juan Cruz'
    ],
    [
        'username' => 'teller3',
        'password' => 'teller123',
        'full_name' => 'Ana Reyes'
    ]
];

try {
    foreach ($tellers as $teller) {
        // Check if teller already exists
        $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$teller['username']]);
        $existing = $stmt->fetch();
        
        if ($existing) {
            echo "<p style='color: orange;'>⚠ Teller '{$teller['username']}' already exists. Skipping...</p>";
            continue;
        }
        
        // Create teller
        $password = password_hash($teller['password'], PASSWORD_DEFAULT);
        $stmt = $conn->prepare("
            INSERT INTO users (username, password, full_name, role, status) 
            VALUES (?, ?, ?, 'teller', 'active')
        ");
        $stmt->execute([$teller['username'], $password, $teller['full_name']]);
        
        // Create teller balance
        $teller_id = $conn->lastInsertId();
        $stmt = $conn->prepare("INSERT INTO teller_balance (teller_id, current_balance) VALUES (?, 0)");
        $stmt->execute([$teller_id]);
        
        echo "<p style='color: green; font-weight: bold;'>✓ Teller created: {$teller['full_name']}</p>";
        echo "<p>Username: <strong>{$teller['username']}</strong> | Password: <strong>{$teller['password']}</strong></p>";
    }
    
    echo "<hr>";
    echo "<h3 style='color: green;'>Setup Complete!</h3>";
    echo "<p>You can now log in with any of the teller accounts created above.</p>";
    echo "<p><a href='login.php' style='padding: 10px 20px; background: #667eea; color: white; text-decoration: none; border-radius: 5px;'>Go to Login Page</a></p>";
    echo "<p style='margin-top: 20px;'><a href='admin/tellers.php'>Or manage tellers from Admin Panel</a></p>";
    
} catch (PDOException $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}
?>
