# Sabungan - Cockfighting Tournament Management System

A comprehensive web-based management system for legal cockfighting tournaments with admin panel, teller interface, and live TV display.

## Features

### Admin Panel
- **Dashboard**: Overview of events, fights, and financial statistics
- **Events Management**: Create and manage cockfighting events
- **Fights Management**: Set up fights with odds for Meron (red) and Wala (blue)
- **Fight Results**: Declare winners and automatically process bet payouts
- **Staff Management**: Manage tellers and staff accounts
- **Petty Cash**: Allocate funds to tellers for betting operations
- **Transactions**: Complete transaction history and monitoring
- **Reports**: Comprehensive analytics and performance reports

### Teller Interface
- **Petty Cash Balance**: Real-time balance tracking
- **Place Bets**: Easy betting interface for Meron, Wala, or Draw
- **My Bets**: View all placed bets and their status
- **Transactions**: Personal transaction history

### TV Display
- **Live Fight Display**: Full-screen display showing current open fight
- **Fighter Information**: Meron vs Wala with odds and payouts
- **Winners Ticker**: Scrolling slideshow of recent fight results
- **Auto-refresh**: Updates every 5 seconds

## Installation

### Requirements
- XAMPP (Apache + MySQL + PHP 7.4+)
- Web browser

### Setup Instructions

1. **Start XAMPP**
   - Start Apache and MySQL services

2. **Create Database**
   - Open phpMyAdmin (http://localhost/phpmyadmin)
   - Import the database schema:
     ```
     mysql -u root -p < database/schema.sql
     ```
   Or manually run the SQL in `database/schema.sql`

3. **Configure Database** (if needed)
   - Edit `config/database.php` if your MySQL credentials are different:
     ```php
     define('DB_HOST', 'localhost');
     define('DB_USER', 'root');
     define('DB_PASS', '');
     define('DB_NAME', 'sabungan_db');
     ```

4. **Access the System**
   - Open browser and go to: http://localhost/sabungan
   - Default admin login:
     - Username: `admin`
     - Password: `admin123`

## Usage Guide

### For Administrators

1. **Create Event**
   - Go to Events → Add New Event
   - Fill in event details (name, date, location)

2. **Set Up Fights**
   - Go to Fights → Select Event
   - Add fights with fighter names and odds

3. **Manage Tellers**
   - Go to Staff Management → Add Staff
   - Create teller accounts

4. **Allocate Petty Cash**
   - Go to Petty Cash → Allocate Cash
   - Send funds to tellers (e.g., ₱10,000)

5. **Open Fight for Betting**
   - Go to Fights → Click "Open" on a pending fight
   - Fight will appear on TV display and teller betting interface

6. **Close Fight**
   - When betting period ends, click "Close"

7. **Declare Winner**
   - Go to Fight Results
   - Click Meron, Wala, or Draw button
   - System automatically processes all payouts

### For Tellers

1. **Check Balance**
   - View petty cash balance on dashboard

2. **Place Bets**
   - Go to Place Bets
   - Select fight and choose Meron/Wala/Draw
   - Enter customer name (optional) and bet amount
   - System shows potential payout
   - Confirm bet

3. **View Bets**
   - Go to My Bets to see all placed bets
   - Filter by status (pending, won, lost)

### TV Display Setup

1. **Open Display in Browser**
   - Go to: http://localhost/sabungan/display/tv-display.php

2. **Full Screen**
   - Press F11 for full-screen mode

3. **Display Features**
   - Shows current open fight
   - Meron (Red) on left, Wala (Blue) on right
   - Draw option at bottom
   - Winners ticker scrolling at bottom
   - Auto-refreshes every 5 seconds

## System Workflow

1. Admin creates event and fights
2. Admin allocates petty cash to tellers
3. Admin opens fight for betting
4. Tellers place bets for customers
5. Fight displayed on TV screen
6. Admin closes fight when betting ends
7. Admin declares winner
8. System automatically:
   - Processes winning bets
   - Credits teller balances with payouts
   - Updates fight results
   - Adds winner to ticker slideshow

## Database Tables

- `users` - Admin, tellers, and staff
- `events` - Cockfighting events
- `fights` - Individual fights with odds
- `bets` - All placed bets
- `petty_cash` - Cash allocations to tellers
- `teller_balance` - Real-time teller balances
- `transactions` - Complete transaction log
- `fight_results` - Historical fight results

## Security Notes

- Change default admin password immediately
- Use strong passwords for all accounts
- Keep database credentials secure
- Regular backups recommended

## Support

For issues or questions:
- Check database connection in `config/database.php`
- Verify XAMPP services are running
- Check PHP error logs in XAMPP control panel

## License

This system is intended for legal cockfighting tournaments only. Ensure compliance with local regulations.

---

**Developed for legal cockfighting tournament management**
