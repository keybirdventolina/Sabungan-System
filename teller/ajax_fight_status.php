<?php
require_once '../config/database.php';
require_once '../config/session.php';

header('Content-Type: application/json');

// Allow both tellers and admins to access
requireLogin();

$db = new Database();
$conn = $db->getConnection();

// Get current open fight
$stmt = $conn->query("
    SELECT f.*, e.event_name, e.event_date
    FROM fights f
    JOIN events e ON f.event_id = e.id
    WHERE f.status = 'open' AND e.status IN ('ongoing', 'upcoming')
    ORDER BY f.fight_number ASC
    LIMIT 1
");
$fight = $stmt->fetch();

if ($fight) {
    echo json_encode([
        'status' => 'open',
        'fight_id' => $fight['id'],
        'fight_number' => $fight['fight_number'],
        'event_name' => $fight['event_name'],
        'meron_odds' => $fight['meron_odds'],
        'wala_odds' => $fight['wala_odds']
    ]);
} else {
    echo json_encode([
        'status' => 'closed',
        'fight_id' => null
    ]);
}
?>
