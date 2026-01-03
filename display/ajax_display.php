<?php
header('Content-Type: application/json');
require_once '../config/database.php';

$db = new Database();
$conn = $db->getConnection();

// Get current open fight with bet statistics (amounts instead of counts)
$stmt = $conn->query("
    SELECT f.*, e.event_name,
           (SELECT COALESCE(SUM(bet_amount), 0) FROM bets WHERE fight_id = f.id AND bet_on = 'meron' AND status = 'pending') as meron_total,
           (SELECT COALESCE(SUM(bet_amount), 0) FROM bets WHERE fight_id = f.id AND bet_on = 'wala' AND status = 'pending') as wala_total,
           (SELECT COALESCE(SUM(bet_amount), 0) FROM bets WHERE fight_id = f.id AND status = 'pending') as total_bets_amount
    FROM fights f
    JOIN events e ON f.event_id = e.id
    WHERE f.status = 'open'
    ORDER BY f.fight_number ASC
    LIMIT 1
");
$fight = $stmt->fetch();

if ($fight) {
    $total = $fight['total_bets_amount'];
    // Calculate percentage of each side's bets relative to total
    $fight['meron_percentage'] = $total > 0 ? round(($fight['meron_total'] / $total) * 100, 2) : 0;
    $fight['wala_percentage'] = $total > 0 ? round(($fight['wala_total'] / $total) * 100, 2) : 0;
}

echo json_encode($fight ?: null);
?>
