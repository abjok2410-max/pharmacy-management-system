# Pharmacy Management System

**PHP | MySQL | Bootstrap 5 | JavaScript**

A web-based Pharmacy Management System developed to simplify pharmacy operations, inventory management, sales, purchases, and user administration.

## Project Overview

This is a personal portfolio project demonstrating practical skills in web development, database management, and business management system development.

## Key Features

- Dashboard for pharmacy operations.
- Medicine and category management.
- Inventory and stock tracking.
- Medicine batch and expiry date management.
- Sales and invoice management.
- Purchase and supplier management.
- Customer management.
- Partial payments and payment tracking.
- User roles and permissions.
- Business settings and audit logs.

## Technologies Used

- PHP
- MySQL
- HTML5
- CSS3
- JavaScript
- Bootstrap 5
- PDO
- Chart.js

## Installation on XAMPP

1. Install XAMPP.
2. Clone or download this repository.
3. Copy the `pharmacy` folder into `C:\xampp\htdocs\`.
4. Start Apache and MySQL.
5. Open phpMyAdmin.
6. Import `database/schema.sql`.
7. Copy `config/db.example.php` and rename the copy to `db.php` in the same `config` folder.
8. Open `config/db.php` and update database credentials.
9. Open `http://localhost/pharmacy/install.php` to create the Super Admin account, if the installer is designed for first-time setup.
10. After successful installation, remove or securely disable `install.php`.
11. Open `http://localhost/pharmacy/`.

## Configuration

Check `config/app.php` for application settings such as:

- Base URL
- Debug mode
- Session timeout
- Time zone

Database connection settings are stored in `config/db.php`.

**Important:** Never upload your actual `config/db.php` credentials to a public repository.

## Database

The database schema is available in:

`database/schema.sql`

The system uses MySQL with InnoDB tables and foreign key relationships.

## Screenshots

### Dashboard
![Dashboard](screenshots/dashboard.png)

### Inventory
![Inventory](screenshots/inventory.png)

### Sales
![Sales](screenshots/sales.png)

### Reports
![Reports](screenshots/reports.png)

## Developer

**Abraham John Kombe**

ICT Student | Web Development | Database Management

Moshi, Kilimanjaro, Tanzania

- GitHub: https://github.com/abjok2410-max
- LinkedIn: https://www.linkedin.com/in/abraham-john-263002408/
- Email: abjok2410@gmail.com

## Project Status

Personal portfolio project. Development and improvements are ongoing.

