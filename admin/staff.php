<?php
$pageTitle = 'Staff Management';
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
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        sanitizeInput($_POST['username']),
                        $password,
                        sanitizeInput($_POST['full_name']),
                        $_POST['role'],
                        $_POST['status']
                    ]);
                    
                    // Create teller balance if role is teller
                    if ($_POST['role'] === 'teller') {
                        $teller_id = $conn->lastInsertId();
                        $stmt = $conn->prepare("INSERT INTO teller_balance (teller_id, current_balance) VALUES (?, 0)");
                        $stmt->execute([$teller_id]);
                    }
                    
                    $success = "Staff member created successfully!";
                } catch (PDOException $e) {
                    if ($e->getCode() == 23000) {
                        $error = "Username already exists! Please choose a different username.";
                    } else {
                        $error = "Error creating staff: " . $e->getMessage();
                    }
                }
                break;
                
            case 'update':
                $stmt = $conn->prepare("
                    UPDATE users 
                    SET full_name = ?, role = ?, status = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    sanitizeInput($_POST['full_name']),
                    $_POST['role'],
                    $_POST['status'],
                    $_POST['user_id']
                ]);
                $success = "Staff member updated successfully!";
                break;
                
            case 'reset_password':
                $password = password_hash($_POST['new_password'], PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->execute([$password, $_POST['user_id']]);
                $success = "Password reset successfully!";
                break;
        }
    }
}

// Get all staff
$stmt = $conn->query("
    SELECT u.*,
           CASE WHEN u.role = 'teller' THEN tb.current_balance ELSE NULL END as balance
    FROM users u
    LEFT JOIN teller_balance tb ON u.id = tb.teller_id
    WHERE u.role IN ('teller', 'staff')
    ORDER BY u.created_at DESC
");
$staff = $stmt->fetchAll();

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
    <h4>Staff Management</h4>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addStaffModal">
        <i class="bi bi-plus-circle"></i> Add Staff
    </button>
</div>

<div class="table-container">
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Username</th>
                    <th>Full Name</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Balance</th>
                    <th>Created</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($staff as $member): ?>
                <tr>
                    <td>#<?php echo $member['id']; ?></td>
                    <td><?php echo $member['username']; ?></td>
                    <td><?php echo $member['full_name']; ?></td>
                    <td><span class="badge bg-info"><?php echo strtoupper($member['role']); ?></span></td>
                    <td>
                        <span class="badge <?php echo getStatusBadgeClass($member['status']); ?>">
                            <?php echo strtoupper($member['status']); ?>
                        </span>
                    </td>
                    <td>
                        <?php if ($member['role'] === 'teller'): ?>
                            <?php echo formatMoney($member['balance'] ?? 0); ?>
                        <?php else: ?>
                            N/A
                        <?php endif; ?>
                    </td>
                    <td><?php echo formatDate($member['created_at']); ?></td>
                    <td>
                        <button class="btn btn-sm btn-info btn-action" onclick="editStaff(<?php echo htmlspecialchars(json_encode($member)); ?>)">
                            <i class="bi bi-pencil"></i>
                        </button>
                        <button class="btn btn-sm btn-warning btn-action" onclick="resetPassword(<?php echo $member['id']; ?>, '<?php echo $member['username']; ?>')">
                            <i class="bi bi-key"></i>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add Staff Modal -->
<div class="modal fade" id="addStaffModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="create">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Staff</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Username</label>
                        <input type="text" name="username" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Full Name</label>
                        <input type="text" name="full_name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Role</label>
                        <select name="role" class="form-select" required>
                            <option value="teller">Teller</option>
                            <option value="staff">Staff</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select" required>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary">Create Staff</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Staff Modal -->
<div class="modal fade" id="editStaffModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="user_id" id="edit_user_id">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Staff</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Full Name</label>
                        <input type="text" name="full_name" id="edit_full_name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Role</label>
                        <select name="role" id="edit_role" class="form-select" required>
                            <option value="teller">Teller</option>
                            <option value="staff">Staff</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" id="edit_status" class="form-select" required>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary">Update Staff</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Reset Password Modal -->
<div class="modal fade" id="resetPasswordModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="user_id" id="reset_user_id">
                <div class="modal-header">
                    <h5 class="modal-title">Reset Password</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Reset password for: <strong id="reset_username"></strong></p>
                    <div class="mb-3">
                        <label class="form-label">New Password</label>
                        <input type="password" name="new_password" class="form-control" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-warning">Reset Password</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editStaff(member) {
    document.getElementById('edit_user_id').value = member.id;
    document.getElementById('edit_full_name').value = member.full_name;
    document.getElementById('edit_role').value = member.role;
    document.getElementById('edit_status').value = member.status;
    new bootstrap.Modal(document.getElementById('editStaffModal')).show();
}

function resetPassword(id, username) {
    document.getElementById('reset_user_id').value = id;
    document.getElementById('reset_username').textContent = username;
    new bootstrap.Modal(document.getElementById('resetPasswordModal')).show();
}
</script>

<?php
require_once '../includes/sidebar-end.php';
require_once '../includes/footer.php';
?>
