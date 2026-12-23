PHARMACY MANAGEMENT SYSTEM  (PHP + MySQL + Bootstrap 5)

SETUP ON XAMPP
1. Copy the "pharmacy" folder into C:\xampp\htdocs\
2. Start Apache and MySQL in the XAMPP Control Panel.
3. Open http://localhost/phpmyadmin -> Import -> choose database/schema.sql -> Go.
4. Open http://localhost/pharmacy/install.php and create the Super Admin account.
5. DELETE install.php, then log in at http://localhost/pharmacy/
   (Needs internet for Bootstrap, icons and Chart.js, which load from a CDN.)

SETTINGS TO CHECK
- config/app.php : BASE_URL (folder name), APP_DEBUG, SESSION_IDLE_MINUTES, time zone
- config/db.php  : database host, name, user, password

GOING LIVE ON A HOSTING SERVER
1. Create a MySQL database + user in your hosting panel, import database/schema.sql
   (remove the first two lines CREATE DATABASE / USE if your host does not allow them).
2. Upload the folder, then edit config/db.php and config/app.php (BASE_URL, APP_DEBUG = false).
3. Run install.php once, then delete it.
4. Use HTTPS only. Change the MySQL root password on XAMPP if the computer is on a network.
5. Make sure assets/uploads/medicines and assets/uploads/logo are writable by the web server.
6. BACKUP: export the database from phpMyAdmin (or mysqldump) daily/weekly and keep a copy
   of assets/uploads. Test restoring a backup at least once.
