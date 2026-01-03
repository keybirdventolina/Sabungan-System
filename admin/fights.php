<?php
$pageTitle = 'Fights Management';
require_once '../config/database.php';
require_once '../config/session.php';
require_once '../includes/functions.php';

requireRole('admin');

$db = new Database();
$conn = $db->getConnection();

// Get event_id from URL or default to latest
$event_id = isset($_GET['event_id']) ? $_GET['event_id'] : null;

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'create':
                $stmt = $conn->prepare("
                    INSERT INTO fights (event_id, fight_number, meron_name, wala_name, meron_odds, wala_odds, status) 
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $_POST['event_id'],
                    $_POST['fight_number'],
                    sanitizeInput($_POST['meron_name']),
                    sanitizeInput($_POST['wala_name']),
                    $_POST['meron_odds'],
                    $_POST['wala_odds'],
                    $_POST['status']
                ]);
                $success = "Fight created successfully!";
                break;
                
            case 'update':
                $stmt = $conn->prepare("
                    UPDATE fights 
                    SET fight_number = ?, meron_name = ?, wala_name = ?, meron_odds = ?, wala_odds = ?, status = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    $_POST['fight_number'],
                    sanitizeInput($_POST['meron_name']),
                    sanitizeInput($_POST['wala_name']),
                    $_POST['meron_odds'],
                    $_POST['wala_odds'],
                    $_POST['status'],
                    $_POST['fight_id']
                ]);
                $success = "Fight updated successfully!";
                break;
                
            case 'update_status':
                $stmt = $conn->prepare("UPDATE fights SET status = ? WHERE id = ?");
                $stmt->execute([$_POST['status'], $_POST['fight_id']]);
                
                if ($_POST['status'] === 'open') {
                    $stmt = $conn->prepare("UPDATE fights SET fight_start_time = NOW() WHERE id = ?");
                    $stmt->execute([$_POST['fight_id']]);
                }
                
                $success = "Fight status updated!";
                break;
        }
    }
}

// Get all events for dropdown
$stmt = $conn->query("SELECT * FROM events ORDER BY event_date DESC");
$events = $stmt->fetchAll();

// Get fights for selected event
$fights = [];
if ($event_id) {
    $stmt = $conn->prepare("
        SELECT f.*, e.event_name,
               (SELECT COUNT(*) FROM bets WHERE fight_id = f.id) as total_bets,
               (SELECT COALESCE(SUM(bet_amount), 0) FROM bets WHERE fight_id = f.id) as total_bet_amount
        FROM fights f
        JOIN events e ON f.event_id = e.id
        WHERE f.event_id = ?
        ORDER BY f.fight_number ASC
    ");
    $stmt->execute([$event_id]);
    $fights = $stmt->fetchAll();
}

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
?>

<?php if (isset($success)): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <?php echo $success; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4>Fights Management</h4>
    <div>
        <select class="form-select d-inline-block" style="width: auto;" onchange="window.location.href='fights.php?event_id=' + this.value">
            <option value="">Select Event</option>
            <?php foreach ($events as $event): ?>
                <option value="<?php echo $event['id']; ?>" <?php echo $event_id == $event['id'] ? 'selected' : ''; ?>>
                    <?php echo $event['event_name']; ?> - <?php echo formatDate($event['event_date']); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php if ($event_id): ?>
        <button class="btn btn-primary ms-2" data-bs-toggle="modal" data-bs-target="#addFightModal">
            <i class="bi bi-plus-circle"></i> Add Fight
        </button>
        <?php endif; ?>
    </div>
</div>

<?php if ($event_id && count($fights) > 0): ?>
<div class="table-container">
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Fight #</th>
                    <th>Meron</th>
                    <th>Odds</th>
                    <th>Wala</th>
                    <th>Odds</th>
                    <th>Status</th>
                    <th>Total Bets</th>
                    <th>Bet Amount</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($fights as $fight): ?>
                <tr>
                    <td><strong>#<?php echo $fight['fight_number']; ?></strong></td>
                    <td><span class="text-danger fw-bold"><?php echo $fight['meron_name']; ?></span></td>
                    <td><?php echo $fight['meron_odds']; ?></td>
                    <td><span class="text-primary fw-bold"><?php echo $fight['wala_name']; ?></span></td>
                    <td><?php echo $fight['wala_odds']; ?></td>
                    <td>
                        <span class="badge <?php echo getStatusBadgeClass($fight['status']); ?>">
                            <?php echo strtoupper($fight['status']); ?>
                        </span>
                    </td>
                    <td><?php echo $fight['total_bets']; ?></td>
                    <td><?php echo formatMoney($fight['total_bet_amount']); ?></td>
                    <td>
                        <div class="btn-group btn-group-sm">
                            <?php if ($fight['status'] === 'pending'): ?>
                            <button class="btn btn-success" onclick="updateStatus(<?php echo $fight['id']; ?>, 'open')">
                                <i class="bi bi-play-circle"></i> Open
                            </button>
                            <?php endif; ?>
                            
                            <?php if ($fight['status'] === 'open'): ?>
                            <button class="btn btn-warning" onclick="updateStatus(<?php echo $fight['id']; ?>, 'closed')">
                                <i class="bi bi-lock"></i> Close
                            </button>
                            <?php endif; ?>
                            
                            <?php if ($fight['status'] === 'closed'): ?>
                            <a href="results.php?fight_id=<?php echo $fight['id']; ?>" class="btn btn-info">
                                <i class="bi bi-trophy"></i> Result
                            </a>
                            <?php endif; ?>
                            
                            <button class="btn btn-secondary" onclick="editFight(<?php echo htmlspecialchars(json_encode($fight)); ?>)">
                                <i class="bi bi-pencil"></i>
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php elseif ($event_id): ?>
<div class="alert alert-info">
    No fights found for this event. Click "Add Fight" to create one.
</div>
<?php else: ?>
<div class="alert alert-info">
    Please select an event to view fights.
</div>
<?php endif; ?>

<!-- Add Fight Modal -->
<div class="modal fade" id="addFightModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="event_id" value="<?php echo $event_id; ?>">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Fight</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Fight Number</label>
                        <input type="number" name="fight_number" class="form-control" required>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label text-danger">Meron Name</label>
                                <input type="text" name="meron_name" class="form-control" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label text-danger">Meron Odds</label>
                                <input type="number" step="0.01" name="meron_odds" class="form-control" value="1.00" required>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label text-primary">Wala Name</label>
                                <input type="text" name="wala_name" class="form-control" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label text-primary">Wala Odds</label>
                                <input type="number" step="0.01" name="wala_odds" class="form-control" value="1.00" required>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select" required>
                            <option value="pending">Pending</option>
                            <option value="open">Open</option>
                            <option value="closed">Closed</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary">Create Fight</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Fight Modal -->
<div class="modal fade" id="editFightModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="fight_id" id="edit_fight_id">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Fight</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Fight Number</label>
                        <input type="number" name="fight_number" id="edit_fight_number" class="form-control" required>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label text-danger">Meron Name</label>
                                <input type="text" name="meron_name" id="edit_meron_name" class="form-control" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label text-danger">Meron Odds</label>
                                <input type="number" step="0.01" name="meron_odds" id="edit_meron_odds" class="form-control" required>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label text-primary">Wala Name</label>
                                <input type="text" name="wala_name" id="edit_wala_name" class="form-control" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label text-primary">Wala Odds</label>
                                <input type="number" step="0.01" name="wala_odds" id="edit_wala_odds" class="form-control" required>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" id="edit_status" class="form-select" required>
                            <option value="pending">Pending</option>
                            <option value="open">Open</option>
                            <option value="closed">Closed</option>
                            <option value="completed">Completed</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary">Update Fight</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Status Update Form -->
<form id="statusForm" method="POST" style="display: none;">
    <input type="hidden" name="action" value="update_status">
    <input type="hidden" name="fight_id" id="status_fight_id">
    <input type="hidden" name="status" id="status_value">
</form>

<script>
function editFight(fight) {
    document.getElementById('edit_fight_id').value = fight.id;
    document.getElementById('edit_fight_number').value = fight.fight_number;
    document.getElementById('edit_meron_name').value = fight.meron_name;
    document.getElementById('edit_wala_name').value = fight.wala_name;
    document.getElementById('edit_meron_odds').value = fight.meron_odds;
    document.getElementById('edit_wala_odds').value = fight.wala_odds;
    document.getElementById('edit_status').value = fight.status;
    new bootstrap.Modal(document.getElementById('editFightModal')).show();
}

function updateStatus(fightId, status) {
    if (confirm('Are you sure you want to ' + status + ' this fight?')) {
        document.getElementById('status_fight_id').value = fightId;
        document.getElementById('status_value').value = status;
        document.getElementById('statusForm').submit();
    }
}
</script>

<?php
require_once '../includes/sidebar-end.php';
require_once '../includes/footer.php';
?>
