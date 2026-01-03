<?php
header('Content-Type: application/json');
require_once '../config/database.php';

$db = new Database();
$conn = $db->getConnection();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_odds') {
        $fight_id = $_POST['fight_id'];
        $side = $_POST['side']; // 'meron' or 'wala'
        $odds = max(1, min(200, intval($_POST['odds']))); // Clamp between 1% and 200%
        
        $field = $side === 'meron' ? 'meron_odds' : 'wala_odds';
        
        $stmt = $conn->prepare("UPDATE fights SET $field = ? WHERE id = ?");
        $stmt->execute([$odds, $fight_id]);
        
        echo json_encode(['success' => true, 'odds' => $odds]);
        exit;
    }
}

// Get fight data
if (isset($_GET['fight_id'])) {
    $stmt = $conn->prepare("SELECT * FROM fights WHERE id = ?");
    $stmt->execute([$_GET['fight_id']]);
    $fight = $stmt->fetch();
    
    echo json_encode($fight);
}
?>
