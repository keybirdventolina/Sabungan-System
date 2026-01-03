<?php
$pageTitle = 'Fight Results';
require_once '../config/database.php';
require_once '../config/session.php';
require_once '../includes/functions.php';

requireRole('admin');

$db = new Database();
$conn = $db->getConnection();

// Get fight_id from URL
$fight_id = isset($_GET['fight_id']) ? $_GET['fight_id'] : null;

// Handle result declaration
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'declare_winner') {
    $conn->beginTransaction();
    try {
        $fight_id = $_POST['fight_id'];
        $winner = $_POST['winner'];
        
        // Get fight details
        $stmt = $conn->prepare("SELECT * FROM fights WHERE id = ?");
        $stmt->execute([$fight_id]);
        $fight = $stmt->fetch();
        
        if (!$fight) {
            throw new Exception("Fight not found!");
        }
        
        // Update fight with winner
        $stmt = $conn->prepare("
            UPDATE fights 
            SET winner = ?, status = 'completed', fight_end_time = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$winner, $fight_id]);
        
        // Get all bets for this fight
        $stmt = $conn->prepare("SELECT * FROM bets WHERE fight_id = ? AND status = 'pending'");
        $stmt->execute([$fight_id]);
        $bets = $stmt->fetchAll();
        
        foreach ($bets as $bet) {
            if ($bet['bet_on'] === $winner) {
                // Winner - pay out
                $actual_payout = $bet['potential_payout'];
                
                // Update bet status
                $stmt = $conn->prepare("
                    UPDATE bets 
                    SET status = 'won', actual_payout = ?
                    WHERE id = ?
                ");
                $stmt->execute([$actual_payout, $bet['id']]);
                
                // Update teller balance
                updateTellerBalance($conn, $bet['teller_id'], $actual_payout, 'add');
                
                // Record payout transaction
                $stmt = $conn->prepare("
                    INSERT INTO transactions (transaction_type, reference_id, user_id, amount, description) 
                    VALUES ('payout', ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $bet['id'],
                    $bet['teller_id'],
                    $actual_payout,
                    "Payout for bet: {$bet['bet_number']}"
                ]);
                
                // Update teller stats
                $stmt = $conn->prepare("
                    UPDATE teller_balance 
                    SET total_payouts_given = total_payouts_given + ?
                    WHERE teller_id = ?
                ");
                $stmt->execute([$actual_payout, $bet['teller_id']]);
                
            } else {
                // Loser - mark as lost
                $stmt = $conn->prepare("UPDATE bets SET status = 'lost' WHERE id = ?");
                $stmt->execute([$bet['id']]);
            }
        }
        
        // Calculate total bets
        $stmt = $conn->prepare("SELECT COALESCE(SUM(bet_amount), 0) as total FROM bets WHERE fight_id = ?");
        $stmt->execute([$fight_id]);
        $total_bets = $stmt->fetch()['total'];
        
        // Insert into fight results
        $stmt = $conn->prepare("
            INSERT INTO fight_results (fight_id, event_id, fight_number, winner, meron_name, wala_name, total_bets) 
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $fight_id,
            $fight['event_id'],
            $fight['fight_number'],
            $winner,
            $fight['meron_name'],
            $fight['wala_name'],
            $total_bets
        ]);
        
        $conn->commit();
        $success = "Fight result declared successfully! Winner: " . strtoupper($winner);
        
    } catch (Exception $e) {
        $conn->rollBack();
        $error = "Error: " . $e->getMessage();
    }
}

// Get closed fights waiting for results
$stmt = $conn->query("
    SELECT f.*, e.event_name,
           (SELECT COUNT(*) FROM bets WHERE fight_id = f.id) as total_bets,
           (SELECT COALESCE(SUM(bet_amount), 0) FROM bets WHERE fight_id = f.id) as total_bet_amount
    FROM fights f
    JOIN events e ON f.event_id = e.id
    WHERE f.status = 'closed'
    ORDER BY f.fight_number DESC
");
$pending_results = $stmt->fetchAll();

// Get completed fights with results
$stmt = $conn->query("
    SELECT fr.*, e.event_name
    FROM fight_results fr
    JOIN events e ON fr.event_id = e.id
    ORDER BY fr.completed_at DESC
    LIMIT 50
");
$completed_results = $stmt->fetchAll();

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
?>

<?php if (isset($success)): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <?php echo $success; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if (isset($error)): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <?php echo $error; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<h4 class="mb-4">Fight Results Management</h4>

<!-- Pending Results -->
<?php if (count($pending_results) > 0): ?>
<div class="table-container mb-4">
    <h5 class="mb-3">Pending Results - Declare Winner</h5>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Fight #</th>
                    <th>Event</th>
                    <th>Meron vs Wala</th>
                    <th>Total Bets</th>
                    <th>Bet Amount</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($pending_results as $fight): ?>
                <tr>
                    <td><strong>#<?php echo $fight['fight_number']; ?></strong></td>
                    <td><?php echo $fight['event_name']; ?></td>
                    <td>
                        <span class="text-danger fw-bold"><?php echo $fight['meron_name']; ?></span> vs 
                        <span class="text-primary fw-bold"><?php echo $fight['wala_name']; ?></span>
                    </td>
                    <td><?php echo $fight['total_bets']; ?></td>
                    <td><?php echo formatMoney($fight['total_bet_amount']); ?></td>
                    <td>
                        <div class="btn-group">
                            <button class="btn btn-sm btn-danger" onclick="declareWinner(<?php echo $fight['id']; ?>, 'meron', '<?php echo $fight['fight_number']; ?>')">
                                <i class="bi bi-trophy"></i> MERON
                            </button>
                            <button class="btn btn-sm btn-primary" onclick="declareWinner(<?php echo $fight['id']; ?>, 'wala', '<?php echo $fight['fight_number']; ?>')">
                                <i class="bi bi-trophy"></i> WALA
                            </button>
                            <button class="btn btn-sm btn-success" onclick="declareWinner(<?php echo $fight['id']; ?>, 'draw', '<?php echo $fight['fight_number']; ?>')">
                                <i class="bi bi-trophy"></i> DRAW
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Completed Results -->
<div class="table-container">
    <h5 class="mb-3">Completed Fights History</h5>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Fight #</th>
                    <th>Event</th>
                    <th>Meron</th>
                    <th>Wala</th>
                    <th>Winner</th>
                    <th>Total Bets</th>
                    <th>Completed</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($completed_results as $result): ?>
                <tr>
                    <td><strong>#<?php echo $result['fight_number']; ?></strong></td>
                    <td><?php echo $result['event_name']; ?></td>
                    <td><span class="text-danger"><?php echo $result['meron_name']; ?></span></td>
                    <td><span class="text-primary"><?php echo $result['wala_name']; ?></span></td>
                    <td>
                        <?php if ($result['winner'] === 'meron'): ?>
                            <span class="badge bg-danger">MERON</span>
                        <?php elseif ($result['winner'] === 'wala'): ?>
                            <span class="badge bg-primary">WALA</span>
                        <?php else: ?>
                            <span class="badge bg-success">DRAW</span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo formatMoney($result['total_bets']); ?></td>
                    <td><?php echo formatDateTime($result['completed_at']); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Winner Declaration Form -->
<form id="winnerForm" method="POST" style="display: none;">
    <input type="hidden" name="action" value="declare_winner">
    <input type="hidden" name="fight_id" id="winner_fight_id">
    <input type="hidden" name="winner" id="winner_value">
</form>

<script>
function declareWinner(fightId, winner, fightNumber) {
    if (confirm(`Declare ${winner.toUpperCase()} as the winner of Fight #${fightNumber}?\n\nThis action will process all bet payouts and cannot be undone!`)) {
        document.getElementById('winner_fight_id').value = fightId;
        document.getElementById('winner_value').value = winner;
        document.getElementById('winnerForm').submit();
    }
}
</script>

<?php
require_once '../includes/sidebar-end.php';
require_once '../includes/footer.php';
?>
