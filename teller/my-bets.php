<?php
$pageTitle = 'My Bets';
require_once '../config/database.php';
require_once '../config/session.php';
require_once '../includes/functions.php';

requireRole('teller');

$db = new Database();
$conn = $db->getConnection();
$currentUser = getCurrentUser();

// Get filter parameters
$filter_status = isset($_GET['status']) ? $_GET['status'] : '';
$filter_date = isset($_GET['date']) ? $_GET['date'] : '';

// Build query
$query = "
    SELECT b.*, f.fight_number, f.meron_name, f.wala_name, f.winner, e.event_name
    FROM bets b
    JOIN fights f ON b.fight_id = f.id
    JOIN events e ON f.event_id = e.id
    WHERE b.teller_id = ?
";

$params = [$currentUser['id']];

if ($filter_status) {
    $query .= " AND b.status = ?";
    $params[] = $filter_status;
}

if ($filter_date) {
    $query .= " AND DATE(b.placed_at) = ?";
    $params[] = $filter_date;
}

$query .= " ORDER BY b.placed_at DESC LIMIT 200";

$stmt = $conn->prepare($query);
$stmt->execute($params);
$bets = $stmt->fetchAll();

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
?>

<h4 class="mb-4">My Bets</h4>

<!-- Filters -->
<div class="table-container mb-3">
    <form method="GET" class="row g-3">
        <div class="col-md-5">
            <label class="form-label">Status</label>
            <select name="status" class="form-select">
                <option value="">All Status</option>
                <option value="pending" <?php echo $filter_status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                <option value="won" <?php echo $filter_status === 'won' ? 'selected' : ''; ?>>Won</option>
                <option value="lost" <?php echo $filter_status === 'lost' ? 'selected' : ''; ?>>Lost</option>
                <option value="cancelled" <?php echo $filter_status === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
            </select>
        </div>
        <div class="col-md-5">
            <label class="form-label">Date</label>
            <input type="date" name="date" class="form-control" value="<?php echo $filter_date; ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label">&nbsp;</label>
            <div>
                <button type="submit" class="btn btn-primary w-100">Filter</button>
            </div>
        </div>
    </form>
</div>

<!-- Bets Table -->
<div class="table-container">
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Bet #</th>
                    <th>Event/Fight</th>
                    <th>Customer</th>
                    <th>Bet On</th>
                    <th>Amount</th>
                    <th>Potential Payout</th>
                    <th>Actual Payout</th>
                    <th>Status</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($bets as $bet): ?>
                <tr>
                    <td><strong><?php echo $bet['bet_number']; ?></strong></td>
                    <td>
                        <?php echo $bet['event_name']; ?><br>
                        <small class="text-muted">Fight #<?php echo $bet['fight_number']; ?></small>
                    </td>
                    <td><?php echo $bet['customer_name'] ?? '-'; ?></td>
                    <td>
                        <?php if ($bet['bet_on'] === 'meron'): ?>
                            <span class="badge bg-danger">MERON</span><br>
                            <small><?php echo $bet['meron_name']; ?></small>
                        <?php elseif ($bet['bet_on'] === 'wala'): ?>
                            <span class="badge bg-primary">WALA</span><br>
                            <small><?php echo $bet['wala_name']; ?></small>
                        <?php else: ?>
                            <span class="badge bg-success">DRAW</span>
                        <?php endif; ?>
                        <?php if ($bet['winner']): ?>
                            <br><small class="text-muted">Winner: <?php echo strtoupper($bet['winner']); ?></small>
                        <?php endif; ?>
                    </td>
                    <td><?php echo formatMoney($bet['bet_amount']); ?></td>
                    <td><?php echo formatMoney($bet['potential_payout']); ?></td>
                    <td>
                        <?php if ($bet['status'] === 'won'): ?>
                            <span class="text-success fw-bold"><?php echo formatMoney($bet['actual_payout']); ?></span>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="badge <?php echo getStatusBadgeClass($bet['status']); ?>">
                            <?php echo strtoupper($bet['status']); ?>
                        </span>
                    </td>
                    <td><?php echo formatDateTime($bet['placed_at']); ?></td>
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
