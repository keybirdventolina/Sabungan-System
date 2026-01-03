<?php
$pageTitle = 'Transactions';
require_once '../config/database.php';
require_once '../config/session.php';
require_once '../includes/functions.php';

requireRole('admin');

$db = new Database();
$conn = $db->getConnection();

// Get filter parameters
$filter_type = isset($_GET['type']) ? $_GET['type'] : '';
$filter_date = isset($_GET['date']) ? $_GET['date'] : '';

// Build query
$query = "
    SELECT t.*, u.full_name as user_name
    FROM transactions t
    LEFT JOIN users u ON t.user_id = u.id
    WHERE 1=1
";

$params = [];

if ($filter_type) {
    $query .= " AND t.transaction_type = ?";
    $params[] = $filter_type;
}

if ($filter_date) {
    $query .= " AND DATE(t.created_at) = ?";
    $params[] = $filter_date;
}

$query .= " ORDER BY t.created_at DESC LIMIT 500";

$stmt = $conn->prepare($query);
$stmt->execute($params);
$transactions = $stmt->fetchAll();

// Get summary statistics
$stmt = $conn->query("
    SELECT 
        transaction_type,
        COUNT(*) as count,
        SUM(amount) as total
    FROM transactions
    WHERE DATE(created_at) = CURDATE()
    GROUP BY transaction_type
");
$daily_summary = $stmt->fetchAll(PDO::FETCH_GROUP|PDO::FETCH_UNIQUE);

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
?>

<h4 class="mb-4">Transactions</h4>

<!-- Summary Cards -->
<div class="row mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <small class="text-muted">Bets Today</small>
            <h4><?php echo formatMoney($daily_summary['bet']['total'] ?? 0); ?></h4>
            <small><?php echo ($daily_summary['bet']['count'] ?? 0) . ' transactions'; ?></small>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <small class="text-muted">Payouts Today</small>
            <h4><?php echo formatMoney($daily_summary['payout']['total'] ?? 0); ?></h4>
            <small><?php echo ($daily_summary['payout']['count'] ?? 0) . ' transactions'; ?></small>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <small class="text-muted">Petty Cash Today</small>
            <h4><?php echo formatMoney($daily_summary['petty_cash']['total'] ?? 0); ?></h4>
            <small><?php echo ($daily_summary['petty_cash']['count'] ?? 0) . ' transactions'; ?></small>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <small class="text-muted">Net Revenue Today</small>
            <h4><?php echo formatMoney(($daily_summary['bet']['total'] ?? 0) - ($daily_summary['payout']['total'] ?? 0)); ?></h4>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="table-container mb-3">
    <form method="GET" class="row g-3">
        <div class="col-md-4">
            <label class="form-label">Transaction Type</label>
            <select name="type" class="form-select">
                <option value="">All Types</option>
                <option value="bet" <?php echo $filter_type === 'bet' ? 'selected' : ''; ?>>Bet</option>
                <option value="payout" <?php echo $filter_type === 'payout' ? 'selected' : ''; ?>>Payout</option>
                <option value="petty_cash" <?php echo $filter_type === 'petty_cash' ? 'selected' : ''; ?>>Petty Cash</option>
                <option value="refund" <?php echo $filter_type === 'refund' ? 'selected' : ''; ?>>Refund</option>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">Date</label>
            <input type="date" name="date" class="form-control" value="<?php echo $filter_date; ?>">
        </div>
        <div class="col-md-4">
            <label class="form-label">&nbsp;</label>
            <div>
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="transactions.php" class="btn btn-secondary">Clear</a>
            </div>
        </div>
    </form>
</div>

<!-- Transactions Table -->
<div class="table-container">
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Type</th>
                    <th>User</th>
                    <th>Amount</th>
                    <th>Description</th>
                    <th>Date</th>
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
                    <td><?php echo $trans['user_name'] ?? 'N/A'; ?></td>
                    <td><?php echo formatMoney($trans['amount']); ?></td>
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
