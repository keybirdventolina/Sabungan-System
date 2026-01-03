<?php
require_once '../config/database.php';

$db = new Database();
$conn = $db->getConnection();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Live Fight Display</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        body {
            margin: 0;
            padding: 0;
            background: #000;
            color: white;
            overflow: hidden;
            font-family: 'Arial Black', sans-serif;
        }
        
        .arena-header {
            background: linear-gradient(180deg, #1a1a2e 0%, #000 100%);
            padding: 15px 0;
            text-align: center;
            border-bottom: 5px solid #FFD700;
        }
        
        .arena-header h1 {
            margin: 0;
            font-size: 3rem;
            color: #FFD700;
            text-shadow: 0 0 30px rgba(255, 215, 0, 0.8);
            letter-spacing: 8px;
        }
        
        .fight-number {
            font-size: 1.5rem;
            color: #FFF;
            margin-top: 5px;
            text-shadow: 0 0 10px rgba(255, 255, 255, 0.5);
        }
        
        .fight-display {
            display: flex;
            height: calc(100vh - 150px);
            position: relative;
        }
        
        .fighter-side {
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 40px;
            position: relative;
        }
        
        .meron-side {
            background: linear-gradient(135deg, #cc0000 0%, #8b0000 100%);
            border-right: 5px solid #FFD700;
        }
        
        .wala-side {
            background: linear-gradient(135deg, #0047AB 0%, #002366 100%);
            border-left: 5px solid #FFD700;
        }
        
        .fighter-label {
            font-size: 4rem;
            font-weight: bold;
            margin-bottom: 30px;
            text-shadow: 0 0 40px rgba(255,255,255,0.6);
            letter-spacing: 10px;
        }
        
        .fighter-name {
            font-size: 5rem;
            font-weight: bold;
            text-align: center;
            text-shadow: 0 0 40px rgba(0,0,0,0.8);
            margin: 30px 0;
            min-height: 120px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .percentage-box {
            background: rgba(0,0,0,0.7);
            border: 4px solid #FFD700;
            border-radius: 20px;
            padding: 40px 60px;
            margin-top: 40px;
            box-shadow: 0 0 40px rgba(255, 215, 0, 0.5);
            text-align: center;
        }
        
        .total-amount {
            font-size: 5rem;
            font-weight: bold;
            color: #FFD700;
            text-shadow: 0 0 30px rgba(255, 215, 0, 0.5);
            line-height: 1.2;
            margin-bottom: 10px;
        }
        
        .percentage-label {
            font-size: 2rem;
            margin-bottom: 20px;
            opacity: 0.9;
        }
        
        .percentage-value {
            font-size: 4rem;
            font-weight: bold;
            text-shadow: 0 0 30px rgba(255,255,255,0.5);
            line-height: 1;
            opacity: 0.9;
        }
        
        .no-fight {
            display: flex;
            justify-content: center;
            align-items: center;
            height: calc(100vh - 150px);
            font-size: 3rem;
            color: #FFD700;
            text-shadow: 0 0 30px rgba(255, 215, 0, 0.5);
        }
        
        .pulse {
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.7; }
        }
    </style>
</head>
<body>
    <div class="arena-header">
        <h1>🐓 COCKFIGHT ARENA 🐓</h1>
        <div class="fight-number" id="fight-info">Loading...</div>
    </div>
    
    <div id="fight-container">
        <div class="no-fight pulse">
            <i class="bi bi-hourglass-split"></i> Waiting for next fight...
        </div>
    </div>
    
    <script>
        let lastUpdateData = null;
        
        function updateDisplay() {
            fetch('ajax_display.php')
                .then(response => response.json())
                .then(data => {
                    if (data) {
                        // Only update if data has changed
                        const dataString = JSON.stringify(data);
                        if (dataString !== lastUpdateData) {
                            lastUpdateData = dataString;
                            displayFight(data);
                        }
                    } else {
                        displayNoFight();
                    }
                })
                .catch(error => {
                    console.error('Error fetching data:', error);
                });
        }
        
        function displayFight(fight) {
            document.getElementById('fight-info').innerHTML = 
                `FIGHT #${fight.fight_number} | ${fight.event_name}`;
            
            const meronTotal = parseFloat(fight.meron_total) || 0;
            const walaTotal = parseFloat(fight.wala_total) || 0;
            
            document.getElementById('fight-container').innerHTML = `
                <div class="fight-display">
                    <div class="fighter-side meron-side">
                        <div class="fighter-label">MERON</div>
                        <div class="percentage-box">
                            <div class="total-amount">${meronTotal.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</div>
                            <div class="percentage-value">${fight.meron_percentage}%</div>
                        </div>
                    </div>
                    
                    <div class="fighter-side wala-side">
                        <div class="fighter-label">WALA</div>
                        <div class="percentage-box">
                            <div class="total-amount">${walaTotal.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</div>
                            <div class="percentage-value">${fight.wala_percentage}%</div>
                        </div>
                    </div>
                </div>
            `;
        }
        
        function displayNoFight() {
            if (!document.querySelector('.no-fight')) {
                document.getElementById('fight-info').textContent = 'No Active Fight';
                document.getElementById('fight-container').innerHTML = `
                    <div class="no-fight pulse">
                        <i class="bi bi-hourglass-split"></i> Waiting for next fight...
                    </div>
                `;
            }
        }
        
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        
        // Update every 1 second for real-time updates
        updateDisplay();
        setInterval(updateDisplay, 1000);
    </script>
</body>
</html>
