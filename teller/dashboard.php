<?php
$pageTitle = 'Teller Dashboard';
require_once '../config/database.php';
require_once '../config/session.php';
require_once '../includes/functions.php';

requireRole('teller');

$db = new Database();
$conn = $db->getConnection();
$currentUser = getCurrentUser();

// Handle search
$search_query = '';
$search_results = [];
if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search_query = sanitizeInput($_GET['search']);
    
    $stmt = $conn->prepare("
        SELECT b.*, f.fight_number, f.meron_name, f.wala_name, e.event_name
        FROM bets b
        JOIN fights f ON b.fight_id = f.id
        JOIN events e ON f.event_id = e.id
        WHERE b.teller_id = ? AND (
            b.bet_number LIKE ? OR
            b.customer_name LIKE ? OR
            e.event_name LIKE ? OR
            CAST(f.fight_number AS CHAR) LIKE ? OR
            b.bet_on LIKE ?
        )
        ORDER BY b.placed_at DESC
        LIMIT 50
    ");
    $search_param = "%$search_query%";
    $stmt->execute([
        $currentUser['id'],
        $search_param,
        $search_param,
        $search_param,
        $search_param,
        $search_param
    ]);
    $search_results = $stmt->fetchAll();
}

// Get teller balance
$balance = getTellerBalance($conn, $currentUser['id']);

// Get today's statistics
$stmt = $conn->prepare("
    SELECT 
        COUNT(*) as total_bets,
        COALESCE(SUM(bet_amount), 0) as total_collected,
        COALESCE(SUM(CASE WHEN status = 'won' THEN actual_payout ELSE 0 END), 0) as total_payouts
    FROM bets 
    WHERE teller_id = ? AND DATE(placed_at) = CURDATE()
");
$stmt->execute([$currentUser['id']]);
$stats = $stmt->fetch();

// Get recent bets
$stmt = $conn->prepare("
    SELECT b.*, f.fight_number, f.meron_name, f.wala_name, e.event_name
    FROM bets b
    JOIN fights f ON b.fight_id = f.id
    JOIN events e ON f.event_id = e.id
    WHERE b.teller_id = ?
    ORDER BY b.placed_at DESC
    LIMIT 10
");
$stmt->execute([$currentUser['id']]);
$recent_bets = $stmt->fetchAll();

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
?>

<!-- Search Bar -->
<div class="search-bar-container mb-4">
    <form method="GET" action="" class="search-form">
        <div class="input-group">
            <span class="input-group-text bg-white border-end-0">
                <i class="bi bi-search text-muted"></i>
            </span>
            <input type="text" 
                   name="search" 
                   class="form-control border-start-0" 
                   placeholder="Search bets by bet number, customer, event, fight number, or side..." 
                   value="<?php echo htmlspecialchars($search_query); ?>"
                   style="box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-search"></i> Search
            </button>
            <?php if (!empty($search_query)): ?>
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="bi bi-x-circle"></i> Clear
                </a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php if (!empty($search_query)): ?>
    <div class="alert alert-info">
        <i class="bi bi-info-circle"></i> 
        Found <strong><?php echo count($search_results); ?></strong> result(s) for "<strong><?php echo htmlspecialchars($search_query); ?></strong>"
    </div>
    
    <?php if (count($search_results) > 0): ?>
        <div class="table-container mb-4">
            <h5>Search Results</h5>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Bet #</th>
                            <th>Event/Fight</th>
                            <th>Customer</th>
                            <th>Bet On</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($search_results as $bet): ?>
                        <tr>
                            <td><strong><?php echo $bet['bet_number']; ?></strong></td>
                            <td>
                                <?php echo $bet['event_name']; ?><br>
                                <small class="text-muted">Fight #<?php echo $bet['fight_number']; ?></small>
                            </td>
                            <td><?php echo $bet['customer_name'] ?? '-'; ?></td>
                            <td>
                                <?php if ($bet['bet_on'] === 'meron'): ?>
                                    <span class="badge bg-danger">MERON</span>
                                <?php elseif ($bet['bet_on'] === 'wala'): ?>
                                    <span class="badge bg-primary">WALA</span>
                                <?php else: ?>
                                    <span class="badge bg-success">DRAW</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo formatMoney($bet['bet_amount']); ?></td>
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
    <?php endif; ?>
<?php endif; ?>

<div class="row">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <small class="text-muted">Petty Cash Balance</small>
                    <h3><?php echo formatMoney($balance); ?></h3>
                </div>
                <div class="stat-card-icon bg-success text-white">
                    <i class="bi bi-wallet2"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <small class="text-muted">Today's Bets</small>
                    <h3><?php echo $stats['total_bets']; ?></h3>
                </div>
                <div class="stat-card-icon bg-primary text-white">
                    <i class="bi bi-ticket-detailed"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <small class="text-muted">Total Collected</small>
                    <h3><?php echo formatMoney($stats['total_collected']); ?></h3>
                </div>
                <div class="stat-card-icon bg-info text-white">
                    <i class="bi bi-cash-stack"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <small class="text-muted">Total Payouts</small>
                    <h3><?php echo formatMoney($stats['total_payouts']); ?></h3>
                </div>
                <div class="stat-card-icon bg-warning text-white">
                    <i class="bi bi-cash-coin"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row mt-4">
    <div class="col-md-12">
        <div class="table-container">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5>Recent Bets</h5>
                <a href="betting.php" class="btn btn-primary">
                    <i class="bi bi-plus-circle"></i> Place New Bet
                </a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Bet #</th>
                            <th>Fight</th>
                            <th>Bet On</th>
                            <th>Amount</th>
                            <th>Potential Payout</th>
                            <th>Status</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_bets as $bet): ?>
                        <tr>
                            <td><?php echo $bet['bet_number']; ?></td>
                            <td>
                                Fight #<?php echo $bet['fight_number']; ?><br>
                                <small class="text-muted"><?php echo $bet['event_name']; ?></small>
                            </td>
                            <td>
                                <?php if ($bet['bet_on'] === 'meron'): ?>
                                    <span class="badge bg-danger">MERON</span>
                                <?php elseif ($bet['bet_on'] === 'wala'): ?>
                                    <span class="badge bg-primary">WALA</span>
                                <?php else: ?>
                                    <span class="badge bg-success">DRAW</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo formatMoney($bet['bet_amount']); ?></td>
                            <td><?php echo formatMoney($bet['potential_payout']); ?></td>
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
    </div>
</div>

<?php
require_once '../includes/sidebar-end.php';
require_once '../includes/footer.php';
?>
