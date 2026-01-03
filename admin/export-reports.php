<?php
require_once '../config/database.php';
require_once '../config/session.php';
require_once '../includes/functions.php';

requireLogin();
requireRole(['admin']);

$db = new Database();
$conn = $db->getConnection();

// Get report parameters
$report_type = $_GET['type'] ?? '';
$event_id = $_GET['event_id'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';

// Install PHPSpreadsheet if not installed (using composer autoload or manual include)
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

function styleHeader($sheet, $range) {
    $sheet->getStyle($range)->applyFromArray([
        'font' => [
            'bold' => true,
            'color' => ['rgb' => 'FFFFFF']
        ],
        'fill' => [
            'fillType' => Fill::FILL_SOLID,
            'startColor' => ['rgb' => '4472C4']
        ],
        'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_CENTER,
            'vertical' => Alignment::VERTICAL_CENTER
        ]
    ]);
}

function autoSizeColumns($sheet, $maxColumn) {
    foreach (range('A', $maxColumn) as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }
}

// Generate Event Summary Report
if ($report_type === 'event_summary' && $event_id) {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Event Summary');
    
    // Get event details
    $stmt = $conn->prepare("SELECT * FROM events WHERE id = ?");
    $stmt->execute([$event_id]);
    $event = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Get fight statistics
    $stmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_fights,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_fights,
            SUM(CASE WHEN winner = 'meron' THEN 1 ELSE 0 END) as meron_wins,
            SUM(CASE WHEN winner = 'wala' THEN 1 ELSE 0 END) as wala_wins,
            SUM(CASE WHEN winner = 'draw' THEN 1 ELSE 0 END) as draws,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled
        FROM fights WHERE event_id = ?
    ");
    $stmt->execute([$event_id]);
    $fight_stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Get betting statistics
    $stmt = $conn->prepare("
        SELECT 
            SUM(bet_amount) as total_bets,
            SUM(CASE WHEN bet_on = 'meron' THEN bet_amount ELSE 0 END) as meron_bets,
            SUM(CASE WHEN bet_on = 'wala' THEN bet_amount ELSE 0 END) as wala_bets,
            SUM(CASE WHEN status = 'won' THEN actual_payout ELSE 0 END) as total_payout,
            SUM(CASE WHEN status = 'won' AND bet_on = 'meron' THEN actual_payout ELSE 0 END) as meron_payout,
            SUM(CASE WHEN status = 'won' AND bet_on = 'wala' THEN actual_payout ELSE 0 END) as wala_payout
        FROM bets b
        JOIN fights f ON b.fight_id = f.id
        WHERE f.event_id = ?
    ");
    $stmt->execute([$event_id]);
    $bet_stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $total_bets = floatval($bet_stats['total_bets'] ?? 0);
    $total_payout = floatval($bet_stats['total_payout'] ?? 0);
    $meron_bets = floatval($bet_stats['meron_bets'] ?? 0);
    $wala_bets = floatval($bet_stats['wala_bets'] ?? 0);
    $meron_payout = floatval($bet_stats['meron_payout'] ?? 0);
    $wala_payout = floatval($bet_stats['wala_payout'] ?? 0);
    
    $meron_ggr = $meron_bets * 0.05; // 5% GGR
    $wala_ggr = $wala_bets * 0.05;
    $total_ggr = $total_bets - $total_payout;
    
    // Get teller cash on hand
    $stmt = $conn->prepare("
        SELECT SUM(tb.current_balance) as total_cash_on_hand
        FROM teller_balance tb
        JOIN users u ON tb.teller_id = u.id
    ");
    $stmt->execute();
    $cash_stats = $stmt->fetch(PDO::FETCH_ASSOC);
    $cash_on_hand = floatval($cash_stats['total_cash_on_hand'] ?? 0);
    
    // Build summary report
    $row = 1;
    $data = [
        ['Description', 'Total', ''],
        ['Total Cash-In', number_format($total_bets, 2), number_format($total_bets, 2)],
        ['Total Processed Cash-Out (WIN)', number_format($total_payout, 2), number_format($total_bets - $total_payout, 2)],
        ['Total Processed Cash-Out (DRAW, CANCELLED)', '0.00', number_format($total_bets - $total_payout, 2)],
        ['Total Unprocessed Cash-Out (WIN)', '0.00', number_format($total_bets - $total_payout, 2)],
        ['Total Unprocessed Cash-Out (DRAW, CANCELLED)', '0.00', number_format($total_bets - $total_payout, 2)],
        ['POS MERON Bets GGR', number_format($meron_ggr, 2), number_format($wala_ggr, 2)],
        ['POS WALA Bets GGR', number_format($wala_ggr, 2), '0.00'],
        ['Mobile MERON Bets GGR', '0.00', '0.00'],
        ['Mobile WALA Bets GGR', '0.00', '0.00'],
        ['Cash on Cashiers', '0.00', number_format($cash_on_hand, 2)],
        ['', '', ''],
        ['Event ID: ' . $event['id'], '', ''],
        ['Event Name: ' . $event['event_name'], '', ''],
        ['Event Date: ' . $event['event_date'], '', ''],
        ['Event Date Ended: ' . ($event['status'] === 'completed' ? date('Y-m-d H:i:s') : 'Ongoing'), '', ''],
        ['', '', ''],
        ['Expected Fight', $fight_stats['total_fights'], ''],
        ['Actual Fight', $fight_stats['completed_fights'], ''],
        ['MERON Wins Count', $fight_stats['meron_wins'], ''],
        ['WALA Wins Count', $fight_stats['wala_wins'], ''],
        ['Draw Count', $fight_stats['draws'], ''],
        ['Cancelled Count', $fight_stats['cancelled'], ''],
        ['Expected Revenue', number_format($total_bets * 0.05, 2), ''],
        ['Actual Revenue', number_format($total_ggr, 2), '']
    ];
    
    foreach ($data as $rowData) {
        $sheet->fromArray($rowData, null, 'A' . $row);
        $row++;
    }
    
    styleHeader($sheet, 'A1:C1');
    autoSizeColumns($sheet, 'C');
    
    $filename = 'Event_Summary_' . date('d-m-Y_H-i-s') . '.xlsx';
}

// Generate Bet Summary Report
elseif ($report_type === 'bet_summary' && $event_id) {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Bet Summary');
    
    // Get bet summary by teller
    $stmt = $conn->prepare("
        SELECT 
            u.full_name as bettor,
            COUNT(b.id) as bets,
            SUM(CASE WHEN b.bet_on = 'meron' THEN b.bet_amount ELSE 0 END) as total_meron,
            SUM(CASE WHEN b.bet_on = 'meron' AND b.status = 'won' THEN b.bet_amount ELSE 0 END) as meron_executed,
            SUM(CASE WHEN b.bet_on = 'meron' THEN b.bet_amount ELSE 0 END) * 0.05 as meron_ggr,
            SUM(CASE WHEN b.bet_on = 'wala' THEN b.bet_amount ELSE 0 END) as total_wala,
            SUM(CASE WHEN b.bet_on = 'wala' AND b.status = 'won' THEN b.bet_amount ELSE 0 END) as wala_executed,
            SUM(CASE WHEN b.bet_on = 'wala' THEN b.bet_amount ELSE 0 END) * 0.05 as wala_ggr,
            SUM(b.bet_amount) as total_bets,
            SUM(CASE WHEN b.status = 'won' THEN b.bet_amount ELSE 0 END) as total_executed,
            SUM(b.bet_amount) * 0.05 as total_ggr
        FROM bets b
        JOIN users u ON b.teller_id = u.id
        JOIN fights f ON b.fight_id = f.id
        WHERE f.event_id = ?
        GROUP BY u.id, u.full_name
    ");
    $stmt->execute([$event_id]);
    $bet_summary = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Headers
    $headers = ['Bettor', 'Bets', 'Total Meron', 'Meron (Executed)', 'Meron GGR', 
                'Total Wala', 'Wala (Executed)', 'Wala GGR', 'Total Bets', 
                'Total Bets (Executed)', 'Total GGR'];
    $sheet->fromArray($headers, null, 'A1');
    styleHeader($sheet, 'A1:K1');
    
    // Data
    $row = 2;
    $totals = array_fill(0, 11, 0);
    foreach ($bet_summary as $data) {
        $sheet->fromArray([
            $data['bettor'],
            $data['bets'],
            number_format($data['total_meron'], 2),
            number_format($data['meron_executed'], 2),
            number_format($data['meron_ggr'], 2),
            number_format($data['total_wala'], 2),
            number_format($data['wala_executed'], 2),
            number_format($data['wala_ggr'], 2),
            number_format($data['total_bets'], 2),
            number_format($data['total_executed'], 2),
            number_format($data['total_ggr'], 2)
        ], null, 'A' . $row);
        
        // Sum totals
        $totals[1] += $data['bets'];
        $totals[2] += $data['total_meron'];
        $totals[3] += $data['meron_executed'];
        $totals[4] += $data['meron_ggr'];
        $totals[5] += $data['total_wala'];
        $totals[6] += $data['wala_executed'];
        $totals[7] += $data['wala_ggr'];
        $totals[8] += $data['total_bets'];
        $totals[9] += $data['total_executed'];
        $totals[10] += $data['total_ggr'];
        
        $row++;
    }
    
    // Totals row
    $sheet->fromArray([
        'Total',
        $totals[1],
        number_format($totals[2], 2),
        number_format($totals[3], 2),
        number_format($totals[4], 2),
        number_format($totals[5], 2),
        number_format($totals[6], 2),
        number_format($totals[7], 2),
        number_format($totals[8], 2),
        number_format($totals[9], 2),
        number_format($totals[10], 2)
    ], null, 'A' . $row);
    
    $sheet->getStyle('A' . $row . ':K' . $row)->getFont()->setBold(true);
    autoSizeColumns($sheet, 'K');
    
    $filename = 'Bet_Summary_' . date('d-m-Y_H-i-s') . '.xlsx';
}

// Generate Cash Summary Report
elseif ($report_type === 'cash_summary' && $event_id) {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Cash Summary');
    
    // Get cash summary by teller
    $stmt = $conn->prepare("
        SELECT 
            u.full_name as bettor,
            SUM(b.bet_amount) as cash_in,
            SUM(CASE WHEN b.status = 'won' THEN b.actual_payout ELSE 0 END) as for_cash_out,
            SUM(CASE WHEN b.status = 'won' THEN b.actual_payout ELSE 0 END) as cash_out_processed,
            0 as unpro_win,
            SUM(CASE WHEN b.status = 'draw' THEN b.bet_amount ELSE 0 END) as return_bets,
            0 as unpro_draw,
            0 as unpro_cancelled,
            0 as total_unpro,
            tb.current_balance as cash_on_hand,
            0 as account_balance
        FROM users u
        LEFT JOIN bets b ON u.id = b.teller_id
        LEFT JOIN fights f ON b.fight_id = f.id
        LEFT JOIN teller_balance tb ON u.id = tb.teller_id
        WHERE f.event_id = ? AND u.role = 'teller'
        GROUP BY u.id, u.full_name, tb.current_balance
    ");
    $stmt->execute([$event_id]);
    $cash_summary = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Headers
    $headers = ['Bettor', 'Cash In', 'For Cash Out', 'Cash Out Processed', 'Unpro Win',
                'Return Bets (Draw/Cancelled)', 'Unpro Draw', 'Unpro Cancelled', 
                'Total Unpro', 'Cash On Hand', 'Account Balance'];
    $sheet->fromArray($headers, null, 'A1');
    styleHeader($sheet, 'A1:K1');
    
    // Data
    $row = 2;
    $totals = array_fill(0, 11, 0);
    foreach ($cash_summary as $data) {
        $sheet->fromArray([
            $data['bettor'],
            number_format($data['cash_in'], 2),
            number_format($data['for_cash_out'], 2),
            number_format($data['cash_out_processed'], 2),
            number_format($data['unpro_win'], 2),
            number_format($data['return_bets'], 2),
            number_format($data['unpro_draw'], 2),
            number_format($data['unpro_cancelled'], 2),
            number_format($data['total_unpro'], 2),
            number_format($data['cash_on_hand'], 2),
            number_format($data['account_balance'], 2)
        ], null, 'A' . $row);
        
        $totals[1] += $data['cash_in'];
        $totals[2] += $data['for_cash_out'];
        $totals[3] += $data['cash_out_processed'];
        $totals[4] += $data['unpro_win'];
        $totals[5] += $data['return_bets'];
        $totals[6] += $data['unpro_draw'];
        $totals[7] += $data['unpro_cancelled'];
        $totals[8] += $data['total_unpro'];
        $totals[9] += $data['cash_on_hand'];
        
        $row++;
    }
    
    // Totals
    $sheet->fromArray([
        'Total',
        number_format($totals[1], 2),
        number_format($totals[2], 2),
        number_format($totals[3], 2),
        number_format($totals[4], 2),
        number_format($totals[5], 2),
        number_format($totals[6], 2),
        number_format($totals[7], 2),
        number_format($totals[8], 2),
        number_format($totals[9], 2),
        ''
    ], null, 'A' . $row);
    
    $sheet->getStyle('A' . $row . ':K' . $row)->getFont()->setBold(true);
    autoSizeColumns($sheet, 'K');
    
    $filename = 'Cash_Summary_' . date('d-m-Y_H-i-s') . '.xlsx';
}

// Generate Cash Transfer History Report
elseif ($report_type === 'cash_transfer') {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Cash Transfer History');
    
    // Build WHERE clause
    $where = "1=1";
    $params = [];
    
    if ($date_from && $date_to) {
        $where .= " AND DATE(pc.created_at) BETWEEN ? AND ?";
        $params[] = $date_from;
        $params[] = $date_to;
    }
    
    // Get transfer history
    $stmt = $conn->prepare("
        SELECT 
            pc.created_at as date_time,
            pc.reference_number as transact_no,
            u_from.id as sender_id,
            u_from.full_name as sender,
            u_to.id as receiver_id,
            u_to.full_name as receiver,
            pc.amount,
            CONCAT('COH Transfer to:', u_to.id) as transact_details,
            pc.status
        FROM petty_cash pc
        LEFT JOIN users u_from ON pc.transferred_from = u_from.id
        JOIN users u_to ON pc.teller_id = u_to.id
        WHERE $where
        ORDER BY pc.created_at DESC
    ");
    $stmt->execute($params);
    $transfers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Headers
    $headers = ['Date Time', 'Transact #', 'Sender ID', 'Sender', 'Receiver ID', 
                'Receiver', 'Amount', 'Transact Details', 'Status'];
    $sheet->fromArray($headers, null, 'A1');
    styleHeader($sheet, 'A1:I1');
    
    // Data
    $row = 2;
    foreach ($transfers as $data) {
        $sheet->fromArray([
            date('M d, Y - h:i A', strtotime($data['date_time'])),
            $data['transact_no'],
            $data['sender_id'] ?? 'ADMIN',
            $data['sender'] ?? 'ADMIN',
            $data['receiver_id'],
            $data['receiver'],
            number_format($data['amount'], 2),
            $data['transact_details'],
            strtoupper($data['status'])
        ], null, 'A' . $row);
        $row++;
    }
    
    autoSizeColumns($sheet, 'I');
    
    $filename = 'Cash_Transfer_History_' . date('d-m-Y_H-i-s') . '.xlsx';
}

// Generate Fight GGR Report
elseif ($report_type === 'fight_ggr' && $event_id) {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Fight GGR');
    
    // Get fight GGR data
    $stmt = $conn->prepare("
        SELECT 
            f.id as fid,
            f.fight_number,
            SUM(CASE WHEN b.bet_on = 'meron' THEN b.bet_amount ELSE 0 END) as total_meron_bets,
            SUM(CASE WHEN b.bet_on = 'meron' THEN b.bet_amount ELSE 0 END) * 0.05 as meron_ggr,
            SUM(CASE WHEN b.bet_on = 'wala' THEN b.bet_amount ELSE 0 END) as total_wala_bets,
            SUM(CASE WHEN b.bet_on = 'wala' THEN b.bet_amount ELSE 0 END) * 0.05 as wala_ggr,
            f.meron_odds,
            f.wala_odds,
            f.winner as fight_result,
            SUM(CASE WHEN b.status = 'won' THEN b.actual_payout ELSE 0 END) as cashout_amount,
            (SUM(b.bet_amount) - SUM(CASE WHEN b.status = 'won' THEN b.actual_payout ELSE 0 END)) as ggr,
            (SUM(b.bet_amount) - SUM(CASE WHEN b.status = 'won' THEN b.actual_payout ELSE 0 END)) as ggrr
        FROM fights f
        LEFT JOIN bets b ON f.id = b.fight_id
        WHERE f.event_id = ?
        GROUP BY f.id, f.fight_number, f.meron_odds, f.wala_odds, f.winner
        ORDER BY f.fight_number
    ");
    $stmt->execute([$event_id]);
    $fights = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Headers
    $headers = ['FID', 'Fight#', 'Total Meron Bets', 'Meron GGR', 'Total Wala Bets', 
                'Wala GGR', 'Meron Odds', 'Wala Odds', 'Fight Result', 
                'Cashout Amount', 'GGR', 'GGRR'];
    $sheet->fromArray($headers, null, 'A1');
    styleHeader($sheet, 'A1:L1');
    
    // Data
    $row = 2;
    foreach ($fights as $data) {
        $sheet->fromArray([
            $data['fid'],
            $data['fight_number'],
            number_format($data['total_meron_bets'], 2),
            number_format($data['meron_ggr'], 2),
            number_format($data['total_wala_bets'], 2),
            number_format($data['wala_ggr'], 2),
            number_format($data['meron_odds'], 6),
            number_format($data['wala_odds'], 6),
            strtoupper($data['fight_result'] ?? 'PENDING'),
            number_format($data['cashout_amount'], 2),
            number_format($data['ggr'], 2),
            number_format($data['ggrr'], 2)
        ], null, 'A' . $row);
        $row++;
    }
    
    autoSizeColumns($sheet, 'L');
    
    $filename = 'Fight_Gross_Gaming_Revenue_' . date('d-m-Y_H-i-s') . '.xlsx';
}

// Generate Bet List GGR Report
elseif ($report_type === 'bet_list_ggr' && $event_id) {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Bet List GGR');
    
    // Get all bets for event
    $stmt = $conn->prepare("
        SELECT 
            b.bet_number,
            b.placed_at,
            u.full_name as teller,
            f.fight_number,
            b.bet_on,
            b.bet_amount,
            b.potential_payout,
            b.actual_payout,
            b.status,
            f.winner
        FROM bets b
        JOIN users u ON b.teller_id = u.id
        JOIN fights f ON b.fight_id = f.id
        WHERE f.event_id = ?
        ORDER BY b.placed_at DESC
    ");
    $stmt->execute([$event_id]);
    $bets = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Headers
    $headers = ['Bet Number', 'Date Time', 'Teller', 'Fight#', 'Bet Type', 
                'Amount', 'Odds', 'Potential Payout', 'Status', 'Result'];
    $sheet->fromArray($headers, null, 'A1');
    styleHeader($sheet, 'A1:J1');
    
    // Data
    $row = 2;
    foreach ($bets as $data) {
        $sheet->fromArray([
            $data['bet_number'],
            date('M d, Y - h:i A', strtotime($data['placed_at'])),
            $data['teller'],
            $data['fight_number'],
            strtoupper($data['bet_on']),
            number_format($data['bet_amount'], 2),
            number_format($data['potential_payout'] / $data['bet_amount'], 2),
            number_format($data['actual_payout'], 2),
            strtoupper($data['status']),
            strtoupper($data['winner'] ?? 'PENDING')
        ], null, 'A' . $row);
        $row++;
    }
    
    autoSizeColumns($sheet, 'J');
    
    $filename = 'Bet_List_Gross_Gaming_Revenue_' . date('d-m-Y_H-i-s') . '.xlsx';
}

// Generate Transactions Report
elseif ($report_type === 'transactions') {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Transactions');
    
    // Build WHERE clause
    $where = "1=1";
    $params = [];
    
    if ($date_from && $date_to) {
        $where .= " AND DATE(t.created_at) BETWEEN ? AND ?";
        $params[] = $date_from;
        $params[] = $date_to;
    }
    
    // Get transactions
    $stmt = $conn->prepare("
        SELECT 
            t.reference_number,
            t.transaction_type,
            t.amount,
            t.description,
            u.full_name as user,
            t.created_at
        FROM transactions t
        JOIN users u ON t.user_id = u.id
        WHERE $where
        ORDER BY t.created_at DESC
    ");
    $stmt->execute($params);
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Headers
    $headers = ['Reference #', 'Type', 'Amount', 'Description', 'User', 'Date Time'];
    $sheet->fromArray($headers, null, 'A1');
    styleHeader($sheet, 'A1:F1');
    
    // Data
    $row = 2;
    foreach ($transactions as $data) {
        $sheet->fromArray([
            $data['reference_number'],
            strtoupper(str_replace('_', ' ', $data['transaction_type'])),
            number_format($data['amount'], 2),
            $data['description'],
            $data['user'],
            date('M d, Y - h:i A', strtotime($data['created_at']))
        ], null, 'A' . $row);
        $row++;
    }
    
    autoSizeColumns($sheet, 'F');
    
    $filename = 'Transactions_' . date('d-m-Y_H-i-s') . '.xlsx';
}

else {
    die('Invalid report type or missing parameters');
}

// Output the file
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
