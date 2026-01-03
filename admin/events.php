<?php
$pageTitle = 'Events Management';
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
            case 'create':
                $stmt = $conn->prepare("
                    INSERT INTO events (event_name, event_date, location, status, created_by) 
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    sanitizeInput($_POST['event_name']),
                    $_POST['event_date'],
                    sanitizeInput($_POST['location']),
                    $_POST['status'],
                    $currentUser['id']
                ]);
                $success = "Event created successfully!";
                break;
                
            case 'update':
                $stmt = $conn->prepare("
                    UPDATE events 
                    SET event_name = ?, event_date = ?, location = ?, status = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    sanitizeInput($_POST['event_name']),
                    $_POST['event_date'],
                    sanitizeInput($_POST['location']),
                    $_POST['status'],
                    $_POST['event_id']
                ]);
                $success = "Event updated successfully!";
                break;
                
            case 'delete':
                $stmt = $conn->prepare("DELETE FROM events WHERE id = ?");
                $stmt->execute([$_POST['event_id']]);
                $success = "Event deleted successfully!";
                break;
        }
    }
}

// Get all events
$stmt = $conn->query("
    SELECT e.*, u.full_name as created_by_name,
           (SELECT COUNT(*) FROM fights WHERE event_id = e.id) as total_fights
    FROM events e
    LEFT JOIN users u ON e.created_by = u.id
    ORDER BY e.event_date DESC
");
$events = $stmt->fetchAll();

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
    <h4>Events Management</h4>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addEventModal">
        <i class="bi bi-plus-circle"></i> Add New Event
    </button>
</div>

<div class="table-container">
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Event Name</th>
                    <th>Date</th>
                    <th>Location</th>
                    <th>Status</th>
                    <th>Fights</th>
                    <th>Created By</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($events as $event): ?>
                <tr>
                    <td>#<?php echo $event['id']; ?></td>
                    <td><?php echo $event['event_name']; ?></td>
                    <td><?php echo formatDate($event['event_date']); ?></td>
                    <td><?php echo $event['location']; ?></td>
                    <td>
                        <span class="badge <?php echo getStatusBadgeClass($event['status']); ?>">
                            <?php echo strtoupper($event['status']); ?>
                        </span>
                    </td>
                    <td><?php echo $event['total_fights']; ?></td>
                    <td><?php echo $event['created_by_name']; ?></td>
                    <td>
                        <button class="btn btn-sm btn-info btn-action" onclick="editEvent(<?php echo htmlspecialchars(json_encode($event)); ?>)">
                            <i class="bi bi-pencil"></i>
                        </button>
                        <a href="fights.php?event_id=<?php echo $event['id']; ?>" class="btn btn-sm btn-success btn-action">
                            <i class="bi bi-lightning"></i>
                        </a>
                        <button class="btn btn-sm btn-danger btn-action" onclick="deleteEvent(<?php echo $event['id']; ?>)">
                            <i class="bi bi-trash"></i>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add Event Modal -->
<div class="modal fade" id="addEventModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="create">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Event</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Event Name</label>
                        <input type="text" name="event_name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Event Date</label>
                        <input type="date" name="event_date" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Location</label>
                        <input type="text" name="location" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select" required>
                            <option value="upcoming">Upcoming</option>
                            <option value="ongoing">Ongoing</option>
                            <option value="completed">Completed</option>
                            <option value="cancelled">Cancelled</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary">Create Event</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Event Modal -->
<div class="modal fade" id="editEventModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="event_id" id="edit_event_id">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Event</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Event Name</label>
                        <input type="text" name="event_name" id="edit_event_name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Event Date</label>
                        <input type="date" name="event_date" id="edit_event_date" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Location</label>
                        <input type="text" name="location" id="edit_location" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" id="edit_status" class="form-select" required>
                            <option value="upcoming">Upcoming</option>
                            <option value="ongoing">Ongoing</option>
                            <option value="completed">Completed</option>
                            <option value="cancelled">Cancelled</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary">Update Event</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Form -->
<form id="deleteForm" method="POST" style="display: none;">
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="event_id" id="delete_event_id">
</form>

<script>
function editEvent(event) {
    document.getElementById('edit_event_id').value = event.id;
    document.getElementById('edit_event_name').value = event.event_name;
    document.getElementById('edit_event_date').value = event.event_date;
    document.getElementById('edit_location').value = event.location;
    document.getElementById('edit_status').value = event.status;
    new bootstrap.Modal(document.getElementById('editEventModal')).show();
}

function deleteEvent(id) {
    if (confirm('Are you sure you want to delete this event? This will also delete all associated fights.')) {
        document.getElementById('delete_event_id').value = id;
        document.getElementById('deleteForm').submit();
    }
}
</script>

<?php
require_once '../includes/sidebar-end.php';
require_once '../includes/footer.php';
?>
