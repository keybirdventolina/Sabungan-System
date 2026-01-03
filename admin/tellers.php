<?php
$pageTitle = 'Teller Management';
require_once '../config/database.php';
require_once '../config/session.php';
require_once '../includes/functions.php';

requireRole('admin');

$db = new Database();
$conn = $db->getConnection();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'create':
                try {
                    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("
                        INSERT INTO users (username, password, full_name, role, status) 
                        VALUES (?, ?, ?, 'teller', ?)
                    ");
                    $stmt->execute([
                        sanitizeInput($_POST['username']),
                        $password,
                        sanitizeInput($_POST['full_name']),
                        $_POST['status']
                    ]);
                    
                    // Create teller balance
                    $teller_id = $conn->lastInsertId();
                    $stmt = $conn->prepare("INSERT INTO teller_balance (teller_id, current_balance) VALUES (?, 0)");
                    $stmt->execute([$teller_id]);
                    
                    $success = "Teller account created successfully! Username: " . $_POST['username'] . " | Password: " . $_POST['password'];
                } catch (PDOException $e) {
                    if ($e->getCode() == 23000) {
                        $error = "Username already exists! Please choose a different username.";
                    } else {
                        $error = "Error creating teller: " . $e->getMessage();
                    }
                }
                break;
                
            case 'update':
                $stmt = $conn->prepare("
                    UPDATE users 
                    SET full_name = ?, status = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    sanitizeInput($_POST['full_name']),
                    $_POST['status'],
                    $_POST['user_id']
                ]);
                $success = "Teller account updated successfully!";
                break;
                
            case 'reset_password':
                $password = password_hash($_POST['new_password'], PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->execute([$password, $_POST['user_id']]);
                $success = "Password reset successfully! New password: " . $_POST['new_password'];
                break;
                
            case 'allocate_cash':
                try {
                    $conn->beginTransaction();
                    
                    $teller_id = $_POST['teller_id'];
                    $amount = $_POST['amount'];
                    $notes = sanitizeInput($_POST['notes']);
                    
                    // Update teller balance
                    $stmt = $conn->prepare("
                        UPDATE teller_balance 
                        SET current_balance = current_balance + ? 
                        WHERE teller_id = ?
                    ");
                    $stmt->execute([$amount, $teller_id]);
                    
                    // Record in petty_cash
                    $reference = 'CASH-' . date('Ymd') . '-' . uniqid();
                    $stmt = $conn->prepare("
                        INSERT INTO petty_cash (teller_id, amount, transaction_type, reference_number, notes, processed_by, status) 
                        VALUES (?, ?, 'allocation', ?, ?, ?, 'approved')
                    ");
                    $stmt->execute([
                        $teller_id,
                        $amount,
                        $reference,
                        $notes,
                        $_SESSION['user_id']
                    ]);
                    
                    $conn->commit();
                    $success = "Cash allocated successfully! Reference: " . $reference;
                } catch (Exception $e) {
                    $conn->rollBack();
                    $error = "Error allocating cash: " . $e->getMessage();
                }
                break;
        }
    }
}

// Get all tellers with their balances
$stmt = $conn->query("
    SELECT u.*, tb.current_balance
    FROM users u
    LEFT JOIN teller_balance tb ON u.id = tb.teller_id
    WHERE u.role = 'teller'
    ORDER BY u.created_at DESC
");
$tellers = $stmt->fetchAll();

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
    <h1><i class="bi bi-person-badge"></i> Teller Management</h1>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createTellerModal">
        <i class="bi bi-plus-circle"></i> Add New Teller
    </button>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-striped table-hover">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Username</th>
                        <th>Full Name</th>
                        <th>Current Balance</th>
                        <th>Status</th>
                        <th>Created At</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tellers as $teller): ?>
                        <tr>
                            <td><?php echo $teller['id']; ?></td>
                            <td><strong><?php echo htmlspecialchars($teller['username']); ?></strong></td>
                            <td><?php echo htmlspecialchars($teller['full_name']); ?></td>
                            <td>
                                <span class="badge bg-success">
                                    ₱<?php echo number_format($teller['current_balance'], 2); ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($teller['status'] === 'active'): ?>
                                    <span class="badge bg-success">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-danger">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo date('M d, Y', strtotime($teller['created_at'])); ?></td>
                            <td>
                                <button class="btn btn-sm btn-info" 
                                        data-bs-toggle="modal" 
                                        data-bs-target="#allocateCashModal"
                                        data-teller-id="<?php echo $teller['id']; ?>"
                                        data-teller-name="<?php echo htmlspecialchars($teller['full_name']); ?>">
                                    <i class="bi bi-cash"></i> Allocate Cash
                                </button>
                                <button class="btn btn-sm btn-warning" 
                                        data-bs-toggle="modal" 
                                        data-bs-target="#editTellerModal"
                                        data-id="<?php echo $teller['id']; ?>"
                                        data-fullname="<?php echo htmlspecialchars($teller['full_name']); ?>"
                                        data-status="<?php echo $teller['status']; ?>">
                                    <i class="bi bi-pencil"></i> Edit
                                </button>
                                <button class="btn btn-sm btn-secondary" 
                                        data-bs-toggle="modal" 
                                        data-bs-target="#resetPasswordModal"
                                        data-id="<?php echo $teller['id']; ?>"
                                        data-name="<?php echo htmlspecialchars($teller['full_name']); ?>">
                                    <i class="bi bi-key"></i> Reset Password
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($tellers)): ?>
                        <tr>
                            <td colspan="7" class="text-center">No tellers found. Create one to get started.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Create Teller Modal -->
<div class="modal fade" id="createTellerModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-person-plus"></i> Create New Teller</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="create">
                    
                    <div class="mb-3">
                        <label class="form-label">Username *</label>
                        <input type="text" class="form-control" name="username" required>
                        <small class="text-muted">Use lowercase, no spaces (e.g., teller1, john_doe)</small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Full Name *</label>
                        <input type="text" class="form-control" name="full_name" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Password *</label>
                        <input type="text" class="form-control" name="password" required>
                        <small class="text-muted">Remember to save this password and give it to the teller</small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Status *</label>
                        <select class="form-select" name="status" required>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Teller</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Teller Modal -->
<div class="modal fade" id="editTellerModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-pencil"></i> Edit Teller</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="user_id" id="edit_user_id">
                    
                    <div class="mb-3">
                        <label class="form-label">Full Name *</label>
                        <input type="text" class="form-control" name="full_name" id="edit_full_name" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Status *</label>
                        <select class="form-select" name="status" id="edit_status" required>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Reset Password Modal -->
<div class="modal fade" id="resetPasswordModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-key"></i> Reset Password</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="reset_password">
                    <input type="hidden" name="user_id" id="reset_user_id">
                    
                    <div class="alert alert-info">
                        Resetting password for: <strong id="reset_user_name"></strong>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">New Password *</label>
                        <input type="text" class="form-control" name="new_password" required>
                        <small class="text-muted">Remember to save this password and give it to the teller</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning">Reset Password</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Allocate Cash Modal -->
<div class="modal fade" id="allocateCashModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-cash-coin"></i> Allocate Cash</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="allocate_cash">
                    <input type="hidden" name="teller_id" id="allocate_teller_id">
                    
                    <div class="alert alert-info">
                        Allocating cash to: <strong id="allocate_teller_name"></strong>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Amount *</label>
                        <input type="number" class="form-control" name="amount" step="0.01" min="0" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea class="form-control" name="notes" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">Allocate Cash</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Edit modal
document.getElementById('editTellerModal').addEventListener('show.bs.modal', function (event) {
    const button = event.relatedTarget;
    document.getElementById('edit_user_id').value = button.getAttribute('data-id');
    document.getElementById('edit_full_name').value = button.getAttribute('data-fullname');
    document.getElementById('edit_status').value = button.getAttribute('data-status');
});

// Reset password modal
document.getElementById('resetPasswordModal').addEventListener('show.bs.modal', function (event) {
    const button = event.relatedTarget;
    document.getElementById('reset_user_id').value = button.getAttribute('data-id');
    document.getElementById('reset_user_name').textContent = button.getAttribute('data-name');
});

// Allocate cash modal
document.getElementById('allocateCashModal').addEventListener('show.bs.modal', function (event) {
    const button = event.relatedTarget;
    document.getElementById('allocate_teller_id').value = button.getAttribute('data-teller-id');
    document.getElementById('allocate_teller_name').textContent = button.getAttribute('data-teller-name');
});
</script>

<?php require_once '../includes/footer.php'; ?>
