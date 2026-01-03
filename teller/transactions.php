<?php
$pageTitle = 'My Transactions';
require_once '../config/database.php';
require_once '../config/session.php';
require_once '../includes/functions.php';

requireRole('teller');

$db = new Database();
$conn = $db->getConnection();
$currentUser = getCurrentUser();

// Get transactions
$stmt = $conn->prepare("
    SELECT * FROM transactions 
    WHERE user_id = ?
    ORDER BY created_at DESC
    LIMIT 200
");
$stmt->execute([$currentUser['id']]);
$transactions = $stmt->fetchAll();

// Get today's summary
$stmt = $conn->prepare("
    SELECT 
        transaction_type,
        COUNT(*) as count,
        SUM(amount) as total
    FROM transactions
    WHERE user_id = ? AND DATE(created_at) = CURDATE()
    GROUP BY transaction_type
");
$stmt->execute([$currentUser['id']]);
$today_summary = $stmt->fetchAll(PDO::FETCH_GROUP|PDO::FETCH_UNIQUE);

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
?>

<h4 class="mb-4">My Transactions</h4>

<!-- Today's Summary -->
<div class="row mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <small class="text-muted">Bets Collected Today</small>
            <h4><?php echo formatMoney($today_summary['bet']['total'] ?? 0); ?></h4>
            <small><?php echo ($today_summary['bet']['count'] ?? 0) . ' transactions'; ?></small>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <small class="text-muted">Payouts Given Today</small>
            <h4><?php echo formatMoney($today_summary['payout']['total'] ?? 0); ?></h4>
            <small><?php echo ($today_summary['payout']['count'] ?? 0) . ' transactions'; ?></small>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <small class="text-muted">Petty Cash Received</small>
            <h4><?php echo formatMoney($today_summary['petty_cash']['total'] ?? 0); ?></h4>
            <small><?php echo ($today_summary['petty_cash']['count'] ?? 0) . ' transactions'; ?></small>
        </div>
    </div>
</div>

<!-- Transactions Table -->
<div class="table-container">
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Type</th>
                    <th>Amount</th>
                    <th>Description</th>
                    <th>Date & Time</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($transactions as $trans): ?>
                <tr>
                    <td>#<?php echo $trans['id']; ?></td>
                    <td>
                        <span class="badge bg-<?php 
                            echo $trans['transaction_type'] === 'bet' ? 'primary' : 
                                ($trans['transaction_type'] === 'payout' ? 'success' : 
                                ($trans['transaction_type'] === 'petty_cash' ? 'info' : 'warning')); 
                        ?>">
                            <?php echo strtoupper($trans['transaction_type']); ?>
                        </span>
                    </td>
                    <td class="fw-bold">
                        <?php 
                        $color = ($trans['transaction_type'] === 'bet') ? 'text-danger' : 'text-success';
                        echo '<span class="' . $color . '">' . formatMoney($trans['amount']) . '</span>';
                        ?>
                    </td>
                    <td><?php echo $trans['description']; ?></td>
                    <td><?php echo formatDateTime($trans['created_at']); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
require_once '../includes/sidebar-end.php';
require_once '../includes/footer.php';
?>
