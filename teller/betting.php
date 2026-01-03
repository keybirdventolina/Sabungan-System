<?php
$pageTitle = 'Place Bets';
require_once '../config/database.php';
require_once '../config/session.php';
require_once '../includes/functions.php';

requireRole('teller');

$db = new Database();
$conn = $db->getConnection();
$currentUser = getCurrentUser();

// Handle clear notification request
if (isset($_GET['clear_notification'])) {
    unset($_SESSION['success_bet']);
    exit();
}

// Get teller balance
$balance = getTellerBalance($conn, $currentUser['id']);

// Handle bet placement
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'place_bet') {
    $conn->beginTransaction();
    try {
        $fight_id = $_POST['fight_id'];
        $bet_on = $_POST['bet_on'];
        $bet_amount = $_POST['bet_amount'];
        
        // Check if teller has enough balance
        if ($bet_amount > $balance) {
            throw new Exception("Insufficient balance!");
        }
        
        // Get fight details
        $stmt = $conn->prepare("SELECT * FROM fights WHERE id = ? AND status = 'open'");
        $stmt->execute([$fight_id]);
        $fight = $stmt->fetch();
        
        if (!$fight) {
            throw new Exception("Fight not available for betting!");
        }
        
        // Calculate payout
        $odds = ($bet_on === 'meron') ? $fight['meron_odds'] : (($bet_on === 'wala') ? $fight['wala_odds'] : 1.00);
        $potential_payout = calculatePayout($bet_amount, $odds);
        
        $bet_number = generateBetNumber();
        
        // Insert bet
        $stmt = $conn->prepare("
            INSERT INTO bets (fight_id, teller_id, bet_number, customer_name, bet_on, bet_amount, potential_payout, status) 
            VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')
        ");
        $stmt->execute([
            $fight_id,
            $currentUser['id'],
            $bet_number,
            sanitizeInput($_POST['customer_name']),
            $bet_on,
            $bet_amount,
            $potential_payout
        ]);
        
        $bet_id = $conn->lastInsertId();
        
        // Update teller balance
        updateTellerBalance($conn, $currentUser['id'], $bet_amount, 'subtract');
        
        // Record transaction
        $stmt = $conn->prepare("
            INSERT INTO transactions (transaction_type, reference_id, user_id, amount, description) 
            VALUES ('bet', ?, ?, ?, ?)
        ");
        $stmt->execute([
            $bet_id,
            $currentUser['id'],
            $bet_amount,
            "Bet placed: $bet_number"
        ]);
        
        // Update teller stats
        $stmt = $conn->prepare("
            UPDATE teller_balance 
            SET total_bets_collected = total_bets_collected + ?
            WHERE teller_id = ?
        ");
        $stmt->execute([$bet_amount, $currentUser['id']]);
        
        $conn->commit();
        
        // Store success info in session and redirect (POST-Redirect-GET pattern)
        $_SESSION['success_bet'] = [
            'bet_id' => $bet_id,
            'bet_number' => $bet_number,
            'amount' => $bet_amount,
            'bet_on' => $bet_on,
            'fight_number' => $fight['fight_number'],
            'teller_name' => $currentUser['full_name'],
            'teller_id' => $currentUser['id'],
            'date_time' => date('F d, Y, g:i A')
        ];
        
        header('Location: betting.php?bet_placed=1');
        exit();
        
    } catch (Exception $e) {
        $conn->rollBack();
        $error = $e->getMessage();
    }
}

// Handle bet cancellation
if (isset($_GET['cancel_bet']) && isset($_SESSION['success_bet'])) {
    $conn->beginTransaction();
    try {
        $bet_id = $_SESSION['success_bet']['bet_id'];
        $amount = $_SESSION['success_bet']['amount'];
        
        // Update bet status to cancelled
        $stmt = $conn->prepare("UPDATE bets SET status = 'cancelled' WHERE id = ?");
        $stmt->execute([$bet_id]);
        
        // Return money to teller
        updateTellerBalance($conn, $currentUser['id'], $amount, 'add');
        
        // Update teller stats
        $stmt = $conn->prepare("
            UPDATE teller_balance 
            SET total_bets_collected = total_bets_collected - ?
            WHERE teller_id = ?
        ");
        $stmt->execute([$amount, $currentUser['id']]);
        
        // Record cancellation transaction
        $stmt = $conn->prepare("
            INSERT INTO transactions (transaction_type, reference_id, user_id, amount, description) 
            VALUES ('refund', ?, ?, ?, ?)
        ");
        $stmt->execute([
            $bet_id,
            $currentUser['id'],
            $amount,
            "Bet cancelled: " . $_SESSION['success_bet']['bet_number']
        ]);
        
        $conn->commit();
        
        // Clear success bet from session
        unset($_SESSION['success_bet']);
        
        header('Location: betting.php');
        exit();
        
    } catch (Exception $e) {
        $conn->rollBack();
        $error = "Failed to cancel bet: " . $e->getMessage();
    }
}

// Get success bet from session
$success_bet = null;
if (isset($_SESSION['success_bet'])) {
    $success_bet = $_SESSION['success_bet'];
}

// Refresh balance
$balance = getTellerBalance($conn, $currentUser['id']);

// Get current open fight
$stmt = $conn->query("
    SELECT f.*, e.event_name, e.event_date
    FROM fights f
    JOIN events e ON f.event_id = e.id
    WHERE f.status = 'open' AND e.status IN ('ongoing', 'upcoming')
    ORDER BY f.fight_number ASC
    LIMIT 1
");
$current_fight = $stmt->fetch();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teller Betting System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
    <style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 0;
    background: #e8ecf1;
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    overflow-x: hidden;
}


/* Header Section */
.header-bar {
    background: linear-gradient(90deg, #2c3e50 0%, #34495e 100%);
    color: white;
    padding: 15px 30px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 2px 10px rgba(0,0,0,0.3);
}

.header-bar h1 {
    font-size: 1.5rem;
    font-weight: bold;
    margin: 0;
}

.header-bar .user-info {
    display: flex;
    align-items: center;
    gap: 15px;
}

.header-bar .datetime {
    font-size: 0.9rem;
    opacity: 0.9;
}

.btn-logout {
    background: #e74c3c;
    color: white;
    border: none;
    padding: 8px 20px;
    border-radius: 5px;
    font-weight: bold;
    cursor: pointer;
    transition: all 0.3s;
}

.btn-logout:hover {
    background: #c0392b;
}

/* Main Layout */
.main-container {
    display: flex;
    height: calc(100vh - 60px);
}

.left-section {
    flex: 1;
    padding: 0;
    overflow-y: auto;
}

.right-sidebar {
    width: 350px;
    background: white;
    padding: 20px;
    box-shadow: -2px 0 10px rgba(0,0,0,0.1);
}

/* Navigation Buttons */
.nav-buttons {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: 0;
    margin-bottom: 0;
}

.btn-nav {
    padding: 15px 10px;
    border: none;
    font-weight: bold;
    font-size: 0.85rem;
    cursor: pointer;
    transition: all 0.3s;
    text-transform: uppercase;
    border-right: 1px solid rgba(255,255,255,0.2);
}

.btn-nav:hover {
    opacity: 0.9;
    transform: translateY(-2px);
}

.btn-nav-dashboard {
    background: #3498db;
    color: white;
}

.btn-nav-place {
    background: #f39c12;
    color: white;
}

.btn-nav-cancel {
    background: #e74c3c;
    color: white;
}

.btn-nav-current {
    background: #27ae60;
    color: white;
}

.btn-nav-history {
    background: #7f8c8d;
    color: white;
}

.btn-nav-cashin {
    background: #2ecc71;
    color: white;
}

.btn-nav-cashout {
    background: #c0392b;
    color: white;
}

/* Betting Content */
.betting-content {
    padding: 30px;
    background: white;
    margin: 20px;
    border-radius: 10px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.betting-header {
    text-align: left;
    margin-bottom: 20px;
    color: #2c3e50;
    font-size: 1.3rem;
    font-weight: bold;
    text-transform: uppercase;
}

/* Amount Display */
.amount-display-box {
    background: #2c3e50;
    color: white;
    padding: 25px;
    border-radius: 10px;
    text-align: center;
    margin-bottom: 20px;
}

.amount-display-box h2 {
    font-size: 1.5rem;
    font-weight: bold;
    letter-spacing: 3px;
    margin: 0;
}

/* Quick Amount Buttons */
.quick-amounts-grid {
    display: grid;
    grid-template-columns: repeat(10, 1fr);
    gap: 10px;
    margin-bottom: 15px;
}

.btn-amount {
    padding: 15px 5px;
    background: #5a6c7d;
    color: white;
    border: none;
    border-radius: 8px;
    font-size: 0.95rem;
    font-weight: bold;
    cursor: pointer;
    transition: all 0.2s;
}

.btn-amount:hover {
    background: #4a5c6d;
    transform: scale(1.05);
}

.btn-amount:active {
    transform: scale(0.98);
}

/* Bet Type Buttons */
.bet-type-buttons {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr;
    gap: 20px;
    margin-bottom: 20px;
}

.btn-bet-type {
    padding: 40px 20px;
    border: none;
    border-radius: 10px;
    font-size: 2rem;
    font-weight: bold;
    cursor: pointer;
    transition: all 0.3s;
    text-transform: uppercase;
    letter-spacing: 2px;
    box-shadow: 0 4px 10px rgba(0,0,0,0.2);
    color: white;
}

.btn-bet-type:hover {
    transform: translateY(-5px);
    box-shadow: 0 6px 15px rgba(0,0,0,0.3);
}

.btn-bet-type:active {
    transform: translateY(-2px);
}

.btn-meron {
    background: #c0392b;
}

.btn-meron:hover {
    background: #a93226;
}

.btn-draw {
    background: #27ae60;
}

.btn-draw:hover {
    background: #229954;
}

.btn-wala {
    background: #2980b9;
}

.btn-wala:hover {
    background: #21618c;
}

/* Payout Display */
.payout-display-box {
    background: #2c3e50;
    color: white;
    padding: 25px;
    border-radius: 10px;
    text-align: center;
}

.payout-display-box h2 {
    font-size: 1.5rem;
    font-weight: bold;
    letter-spacing: 3px;
    margin: 0;
}

/* Right Sidebar */
.money-on-hand {
    background: white;
    border-radius: 10px;
    padding: 20px;
    border: 1px solid #dee2e6;
}

.money-on-hand h3 {
    font-size: 1.2rem;
    font-weight: bold;
    margin-bottom: 20px;
    color: #2c3e50;
    text-transform: uppercase;
}

.money-info {
    margin-bottom: 15px;
}

.money-info label {
    display: block;
    font-weight: bold;
    color: #7f8c8d;
    font-size: 0.9rem;
    margin-bottom: 5px;
}

.money-info .value {
    display: block;
    font-size: 1.1rem;
    color: #2c3e50;
}

.money-info .cash-value {
    font-size: 1.5rem;
    font-weight: bold;
    color: #27ae60;
}

.btn-print {
    width: 100%;
    padding: 15px;
    background: #7f8c8d;
    color: white;
    border: none;
    border-radius: 8px;
    font-weight: bold;
    font-size: 1rem;
    cursor: pointer;
    text-transform: uppercase;
    transition: all 0.3s;
}

.btn-print:hover {
    background: #6c7a89;
}

.betting-container {
    padding: 20px;
    max-width: 1400px;
    margin: 0 auto;
}

.top-bar {
    background: rgba(255,255,255,0.95);
    padding: 15px 20px;
    border-radius: 10px;
    margin-bottom: 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 4px 15px rgba(0,0,0,0.2);
}

.top-bar h2 {
    margin: 0;
    color: #333;
}

.balance-display {
    background: linear-gradient(135deg, #00c853 0%, #00e676 100%);
    color: white;
    padding: 10px 30px;
    border-radius: 50px;
    font-size: 1.5rem;
    font-weight: bold;
    box-shadow: 0 4px 10px rgba(0,200,83,0.3);
}

.action-buttons {
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
}

.btn-action-top {
    padding: 12px 25px;
    border: none;
    border-radius: 8px;
    font-weight: bold;
    cursor: pointer;
    font-size: 14px;
    transition: all 0.3s;
    text-transform: uppercase;
}

.btn-place {
    background: linear-gradient(135deg, #ffd700 0%, #ffed4e 100%);
    color: #000;
}

.btn-cancel {
    background: linear-gradient(135deg, #ff6b6b 0%, #ee5a6f 100%);
    color: white;
}

.btn-scan {
    background: linear-gradient(135deg, #4ecdc4 0%, #44a08d 100%);
    color: white;
}

.main-betting-area {
    background: rgba(255,255,255,0.95);
    border-radius: 15px;
    padding: 30px;
    box-shadow: 0 8px 32px rgba(0,0,0,0.2);
}

.fight-info {
    text-align: center;
    margin-bottom: 30px;
    padding: 20px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 10px;
    color: white;
}

.alert-success-bet {
    background: #27ae60;
    color: white;
    padding: 20px;
    border-radius: 10px;
    margin-bottom: 20px;
    text-align: center;
}

.alert-error-bet {
    background: #e74c3c;
    color: white;
    padding: 20px;
    border-radius: 10px;
    margin-bottom: 20px;
    text-align: center;
}
    </style>
</head>
<body>
    <!-- Header -->
    <div class="header-bar">
        <h1>🐓 COCKFIGHT MANAGEMENT SYSTEM 🐓</h1>
        <div class="user-info">
            <div class="datetime">
                <div><strong><?php echo $currentUser['full_name']; ?></strong></div>
                <div><?php echo date('m/d/Y, h:i:s A'); ?></div>
            </div>
            <button class="btn-logout" onclick="window.location.href='<?php echo ($currentUser['role'] === 'admin') ? '/sabungan/admin/logout.php' : 'logout.php'; ?>'">LOGOUT</button>
        </div>
    </div>

    <div class="main-container">
        <!-- Left Section -->
        <div class="left-section">
            <!-- Navigation Buttons -->
            <div class="nav-buttons">
                <button class="btn-nav btn-nav-dashboard" onclick="window.location.href='dashboard.php'">DASHBOARD</button>
                <button class="btn-nav btn-nav-place" onclick="window.location.reload()">PLACE BET</button>
                <button class="btn-nav btn-nav-cancel" onclick="clearAll()">CANCEL BETS</button>
                <button class="btn-nav btn-nav-current" onclick="window.location.href='my-bets.php'">CURRENT BETS</button>
                <button class="btn-nav btn-nav-history" onclick="window.location.href='transactions.php'">HISTORY</button>
                <button class="btn-nav btn-nav-cashin">CASH IN</button>
                <button class="btn-nav btn-nav-cashout">CASH OUT</button>
            </div>

            <!-- Betting Content -->
            <div class="betting-content">
                <div class="betting-header">PLACE BET | OPEN BETTING</div>

                <?php if (isset($success_bet)): ?>
                <div class="alert-success-bet" id="success-notification">
                    <h3>✅ BET PLACED SUCCESSFULLY!</h3>
                    <div>Bet #: <strong><?php echo $success_bet['bet_number']; ?></strong></div>
                    <div>Fight #: <strong><?php echo $success_bet['fight_number']; ?></strong></div>
                    <div>Side: <strong><?php echo strtoupper($success_bet['bet_on']); ?></strong></div>
                    <div>Amount: <strong>₱<?php echo number_format($success_bet['amount'], 2); ?></strong></div>
                    <div>Teller: <strong><?php echo $success_bet['teller_name']; ?></strong></div>
                    <div class="mt-3" style="display: flex; gap: 10px; justify-content: center;">
                        <button type="button" class="btn btn-light" onclick="printReceipt()" style="font-weight: bold; padding: 10px 30px;">
                            🖨️ PRINT RECEIPT
                        </button>
                        <button type="button" class="btn btn-danger" onclick="if(confirm('Cancel this bet and return ₱<?php echo number_format($success_bet['amount'], 2); ?> to your balance?')) { window.location.href='betting.php?cancel_bet=1'; }" style="font-weight: bold; padding: 10px 30px;">
                            ❌ CANCEL BET
                        </button>
                    </div>
                </div>
                
                <!-- Hidden Receipt for Printing -->
                <div id="receipt-container" style="display: none;">
                    <div id="receipt" style="width: 300px; padding: 20px; font-family: Arial, sans-serif; background: white; color: black;">
                        <div style="text-align: center; border: 3px solid black; padding: 15px;">
                            <h3 style="margin: 0 0 10px 0; font-size: 16px;">COCK PIT FIGHT ARENA</h3>
                            <div id="qrcode" style="display: flex; justify-content: center; margin: 10px 0;"></div>
                            <hr style="border: 1px solid black; margin: 10px 0;">
                            <div style="display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 10px;">
                                <span>ID# <?php echo $success_bet['bet_number']; ?></span>
                                <span>**<?php echo $success_bet['teller_name']; ?>**</span>
                            </div>
                            <hr style="border: 1px solid black; margin: 10px 0;">
                            <div style="text-align: left; padding: 10px 0;">
                                <div style="display: flex; justify-content: space-between; font-size: 14px; margin: 8px 0;">
                                    <strong>F#: <?php echo str_pad($success_bet['fight_number'], 2, '0', STR_PAD_LEFT); ?></strong>
                                    <strong>Side: <?php echo strtoupper($success_bet['bet_on']); ?></strong>
                                </div>
                                <div style="display: flex; justify-content: space-between; font-size: 14px; margin: 8px 0;">
                                    <strong>Bet Amount:</strong>
                                    <strong>PhP <?php echo number_format($success_bet['amount'], 0); ?></strong>
                                </div>
                            </div>
                            <hr style="border: 1px solid black; margin: 10px 0;">
                            <div style="text-align: left; font-size: 11px;">
                                <div style="display: flex; justify-content: space-between; margin: 5px 0;">
                                    <span>Date/Time:</span>
                                    <span><?php echo $success_bet['date_time']; ?></span>
                                </div>
                                <div style="display: flex; justify-content: space-between; margin: 5px 0;">
                                    <span>POS#:</span>
                                    <span><?php echo $success_bet['teller_id']; ?>: <?php echo $success_bet['teller_name']; ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (isset($error)): ?>
                <div class="alert-error-bet">
                    <h3>❌ ERROR</h3>
                    <div><?php echo $error; ?></div>
                </div>
                <?php endif; ?>

                <form method="POST" id="betForm">
                    <input type="hidden" name="action" value="place_bet">
                    <input type="hidden" name="fight_id" value="<?php echo $current_fight ? $current_fight['id'] : ''; ?>">
                    <input type="hidden" name="bet_on" id="bet_on_input">
                    <input type="hidden" name="customer_name" value="Walk-in Customer">

                    <!-- Amount Display -->
                    <div class="amount-display-box">
                        <h2 id="amount-display">₱0.00</h2>
                    </div>

                    <!-- Manual Input -->
                    <div class="manual-input-section" style="margin-bottom: 15px;">
                        <input type="number" 
                               id="manual_amount" 
                               class="form-control" 
                               placeholder="Type amount manually" 
                               style="text-align: center; font-size: 1.5rem; padding: 15px;"
                               min="0"
                               step="1">
                    </div>

                    <!-- Quick Amount Buttons -->
                    <div class="quick-amounts-grid">
                        <button type="button" class="btn-amount" onclick="setAmount(100)">100</button>
                        <button type="button" class="btn-amount" onclick="setAmount(200)">200</button>
                        <button type="button" class="btn-amount" onclick="setAmount(300)">300</button>
                        <button type="button" class="btn-amount" onclick="setAmount(400)">400</button>
                        <button type="button" class="btn-amount" onclick="setAmount(500)">500</button>
                        <button type="button" class="btn-amount" onclick="setAmount(600)">600</button>
                        <button type="button" class="btn-amount" onclick="setAmount(700)">700</button>
                        <button type="button" class="btn-amount" onclick="setAmount(800)">800</button>
                        <button type="button" class="btn-amount" onclick="setAmount(900)">900</button>
                        <button type="button" class="btn-amount" onclick="setAmount(1000)">1000</button>
                    </div>

                    <div class="quick-amounts-grid">
                        <button type="button" class="btn-amount" onclick="setAmount(2000)">2000</button>
                        <button type="button" class="btn-amount" onclick="setAmount(3000)">3000</button>
                        <button type="button" class="btn-amount" onclick="setAmount(4000)">4000</button>
                        <button type="button" class="btn-amount" onclick="setAmount(5000)">5000</button>
                        <button type="button" class="btn-amount" onclick="setAmount(6000)">6000</button>
                        <button type="button" class="btn-amount" onclick="setAmount(7000)">7000</button>
                        <button type="button" class="btn-amount" onclick="setAmount(8000)">8000</button>
                        <button type="button" class="btn-amount" onclick="setAmount(9000)">9000</button>
                        <button type="button" class="btn-amount" onclick="setAmount(10000)">10000</button>
                    </div>

                    <input type="hidden" name="bet_amount" id="bet_amount" value="0">

                    <!-- Bet Type Buttons -->
                    <div class="bet-type-buttons">
                        <button type="button" class="btn-bet-type btn-meron" onclick="placeBet('meron')">
                            MERON
                        </button>
                        <button type="button" class="btn-bet-type btn-draw" onclick="placeBet('draw')">
                            DRAW
                        </button>
                        <button type="button" class="btn-bet-type btn-wala" onclick="placeBet('wala')">
                            WALA
                        </button>
                    </div>

                    <!-- Payout Display -->
                    <div class="payout-display-box">
                        <h2>PAYOUT HERE</h2>
                    </div>
                </form>
            </div>
        </div>

        <!-- Right Sidebar -->
        <div class="right-sidebar">
            <div class="money-on-hand">
                <h3>MONEY ON HAND</h3>
                <div class="money-info">
                    <label>Teller:</label>
                    <span class="value"><?php echo $currentUser['full_name']; ?></span>
                </div>
                <div class="money-info">
                    <label>Date:</label>
                    <span class="value"><?php echo date('m/d/Y, h:i:s A'); ?></span>
                </div>
                <div class="money-info">
                    <label>Cash:</label>
                    <span class="cash-value">₱<?php echo number_format($balance, 3); ?></span>
                </div>
                <button class="btn-print" onclick="window.print()">PRINT</button>
            </div>
        </div>
    </div>

    <script>
let meronOdds = <?php echo $current_fight ? $current_fight['meron_odds'] : 1; ?>;
let walaOdds = <?php echo $current_fight ? $current_fight['wala_odds'] : 1; ?>;
let hasFight = <?php echo $current_fight ? 'true' : 'false'; ?>;
let currentFightId = <?php echo $current_fight ? $current_fight['id'] : 'null'; ?>;
let currentAmount = 0;

function updateDisplay() {
    const amountBox = document.querySelector('.amount-display-box h2');
    amountBox.textContent = '₱' + currentAmount.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    document.getElementById('bet_amount').value = currentAmount;
}

function setAmount(amount) {
    currentAmount = amount;
    updateDisplay();
    document.getElementById('manual_amount').value = amount > 0 ? amount : '';
}

function addAmount(amount) {
    currentAmount += amount;
    updateDisplay();
}

function subtractAmount(amount) {
    currentAmount = Math.max(0, currentAmount - amount);
    updateDisplay();
}

function clearAmount() {
    currentAmount = 0;
    updateDisplay();
}

function clearAll() {
    if (confirm('Clear all bets and reset amount?')) {
        clearAmount();
    }
}

// Manual input handler
document.getElementById('manual_amount').addEventListener('input', function() {
    const value = parseInt(this.value) || 0;
    setAmount(value);
});

function placeBet(betOn) {
    if (!hasFight) {
        alert('No active fight! Please wait for a fight to open.');
        return;
    }
    
    if (currentAmount <= 0) {
        alert('Please enter a bet amount!');
        return;
    }
    
    if (currentAmount > <?php echo $balance; ?>) {
        alert('Insufficient balance!');
        return;
    }
    
    let odds = 1.00;
    if (betOn === 'meron') {
        odds = meronOdds;
    } else if (betOn === 'wala') {
        odds = walaOdds;
    }
    
    const payout = currentAmount * odds;
    
    if (confirm(`Place bet on ${betOn.toUpperCase()}?\n\nAmount: ₱${currentAmount.toLocaleString()}\nOdds: ${odds}\nPotential Payout: ₱${payout.toLocaleString()}`)) {
        document.getElementById('bet_on_input').value = betOn;
        document.getElementById('betForm').submit();
    }
}

// Auto-refresh fight status
function checkFightStatus() {
    fetch('ajax_fight_status.php')
        .then(response => response.json())
        .then(data => {
            if (data.status === 'open') {
                // Store old state
                const wasNoFight = !hasFight;
                const isNewFight = currentFightId !== data.fight_id;
                
                // Update odds
                meronOdds = parseFloat(data.meron_odds);
                walaOdds = parseFloat(data.wala_odds);
                
                // Update fight state
                hasFight = true;
                currentFightId = data.fight_id;
                
                // Update hidden field
                document.querySelector('input[name="fight_id"]').value = data.fight_id;
                
                // Show notification for new fight
                if (wasNoFight || isNewFight) {
                    // Update page header
                    const headerElement = document.querySelector('.betting-header');
                    if (headerElement) {
                        headerElement.textContent = 'PLACE BET | OPEN BETTING - FIGHT #' + data.fight_number;
                    }
                }
            } else {
                // Fight closed
                if (hasFight) {
                    hasFight = false;
                    currentFightId = null;
                    
                    const headerElement = document.querySelector('.betting-header');
                    if (headerElement) {
                        headerElement.textContent = 'PLACE BET | WAITING FOR FIGHT...';
                    }
                }
            }
        })
        .catch(error => console.error('Error checking fight status:', error));
}

// Check fight status every 2 seconds
setInterval(checkFightStatus, 2000);

// Initialize display
updateDisplay();

// Generate QR code for receipt if bet was placed
<?php if (isset($success_bet)): ?>
document.addEventListener('DOMContentLoaded', function() {
    const qrContainer = document.getElementById('qrcode');
    if (qrContainer) {
        new QRCode(qrContainer, {
            text: '<?php echo $success_bet['bet_number']; ?>',
            width: 80,
            height: 80,
            colorDark: '#000000',
            colorLight: '#ffffff',
            correctLevel: QRCode.CorrectLevel.M
        });
    }
});
<?php endif; ?>

// Print receipt function
function printReceipt() {
    const receiptContent = document.getElementById('receipt').innerHTML;
    const printWindow = window.open('', '_blank', 'width=350,height=500');
    printWindow.document.write(`
        <html>
        <head>
            <title>Bet Receipt</title>
            <style>
                body {
                    margin: 0;
                    padding: 20px;
                    font-family: Arial, sans-serif;
                }
                @media print {
                    body { margin: 0; padding: 10px; }
                }
            </style>
        </head>
        <body>
            ${receiptContent}
            <script>
                window.onload = function() {
                    window.print();
                    window.onafterprint = function() {
                        window.close();
                    };
                };
            <\/script>
        </body>
        </html>
    `);
    printWindow.document.close();
    
    // Hide notification after printing
    setTimeout(function() {
        document.getElementById('success-notification').style.display = 'none';
        // Clear session by redirecting without query parameter
        window.history.replaceState({}, document.title, 'betting.php');
        // Clear from server session
        fetch('betting.php?clear_notification=1');
    }, 500);
}

    </script>
</body>
</html>
