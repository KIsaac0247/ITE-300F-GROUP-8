# Campus Hostel Booking and Issue Portal

A web application built with **PHP 8**, **MySQL 8.0**, and **Paystack** for managing student hostel bed reservations, deposit payments, porter check-ins, and room maintenance tickets.

## Setup Instructions (XAMPP / Windows)

1. Extract this folder into `C:\xampp\htdocs\hostel_portal`.
2. Place your official school logo image (`USTED LOGO.png` or `USTED LOGO.jpg`) inside `C:\xampp\htdocs\hostel_portal\assets\images\`.
3. Start **Apache** and **MySQL** in the XAMPP Control Panel (or verify standalone MySQL 8.0 is running on port `3306`).
4. Open `http://localhost/phpmyadmin` and import `database.sql` to create a clean `campus_hostel_db` database with only the initial Administrator account.
5. Open `http://localhost/hostel_portal/` in Firefox or Chrome:
   - Sign in as **Administrator** (`Hosteladmin` / `123456`) to create porters, halls, private hostels, rooms, and gallery media.
   - Click **Register** on the login page to register new student accounts.
