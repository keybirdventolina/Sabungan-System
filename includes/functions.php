<?php
// Utility functions

function formatMoney($amount) {
    return '₱' . number_format($amount, 2);
}

function generateBetNumber() {
    return 'BET-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -6));
}

function generateReferenceNumber() {
    return 'REF-' . date('YmdHis') . '-' . strtoupper(substr(uniqid(), -4));
}

function sanitizeInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

function calculatePayout($betAmount, $odds) {
    return $betAmount * $odds;
}

function getStatusBadgeClass($status) {
    $classes = [
        'active' => 'bg-success',
        'inactive' => 'bg-secondary',
        'pending' => 'bg-warning',
        'open' => 'bg-primary',
        'closed' => 'bg-danger',
        'completed' => 'bg-success',
        'cancelled' => 'bg-dark',
        'won' => 'bg-success',
        'lost' => 'bg-danger',
        'upcoming' => 'bg-info',
        'ongoing' => 'bg-primary'
    ];
    
    return $classes[$status] ?? 'bg-secondary';
}

function formatDateTime($datetime) {
    return date('M d, Y h:i A', strtotime($datetime));
}

function formatDate($date) {
    return date('M d, Y', strtotime($date));
}

function redirect($url) {
    header("Location: $url");
    exit();
}

function showAlert($message, $type = 'info') {
    return '<div class="alert alert-' . $type . ' alert-dismissible fade show" role="alert">
                ' . $message . '
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>';
}

function getTellerBalance($conn, $tellerId) {
    $stmt = $conn->prepare("SELECT current_balance FROM teller_balance WHERE teller_id = ?");
    $stmt->execute([$tellerId]);
    $result = $stmt->fetch();
    return $result ? $result['current_balance'] : 0;
}

function updateTellerBalance($conn, $tellerId, $amount, $type = 'add') {
    // Get current balance
    $balance = getTellerBalance($conn, $tellerId);
    
    // Calculate new balance
    $newBalance = ($type === 'add') ? $balance + $amount : $balance - $amount;
    
    // Update or insert balance
    $stmt = $conn->prepare("
        INSERT INTO teller_balance (teller_id, current_balance) 
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE current_balance = ?
    ");
    return $stmt->execute([$tellerId, $newBalance, $newBalance]);
}
?>
