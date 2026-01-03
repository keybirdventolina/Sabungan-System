<?php
$pageTitle = 'Reports';
require_once '../config/database.php';
require_once '../config/session.php';
require_once '../includes/functions.php';

requireRole('admin');

$db = new Database();
$conn = $db->getConnection();

// Get date range from request
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-d');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');

// Overall Statistics
$stmt = $conn->prepare("
    SELECT 
        COUNT(DISTINCT e.id) as total_events,
        COUNT(DISTINCT f.id) as total_fights,
        COUNT(b.id) as total_bets,
        COALESCE(SUM(b.bet_amount), 0) as total_bet_amount,
        COALESCE(SUM(CASE WHEN b.status = 'won' THEN b.actual_payout ELSE 0 END), 0) as total_payouts,
        COALESCE(SUM(b.bet_amount) - SUM(CASE WHEN b.status = 'won' THEN b.actual_payout ELSE 0 END), 0) as net_revenue
    FROM events e
    LEFT JOIN fights f ON e.id = f.event_id
    LEFT JOIN bets b ON f.id = b.fight_id
    WHERE DATE(b.placed_at) BETWEEN ? AND ?
");
$stmt->execute([$start_date, $end_date]);
$overall = $stmt->fetch();

// Per Event Report
$stmt = $conn->prepare("
    SELECT 
        e.event_name,
        e.event_date,
        COUNT(DISTINCT f.id) as fights,
        COUNT(b.id) as bets,
        COALESCE(SUM(b.bet_amount), 0) as total_bets,
        COALESCE(SUM(CASE WHEN b.status = 'won' THEN b.actual_payout ELSE 0 END), 0) as payouts,
        COALESCE(SUM(b.bet_amount) - SUM(CASE WHEN b.status = 'won' THEN b.actual_payout ELSE 0 END), 0) as revenue
    FROM events e
    LEFT JOIN fights f ON e.id = f.event_id
    LEFT JOIN bets b ON f.id = b.fight_id
    WHERE DATE(e.event_date) BETWEEN ? AND ?
    GROUP BY e.id
    ORDER BY e.event_date DESC
");
$stmt->execute([$start_date, $end_date]);
$event_reports = $stmt->fetchAll();

// Per Teller Report
$stmt = $conn->prepare("
    SELECT 
        u.full_name,
        COUNT(b.id) as bets_count,
        COALESCE(SUM(b.bet_amount), 0) as collected,
        COALESCE(SUM(CASE WHEN b.status = 'won' THEN b.actual_payout ELSE 0 END), 0) as paid_out,
        tb.current_balance
    FROM users u
    LEFT JOIN bets b ON u.id = b.teller_id AND DATE(b.placed_at) BETWEEN ? AND ?
    LEFT JOIN teller_balance tb ON u.id = tb.teller_id
    WHERE u.role = 'teller'
    GROUP BY u.id
    ORDER BY collected DESC
");
$stmt->execute([$start_date, $end_date]);
$teller_reports = $stmt->fetchAll();

// Win Rate Statistics
$stmt = $conn->prepare("
    SELECT 
        winner,
        COUNT(*) as wins,
        COALESCE(SUM(total_bets), 0) as total_amount
    FROM fight_results
    WHERE DATE(completed_at) BETWEEN ? AND ?
    GROUP BY winner
");
$stmt->execute([$start_date, $end_date]);
$win_stats = $stmt->fetchAll(PDO::FETCH_GROUP|PDO::FETCH_UNIQUE);

// Get all events for export dropdown
$stmt = $conn->prepare("SELECT id, event_name, event_date FROM events ORDER BY event_date DESC");
$stmt->execute();
$all_events = $stmt->fetchAll();

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
?>

<h4 class="mb-4">Reports & Analytics</h4>

<!-- Export Reports Section -->
<div class="table-container mb-4">
    <h5 class="mb-3"><i class="fas fa-file-excel"></i> Export Reports</h5>
    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label">Select Event</label>
            <select id="export_event_id" class="form-select">
                <option value="">-- Select Event --</option>
                <?php foreach ($all_events as $event): ?>
                    <option value="<?php echo $event['id']; ?>">
                        <?php echo $event['event_name'] . ' (' . date('M d, Y', strtotime($event['event_date'])) . ')'; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-6">
            <label class="form-label">Date Range (for some reports)</label>
            <div class="input-group">
                <input type="date" id="export_date_from" class="form-control" value="<?php echo $start_date; ?>">
                <span class="input-group-text">to</span>
                <input type="date" id="export_date_to" class="form-control" value="<?php echo $end_date; ?>">
            </div>
        </div>
    </div>
    <div class="row g-2 mt-3">
        <div class="col-md-3">
            <button onclick="exportReport('event_summary')" class="btn btn-success w-100">
                <i class="fas fa-file-excel"></i> Event Summary
            </button>
        </div>
        <div class="col-md-3">
            <button onclick="exportReport('bet_summary')" class="btn btn-success w-100">
                <i class="fas fa-file-excel"></i> Bet Summary
            </button>
        </div>
        <div class="col-md-3">
            <button onclick="exportReport('cash_summary')" class="btn btn-success w-100">
                <i class="fas fa-file-excel"></i> Cash Summary
            </button>
        </div>
        <div class="col-md-3">
            <button onclick="exportReport('fight_ggr')" class="btn btn-success w-100">
                <i class="fas fa-file-excel"></i> Fight GGR
            </button>
        </div>
        <div class="col-md-3">
            <button onclick="exportReport('bet_list_ggr')" class="btn btn-success w-100">
                <i class="fas fa-file-excel"></i> Bet List GGR
            </button>
        </div>
        <div class="col-md-3">
            <button onclick="exportReport('cash_transfer')" class="btn btn-info w-100">
                <i class="fas fa-file-excel"></i> Cash Transfer
            </button>
        </div>
        <div class="col-md-3">
            <button onclick="exportReport('transactions')" class="btn btn-info w-100">
                <i class="fas fa-file-excel"></i> Transactions
            </button>
        </div>
    </div>
</div>

<script>
function exportReport(reportType) {
    const eventId = document.getElementById('export_event_id').value;
    const dateFrom = document.getElementById('export_date_from').value;
    const dateTo = document.getElementById('export_date_to').value;
    
    // Check if event is required for this report type
    const eventRequiredReports = ['event_summary', 'bet_summary', 'cash_summary', 'fight_ggr', 'bet_list_ggr'];
    
    if (eventRequiredReports.includes(reportType) && !eventId) {
        alert('Please select an event first');
        return;
    }
    
    // Build URL
    let url = `export-reports.php?type=${reportType}`;
    
    if (eventId) {
        url += `&event_id=${eventId}`;
    }
    
    if (dateFrom && dateTo) {
        url += `&date_from=${dateFrom}&date_to=${dateTo}`;
    }
    
    // Open in new window to download
    window.location.href = url;
}
</script>

<!-- Date Filter -->
<div class="table-container mb-4">
    <h5 class="mb-3">Analytics Filter</h5>
    <form method="GET" class="row g-3">
        <div class="col-md-4">
            <label class="form-label">Start Date</label>
            <input type="date" name="start_date" class="form-control" value="<?php echo $start_date; ?>" required>
        </div>
        <div class="col-md-4">
            <label class="form-label">End Date</label>
            <input type="date" name="end_date" class="form-control" value="<?php echo $end_date; ?>" required>
        </div>
        <div class="col-md-4">
            <label class="form-label">&nbsp;</label>
            <div>
                <button type="submit" class="btn btn-primary">Generate Report</button>
            </div>
        </div>
    </form>
</div>

<!-- Overall Statistics -->
<div class="row mb-4">
    <div class="col-md-2">
        <div class="stat-card">
            <small class="text-muted">Events</small>
            <h3><?php echo $overall['total_events']; ?></h3>
        </div>
    </div>
    <div class="col-md-2">
        <div class="stat-card">
            <small class="text-muted">Fights</small>
            <h3><?php echo $overall['total_fights']; ?></h3>
        </div>
    </div>
    <div class="col-md-2">
        <div class="stat-card">
            <small class="text-muted">Total Bets</small>
            <h3><?php echo $overall['total_bets']; ?></h3>
        </div>
    </div>
    <div class="col-md-2">
        <div class="stat-card">
            <small class="text-muted">Bet Amount</small>
            <h4><?php echo formatMoney($overall['total_bet_amount']); ?></h4>
        </div>
    </div>
    <div class="col-md-2">
        <div class="stat-card">
            <small class="text-muted">Payouts</small>
            <h4><?php echo formatMoney($overall['total_payouts']); ?></h4>
        </div>
    </div>
    <div class="col-md-2">
        <div class="stat-card bg-success text-white">
            <small>Net Revenue</small>
            <h4><?php echo formatMoney($overall['net_revenue']); ?></h4>
        </div>
    </div>
</div>

<!-- Win Statistics -->
<div class="row mb-4">
    <div class="col-md-4">
        <div class="stat-card bg-danger text-white">
            <h5>MERON Wins</h5>
            <h2><?php echo $win_stats['meron']['wins'] ?? 0; ?></h2>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card bg-primary text-white">
            <h5>WALA Wins</h5>
            <h2><?php echo $win_stats['wala']['wins'] ?? 0; ?></h2>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card bg-success text-white">
            <h5>DRAW</h5>
            <h2><?php echo $win_stats['draw']['wins'] ?? 0; ?></h2>
        </div>
    </div>
</div>

<!-- Event Reports -->
<div class="table-container mb-4">
    <h5 class="mb-3">Event Performance</h5>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Event</th>
                    <th>Date</th>
                    <th>Fights</th>
                    <th>Bets</th>
                    <th>Total Bets</th>
                    <th>Payouts</th>
                    <th>Revenue</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($event_reports as $report): ?>
                <tr>
                    <td><?php echo $report['event_name']; ?></td>
                    <td><?php echo formatDate($report['event_date']); ?></td>
                    <td><?php echo $report['fights']; ?></td>
                    <td><?php echo $report['bets']; ?></td>
                    <td><?php echo formatMoney($report['total_bets']); ?></td>
                    <td><?php echo formatMoney($report['payouts']); ?></td>
                    <td class="fw-bold"><?php echo formatMoney($report['revenue']); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Teller Reports -->
<div class="table-container">
    <h5 class="mb-3">Teller Performance</h5>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Teller</th>
                    <th>Bets Count</th>
                    <th>Collected</th>
                    <th>Paid Out</th>
                    <th>Current Balance</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($teller_reports as $report): ?>
                <tr>
                    <td><?php echo $report['full_name']; ?></td>
                    <td><?php echo $report['bets_count']; ?></td>
                    <td><?php echo formatMoney($report['collected']); ?></td>
                    <td><?php echo formatMoney($report['paid_out']); ?></td>
                    <td><?php echo formatMoney($report['current_balance']); ?></td>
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
