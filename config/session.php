<?php
// Session configuration
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Base path for redirects
define('BASE_PATH', '/sabungan');

// Check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// Check user role
function hasRole($role) {
    return isset($_SESSION['role']) && $_SESSION['role'] === $role;
}

// Require login
function requireLogin() {
    if (!isLoggedIn()) {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
        $host = $_SERVER['HTTP_HOST'];
        // Redirect to teller login by default
        header('Location: ' . $protocol . $host . BASE_PATH . '/teller/login.php');
        exit();
    }
}

// Require specific role
function requireRole($role) {
    requireLogin();
    // Admins can access any page
    if ($_SESSION['role'] === 'admin') {
        return;
    }
    if (!hasRole($role)) {
        // Redirect to appropriate login based on current page location
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
        $host = $_SERVER['HTTP_HOST'];
        
        // If trying to access admin pages, redirect to admin login
        if (strpos($_SERVER['REQUEST_URI'], '/admin/') !== false) {
            header('Location: ' . $protocol . $host . BASE_PATH . '/admin/admin-login.php');
        } else {
            header('Location: ' . $protocol . $host . BASE_PATH . '/teller/login.php');
        }
        exit();
    }
}

// Get current user data
function getCurrentUser() {
    if (isLoggedIn()) {
        return [
            'id' => $_SESSION['user_id'],
            'username' => $_SESSION['username'],
            'full_name' => $_SESSION['full_name'],
            'role' => $_SESSION['role']
        ];
    }
    return null;
}
?>
