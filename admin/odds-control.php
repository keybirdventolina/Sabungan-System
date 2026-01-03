<?php
$pageTitle = 'Odds Control';
require_once '../config/database.php';
require_once '../config/session.php';
require_once '../includes/functions.php';

requireRole('admin');

$db = new Database();
$conn = $db->getConnection();

// Get current open fight
$stmt = $conn->query("
    SELECT f.*, e.event_name 
    FROM fights f
    JOIN events e ON f.event_id = e.id
    WHERE f.status = 'open'
    ORDER BY f.fight_number ASC
    LIMIT 1
");
$current_fight = $stmt->fetch();

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
?>

<style>
    .odds-control-box {
        background: white;
        border-radius: 15px;
        padding: 30px;
        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        margin-bottom: 20px;
    }
    
    .fighter-control {
        text-align: center;
        padding: 30px;
        border-radius: 10px;
        margin: 10px;
    }
    
    .meron-control {
        background: linear-gradient(135deg, #fee 0%, #fcc 100%);
        border: 3px solid #c00;
    }
    
    .wala-control {
        background: linear-gradient(135deg, #eef 0%, #ccf 100%);
        border: 3px solid #00c;
    }
    
    .odds-display {
        font-size: 5rem;
        font-weight: bold;
        margin: 20px 0;
    }
    
    .odds-controls {
        display: flex;
        justify-content: center;
        align-items: center;
        gap: 20px;
        margin-top: 20px;
    }
    
    .odds-btn {
        width: 80px;
        height: 80px;
        font-size: 2rem;
        border-radius: 50%;
        border: none;
        font-weight: bold;
        cursor: pointer;
        transition: all 0.3s;
    }
    
    .odds-btn:hover {
        transform: scale(1.1);
        box-shadow: 0 5px 15px rgba(0,0,0,0.3);
    }
    
    .btn-increment {
        background: #28a745;
        color: white;
    }
    
    .btn-decrement {
        background: #dc3545;
        color: white;
    }
</style>

<?php if ($current_fight): ?>
<div class="odds-control-box">
    <h2 class="text-center mb-4">Fight #<?php echo $current_fight['fight_number']; ?> - <?php echo $current_fight['event_name']; ?></h2>
    
    <div class="row">
        <!-- MERON Control -->
        <div class="col-md-6">
            <div class="fighter-control meron-control">
                <h3 class="text-danger">MERON</h3>
                <h4><?php echo htmlspecialchars($current_fight['meron_name']); ?></h4>
                
                <div class="odds-display text-danger" id="meron-odds-display">
                    <?php echo intval($current_fight['meron_odds']); ?>%
                </div>
                
                <div class="odds-controls">
                    <button class="odds-btn btn-decrement" onclick="adjustOdds('meron', -1)">
                        <i class="bi bi-dash"></i>
                    </button>
                    
                    <button class="odds-btn btn-decrement" onclick="adjustOdds('meron', -5)">
                        -5
                    </button>
                    
                    <button class="odds-btn btn-increment" onclick="adjustOdds('meron', 5)">
                        +5
                    </button>
                    
                    <button class="odds-btn btn-increment" onclick="adjustOdds('meron', 1)">
                        <i class="bi bi-plus"></i>
                    </button>
                </div>
                
                <div class="mt-3">
                    <small class="text-muted">Range: 1% - 200%</small>
                </div>
            </div>
        </div>
        
        <!-- WALA Control -->
        <div class="col-md-6">
            <div class="fighter-control wala-control">
                <h3 class="text-primary">WALA</h3>
                <h4><?php echo htmlspecialchars($current_fight['wala_name']); ?></h4>
                
                <div class="odds-display text-primary" id="wala-odds-display">
                    <?php echo intval($current_fight['wala_odds']); ?>%
                </div>
                
                <div class="odds-controls">
                    <button class="odds-btn btn-decrement" onclick="adjustOdds('wala', -1)">
                        <i class="bi bi-dash"></i>
                    </button>
                    
                    <button class="odds-btn btn-decrement" onclick="adjustOdds('wala', -5)">
                        -5
                    </button>
                    
                    <button class="odds-btn btn-increment" onclick="adjustOdds('wala', 5)">
                        +5
                    </button>
                    
                    <button class="odds-btn btn-increment" onclick="adjustOdds('wala', 1)">
                        <i class="bi bi-plus"></i>
                    </button>
                </div>
                
                <div class="mt-3">
                    <small class="text-muted">Range: 1% - 200%</small>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
let currentFightId = <?php echo $current_fight['id']; ?>;
let meronOdds = <?php echo intval($current_fight['meron_odds']); ?>;
let walaOdds = <?php echo intval($current_fight['wala_odds']); ?>;

function adjustOdds(side, change) {
    if (side === 'meron') {
        meronOdds = Math.max(1, Math.min(200, meronOdds + change));
    } else {
        walaOdds = Math.max(1, Math.min(200, walaOdds + change));
    }
    
    updateOddsDisplay(side);
    saveOdds(side);
}

function updateOddsDisplay(side) {
    if (side === 'meron') {
        document.getElementById('meron-odds-display').textContent = meronOdds + '%';
    } else {
        document.getElementById('wala-odds-display').textContent = walaOdds + '%';
    }
}

function saveOdds(side) {
    const formData = new FormData();
    formData.append('action', 'update_odds');
    formData.append('fight_id', currentFightId);
    formData.append('side', side);
    formData.append('odds', side === 'meron' ? meronOdds : walaOdds);
    
    fetch('ajax_odds.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            console.log('Odds updated successfully');
        }
    })
    .catch(error => console.error('Error:', error));
}

// Auto-refresh odds from server every 2 seconds
setInterval(function() {
    fetch('ajax_odds.php?fight_id=' + currentFightId)
        .then(response => response.json())
        .then(data => {
            if (data) {
                meronOdds = parseInt(data.meron_odds);
                walaOdds = parseInt(data.wala_odds);
                updateOddsDisplay('meron');
                updateOddsDisplay('wala');
            }
        });
}, 2000);
</script>

<?php else: ?>
<div class="alert alert-warning">
    <h4><i class="bi bi-exclamation-triangle"></i> No Open Fight</h4>
    <p>There is currently no open fight. Please open a fight from the Fights Management page to control odds.</p>
    <a href="fights.php" class="btn btn-primary">Go to Fights Management</a>
</div>
<?php endif; ?>

<?php
require_once '../includes/sidebar-end.php';
require_once '../includes/footer.php';
?>
