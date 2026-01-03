<?php
$pageTitle = 'Admin Dashboard';
require_once '../config/database.php';
require_once '../config/session.php';
require_once '../includes/functions.php';

requireRole('admin');

$db = new Database();
$conn = $db->getConnection();

// Handle search
$search_query = '';
$search_results = ['events' => [], 'fights' => [], 'transactions' => []];
if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search_query = sanitizeInput($_GET['search']);
    $search_param = "%$search_query%";
    
    // Search events
    $stmt = $conn->prepare("
        SELECT * FROM events 
        WHERE event_name LIKE ? OR location LIKE ?
        ORDER BY event_date DESC
        LIMIT 20
    ");
    $stmt->execute([$search_param, $search_param]);
    $search_results['events'] = $stmt->fetchAll();
    
    // Search fights
    $stmt = $conn->prepare("
        SELECT f.*, e.event_name 
        FROM fights f
        JOIN events e ON f.event_id = e.id
        WHERE CAST(f.fight_number AS CHAR) LIKE ? OR 
              f.meron_name LIKE ? OR 
              f.wala_name LIKE ? OR
              e.event_name LIKE ?
        ORDER BY f.created_at DESC
        LIMIT 20
    ");
    $stmt->execute([$search_param, $search_param, $search_param, $search_param]);
    $search_results['fights'] = $stmt->fetchAll();
    
    // Search transactions
    $stmt = $conn->prepare("
        SELECT t.*, u.full_name as user_name
        FROM transactions t
        LEFT JOIN users u ON t.user_id = u.id
        WHERE t.description LIKE ? OR u.full_name LIKE ? OR t.transaction_type LIKE ?
        ORDER BY t.created_at DESC
        LIMIT 20
    ");
    $stmt->execute([$search_param, $search_param, $search_param]);
    $search_results['transactions'] = $stmt->fetchAll();
}

// Get statistics
$stats = [];

// Total active events
$stmt = $conn->query("SELECT COUNT(*) as count FROM events WHERE status IN ('upcoming', 'ongoing')");
$stats['active_events'] = $stmt->fetch()['count'];

// Today's fights
$stmt = $conn->query("SELECT COUNT(*) as count FROM fights f 
                      JOIN events e ON f.event_id = e.id 
                      WHERE DATE(e.event_date) = CURDATE()");
$stats['today_fights'] = $stmt->fetch()['count'];

// Total tellers
$stmt = $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'teller' AND status = 'active'");
$stats['tellers'] = $stmt->fetch()['count'];

// Today's total bets
$stmt = $conn->query("SELECT COALESCE(SUM(bet_amount), 0) as total FROM bets WHERE DATE(placed_at) = CURDATE()");
$stats['today_bets'] = $stmt->fetch()['total'];

// Today's total payouts
$stmt = $conn->query("SELECT COALESCE(SUM(actual_payout), 0) as total FROM bets WHERE status = 'won' AND DATE(updated_at) = CURDATE()");
$stats['today_payouts'] = $stmt->fetch()['total'];

// Recent fights
$stmt = $conn->query("
    SELECT f.*, e.event_name, e.event_date 
    FROM fights f
    JOIN events e ON f.event_id = e.id
    ORDER BY f.created_at DESC
    LIMIT 10
");
$recent_fights = $stmt->fetchAll();

// Recent transactions
$stmt = $conn->query("
    SELECT t.*, u.full_name as user_name
    FROM transactions t
    LEFT JOIN users u ON t.user_id = u.id
    ORDER BY t.created_at DESC
    LIMIT 10
");
$recent_transactions = $stmt->fetchAll();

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
                   placeholder="Search events, fights, transactions, tellers..." 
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
        Search results for "<strong><?php echo htmlspecialchars($search_query); ?></strong>": 
        <?php echo count($search_results['events']); ?> event(s), 
        <?php echo count($search_results['fights']); ?> fight(s), 
        <?php echo count($search_results['transactions']); ?> transaction(s)
    </div>
    
    <?php if (count($search_results['events']) > 0): ?>
        <div class="table-container mb-4">
            <h5><i class="bi bi-calendar-event"></i> Events Found</h5>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Event Name</th>
                            <th>Location</th>
                            <th>Date</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($search_results['events'] as $event): ?>
                        <tr>
                            <td><strong><?php echo $event['event_name']; ?></strong></td>
                            <td><?php echo $event['location']; ?></td>
                            <td><?php echo formatDate($event['event_date']); ?></td>
                            <td>
                                <span class="badge <?php echo getStatusBadgeClass($event['status']); ?>">
                                    <?php echo strtoupper($event['status']); ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
    
    <?php if (count($search_results['fights']) > 0): ?>
        <div class="table-container mb-4">
            <h5><i class="bi bi-lightning"></i> Fights Found</h5>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Fight #</th>
                            <th>Event</th>
                            <th>Meron</th>
                            <th>Wala</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($search_results['fights'] as $fight): ?>
                        <tr>
                            <td><strong>#<?php echo $fight['fight_number']; ?></strong></td>
                            <td><?php echo $fight['event_name']; ?></td>
                            <td><?php echo $fight['meron_name'] ?? 'TBA'; ?></td>
                            <td><?php echo $fight['wala_name'] ?? 'TBA'; ?></td>
                            <td>
                                <span class="badge <?php echo getStatusBadgeClass($fight['status']); ?>">
                                    <?php echo strtoupper($fight['status']); ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
    
    <?php if (count($search_results['transactions']) > 0): ?>
        <div class="table-container mb-4">
            <h5><i class="bi bi-cash-stack"></i> Transactions Found</h5>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>User</th>
                            <th>Amount</th>
                            <th>Description</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($search_results['transactions'] as $trans): ?>
                        <tr>
                            <td><span class="badge bg-info"><?php echo strtoupper($trans['transaction_type']); ?></span></td>
                            <td><?php echo $trans['user_name'] ?? 'System'; ?></td>
                            <td><?php echo formatMoney($trans['amount']); ?></td>
                            <td><?php echo $trans['description']; ?></td>
                            <td><?php echo formatDateTime($trans['created_at']); ?></td>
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
                    <small class="text-muted">Active Events</small>
                    <h3><?php echo $stats['active_events']; ?></h3>
                </div>
                <div class="stat-card-icon bg-primary text-white">
                    <i class="bi bi-calendar-event"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <small class="text-muted">Today's Fights</small>
                    <h3><?php echo $stats['today_fights']; ?></h3>
                </div>
                <div class="stat-card-icon bg-success text-white">
                    <i class="bi bi-lightning"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <small class="text-muted">Active Tellers</small>
                    <h3><?php echo $stats['tellers']; ?></h3>
                </div>
                <div class="stat-card-icon bg-info text-white">
                    <i class="bi bi-people"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <small class="text-muted">Today's Revenue</small>
                    <h3><?php echo formatMoney($stats['today_bets'] - $stats['today_payouts']); ?></h3>
                </div>
                <div class="stat-card-icon bg-warning text-white">
                    <i class="bi bi-cash-stack"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row mt-4">
    <div class="col-md-6">
        <div class="table-container">
            <h5 class="mb-3">Recent Fights</h5>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Fight #</th>
                            <th>Event</th>
                            <th>Meron vs Wala</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_fights as $fight): ?>
                        <tr>
                            <td>#<?php echo $fight['fight_number']; ?></td>
                            <td><?php echo $fight['event_name']; ?></td>
                            <td>
                                <span class="text-danger"><?php echo $fight['meron_name'] ?? 'TBA'; ?></span> vs 
                                <span class="text-primary"><?php echo $fight['wala_name'] ?? 'TBA'; ?></span>
                            </td>
                            <td>
                                <span class="badge <?php echo getStatusBadgeClass($fight['status']); ?>">
                                    <?php echo strtoupper($fight['status']); ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <div class="col-md-6">
        <div class="table-container">
            <h5 class="mb-3">Recent Transactions</h5>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>User</th>
                            <th>Amount</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_transactions as $trans): ?>
                        <tr>
                            <td><span class="badge bg-secondary"><?php echo strtoupper($trans['transaction_type']); ?></span></td>
                            <td><?php echo $trans['user_name'] ?? 'N/A'; ?></td>
                            <td><?php echo formatMoney($trans['amount']); ?></td>
                            <td><?php echo formatDateTime($trans['created_at']); ?></td>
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
