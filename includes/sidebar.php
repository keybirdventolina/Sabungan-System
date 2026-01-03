<?php
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

requireLogin();
$currentUser = getCurrentUser();
?>

<div class="sidebar">
    <div class="sidebar-header">
        <h4><i class="bi bi-trophy"></i> COCKFIGHT</h4>
        <small><?php echo strtoupper($currentUser['role']); ?> PANEL</small>
    </div>
    
    <div class="sidebar-menu">
        <?php if ($currentUser['role'] === 'admin'): ?>
            <a href="/sabungan/admin/dashboard.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : ''; ?>">
                <i class="bi bi-speedometer2"></i> Dashboard
            </a>
            <a href="/sabungan/admin/events.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'events.php' ? 'active' : ''; ?>">
                <i class="bi bi-calendar-event"></i> Events
            </a>
            <a href="/sabungan/admin/fights.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'fights.php' ? 'active' : ''; ?>">
                <i class="bi bi-lightning"></i> Fights
            </a>
            <a href="/sabungan/admin/odds-control.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'odds-control.php' ? 'active' : ''; ?>">
                <i class="bi bi-sliders"></i> Odds Control
            </a>
            <a href="/sabungan/admin/results.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'results.php' ? 'active' : ''; ?>">
                <i class="bi bi-trophy"></i> Fight Results
            </a>
            <a href="/sabungan/admin/transactions.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'transactions.php' ? 'active' : ''; ?>">
                <i class="bi bi-cash-stack"></i> Transactions
            </a>
            <a href="/sabungan/admin/tellers.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'tellers.php' ? 'active' : ''; ?>">
                <i class="bi bi-person-badge"></i> Teller Management
            </a>
            <a href="/sabungan/admin/staff.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'staff.php' ? 'active' : ''; ?>">
                <i class="bi bi-people"></i> Staff Management
            </a>
            <a href="/sabungan/admin/petty-cash.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'petty-cash.php' ? 'active' : ''; ?>">
                <i class="bi bi-wallet2"></i> Petty Cash
            </a>
            <a href="/sabungan/admin/reports.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'reports.php' ? 'active' : ''; ?>">
                <i class="bi bi-file-bar-graph"></i> Reports
            </a>
        <?php elseif ($currentUser['role'] === 'teller'): ?>
            <a href="/sabungan/teller/betting.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'betting.php' ? 'active' : ''; ?>">
                <i class="bi bi-ticket-detailed"></i> Place Bets
            </a>
            <a href="/sabungan/teller/dashboard.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : ''; ?>">
                <i class="bi bi-speedometer2"></i> Dashboard
            </a>
            <a href="/sabungan/teller/my-bets.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'my-bets.php' ? 'active' : ''; ?>">
                <i class="bi bi-list-check"></i> My Bets
            </a>
            <a href="/sabungan/teller/transactions.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'transactions.php' ? 'active' : ''; ?>">
                <i class="bi bi-receipt"></i> Transactions
            </a>
        <?php endif; ?>
        
        <?php if ($currentUser['role'] === 'admin'): ?>
            <a href="/sabungan/admin/logout.php">
                <i class="bi bi-box-arrow-right"></i> Logout
            </a>
        <?php else: ?>
            <a href="/sabungan/teller/logout.php">
                <i class="bi bi-box-arrow-right"></i> Logout
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="main-content">
    <div class="top-navbar">
        <div>
            <h5 class="mb-0"><?php echo $pageTitle ?? 'Dashboard'; ?></h5>
        </div>
        <div class="user-info">
            <i class="bi bi-person-circle"></i>
            <span><?php echo $currentUser['full_name']; ?></span>
        </div>
    </div>
    
    <div class="content-area">
