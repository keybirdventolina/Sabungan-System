# Teller Account Setup & Management

## Overview
This system now supports separate teller accounts with individual logins. Each teller will see their own name on the betting page and have their own transaction history.

## Quick Setup

### Option 1: Using Setup Script (Easiest)
1. Open your browser and go to: `http://localhost/sabungan/setup_tellers.php`
2. This will create 3 sample teller accounts:
   - **Username:** teller1 | **Password:** teller123 | **Name:** Maria Santos
   - **Username:** teller2 | **Password:** teller123 | **Name:** Juan Cruz
   - **Username:** teller3 | **Password:** teller123 | **Name:** Ana Reyes

### Option 2: Using Admin Panel (Recommended for Production)
1. Log in as admin (username: `admin`, password: `admin123`)
2. Go to **Teller Management** in the sidebar
3. Click **"Add New Teller"**
4. Fill in the form:
   - Username (must be unique, lowercase, no spaces)
   - Full Name (this will appear on the betting page)
   - Password (save this to give to the teller)
   - Status (Active/Inactive)
5. Click **"Create Teller"**
6. The system will show you the credentials - make sure to save them!

## Teller Login
1. Go to: `http://localhost/sabungan/login.php`
2. Enter the teller's username and password
3. The teller will be redirected to their betting dashboard
4. Their name will appear at the top of the page and in the "Money on Hand" section

## Managing Tellers

### From Admin Panel:
- **View All Tellers:** Admin → Teller Management
- **Edit Teller:** Click "Edit" button next to the teller
- **Reset Password:** Click "Reset Password" button
- **Allocate Cash:** Click "Allocate Cash" to give starting balance to a teller
- **Deactivate:** Change status to "Inactive" to prevent login

## Features

### For Tellers:
- ✅ Separate login credentials
- ✅ Personal name displayed on all pages
- ✅ Individual transaction tracking
- ✅ Personal bet history
- ✅ Cash balance management

### For Admins:
- ✅ Create unlimited teller accounts
- ✅ Reset teller passwords
- ✅ Allocate cash to tellers
- ✅ View all teller balances
- ✅ Activate/deactivate teller accounts
- ✅ Track all teller activities

## Security Notes
- All passwords are hashed using PHP's password_hash()
- Only active accounts can log in
- Tellers can only access their own data
- Admins have full system access

## Troubleshooting

### "Invalid username or password"
- Make sure the account is set to "Active" status
- Check that you're using the correct username (case-sensitive)
- Try resetting the password from the admin panel

### Teller name still shows "System Administrator"
- Make sure you're logged in with a teller account, not the admin account
- Log out and log back in with the teller credentials

### Can't create teller account
- Check that the username doesn't already exist
- Make sure you're logged in as admin
- Verify database connection is working

## Default Credentials

### Admin Account:
- **Username:** admin
- **Password:** admin123

### Sample Teller Accounts (after running setup_tellers.php):
- **Username:** teller1 | **Password:** teller123
- **Username:** teller2 | **Password:** teller123
- **Username:** teller3 | **Password:** teller123

---

**Remember:** Always change default passwords in production environments!
