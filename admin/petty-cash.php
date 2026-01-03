<?php
$pageTitle = 'Petty Cash Management';
require_once '../config/database.php';
require_once '../config/session.php';
require_once '../includes/functions.php';

requireRole('admin');

$db = new Database();
$conn = $db->getConnection();
$currentUser = getCurrentUser();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'allocate':
                $conn->beginTransaction();
                try {
                    $amount = floatval($_POST['amount']);
                    $teller_id = intval($_POST['teller_id']);
                    $reference_number = generateReferenceNumber();
                    
                    // Validate amount
                    if ($amount <= 0) {
                        throw new Exception("Amount must be greater than zero");
                    }
                    
                    // Get current balance before
                    $balanceBefore = getTellerBalance($conn, $teller_id);
                    
                    // Insert petty cash record
                    $stmt = $conn->prepare("
                        INSERT INTO petty_cash (teller_id, amount, transaction_type, reference_number, notes, processed_by) 
                        VALUES (?, ?, 'allocation', ?, ?, ?)
                    ");
                    $stmt->execute([
                        $teller_id,
                        $amount,
                        $reference_number,
                        sanitizeInput($_POST['notes']),
                        $currentUser['id']
                    ]);
                    
                    $petty_cash_id = $conn->lastInsertId();
                    
                    // Update teller balance - ensure it's added correctly
                    $newBalance = $balanceBefore + $amount;
                    $stmt = $conn->prepare("
                        INSERT INTO teller_balance (teller_id, current_balance) 
                        VALUES (?, ?)
                        ON DUPLICATE KEY UPDATE current_balance = current_balance + ?
                    ");
                    $stmt->execute([$teller_id, $amount, $amount]);
                    
                    // Verify the balance was updated
                    $balanceAfter = getTellerBalance($conn, $teller_id);
                    if ($balanceAfter != ($balanceBefore + $amount)) {
                        throw new Exception("Failed to update teller balance correctly");
                    }
                    
                    // Record transaction
                    $stmt = $conn->prepare("
                        INSERT INTO transactions (transaction_type, reference_id, user_id, amount, description) 
                        VALUES ('petty_cash', ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $petty_cash_id,
                        $teller_id,
                        $amount,
                        "Petty cash allocation: $reference_number"
                    ]);
                    
                    $conn->commit();
                    $success = "Petty cash of ₱" . number_format($amount, 2) . " allocated successfully! Reference: $reference_number (Balance: ₱" . number_format($balanceBefore, 2) . " → ₱" . number_format($balanceAfter, 2) . ")";
                } catch (Exception $e) {
                    $conn->rollBack();
                    $error = "Error: " . $e->getMessage();
                }
                break;
        }
    }
}

// Get all tellers
$stmt = $conn->query("
    SELECT u.id, u.username, u.full_name, 
           COALESCE(tb.current_balance, 0) as current_balance
    FROM users u
    LEFT JOIN teller_balance tb ON u.id = tb.teller_id
    WHERE u.role = 'teller' AND u.status = 'active'
    ORDER BY u.full_name
");
$tellers = $stmt->fetchAll();

// Get petty cash history
$stmt = $conn->query("
    SELECT pc.*, 
           t.full_name as teller_name,
           p.full_name as processed_by_name
    FROM petty_cash pc
    JOIN users t ON pc.teller_id = t.id
    LEFT JOIN users p ON pc.processed_by = p.id
    ORDER BY pc.created_at DESC
    LIMIT 50
");
$petty_cash_history = $stmt->fetchAll();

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

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4>Petty Cash Management</h4>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#allocateModal">
        <i class="bi bi-cash-coin"></i> Allocate Cash
    </button>
</div>

<!-- Teller Balances -->
<div class="row mb-4">
    <?php foreach ($tellers as $teller): ?>
    <div class="col-md-3">
        <div class="stat-card">
            <h6><?php echo $teller['full_name']; ?></h6>
            <h4><?php echo formatMoney($teller['current_balance']); ?></h4>
            <small class="text-muted">Current Balance</small>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Petty Cash History -->
<div class="table-container">
    <h5 class="mb-3">Transaction History</h5>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Teller</th>
                    <th>Type</th>
                    <th>Amount</th>
                    <th>Notes</th>
                    <th>Processed By</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($petty_cash_history as $pc): ?>
                <tr>
                    <td><?php echo $pc['reference_number']; ?></td>
                    <td><?php echo $pc['teller_name']; ?></td>
                    <td>
                        <span class="badge bg-<?php echo $pc['transaction_type'] === 'allocation' ? 'success' : 'warning'; ?>">
                            <?php echo strtoupper($pc['transaction_type']); ?>
                        </span>
                    </td>
                    <td><?php echo formatMoney($pc['amount']); ?></td>
                    <td><?php echo $pc['notes']; ?></td>
                    <td><?php echo $pc['processed_by_name']; ?></td>
                    <td><?php echo formatDateTime($pc['created_at']); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Allocate Cash Modal -->
<div class="modal fade" id="allocateModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="allocate">
                <div class="modal-header">
                    <h5 class="modal-title">Allocate Petty Cash</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Select Teller</label>
                        <select name="teller_id" class="form-select" required>
                            <option value="">Choose...</option>
                            <?php foreach ($tellers as $teller): ?>
                            <option value="<?php echo $teller['id']; ?>">
                                <?php echo $teller['full_name']; ?> - Current: <?php echo formatMoney($teller['current_balance']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Amount (₱)</label>
                        <input type="number" step="0.01" name="amount" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary">Allocate Cash</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
require_once '../includes/sidebar-end.php';
require_once '../includes/footer.php';
?>
