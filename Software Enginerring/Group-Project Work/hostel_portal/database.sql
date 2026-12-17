-- Campus Hostel Booking and Issue Portal
-- MySQL 8.0 Clean Production Schema (v22 - Blank System Ready for Fresh Population)
-- Run in phpMyAdmin or MySQL CLI

CREATE DATABASE IF NOT EXISTS campus_hostel_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE campus_hostel_db;

-- Dedicated local application user (keeps MySQL root password private)
CREATE USER IF NOT EXISTS 'hostel_user'@'localhost' IDENTIFIED BY 'HostelPass2026!';
CREATE USER IF NOT EXISTS 'hostel_user'@'127.0.0.1' IDENTIFIED BY 'HostelPass2026!';
GRANT ALL PRIVILEGES ON campus_hostel_db.* TO 'hostel_user'@'localhost';
GRANT ALL PRIVILEGES ON campus_hostel_db.* TO 'hostel_user'@'127.0.0.1';
FLUSH PRIVILEGES;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS portal_settings;
DROP TABLE IF EXISTS notices;
DROP TABLE IF EXISTS audit_logs;
DROP TABLE IF EXISTS maintenance_tickets;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS bookings;
DROP TABLE IF EXISTS hostel_media;
DROP TABLE IF EXISTS rooms;
DROP TABLE IF EXISTS hostels;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    index_number VARCHAR(30) NULL UNIQUE,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    phone VARCHAR(25) NOT NULL,
    department VARCHAR(120) NULL,
    course VARCHAR(120) NULL,
    gender ENUM('M', 'F') NOT NULL,
    student_level ENUM('100', '200', '300', '400') NOT NULL DEFAULT '100',
    assigned_hall_id INT NULL,
    role ENUM('student', 'porter', 'admin') NOT NULL DEFAULT 'student',
    password_hash VARCHAR(255) NOT NULL,
    account_status ENUM('Active', 'Blacklisted') NOT NULL DEFAULT 'Active',
    blacklist_reason VARCHAR(255) NULL,
    blacklisted_at DATETIME NULL,
    terms_accepted_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE hostels (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    gender_type ENUM('M', 'F', 'Mixed') NOT NULL DEFAULT 'Mixed',
    ownership_type ENUM('University_Owned', 'Private_Affiliated') NOT NULL DEFAULT 'University_Owned',
    owner_name VARCHAR(120) NOT NULL DEFAULT 'University Halls Directorate',
    paystack_subaccount VARCHAR(80) NULL,
    commission_rate DECIMAL(5, 2) NOT NULL DEFAULT 0.00,
    location VARCHAR(120) NOT NULL,
    porter_id INT NULL,
    total_rooms INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_hostels_porter FOREIGN KEY (porter_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE hostel_media (
    id INT AUTO_INCREMENT PRIMARY KEY,
    hostel_id INT NOT NULL,
    view_category ENUM('Exterior_Compound', 'Room_Interior', 'Washroom_Kitchen', 'Video_Tour') NOT NULL DEFAULT 'Exterior_Compound',
    media_type ENUM('image', 'video') NOT NULL DEFAULT 'image',
    file_path VARCHAR(255) NOT NULL,
    caption VARCHAR(160) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_media_hostel FOREIGN KEY (hostel_id) REFERENCES hostels(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE rooms (
    id INT AUTO_INCREMENT PRIMARY KEY,
    hostel_id INT NOT NULL,
    block_name VARCHAR(60) NOT NULL DEFAULT 'Main Block',
    room_number VARCHAR(20) NOT NULL,
    room_gender ENUM('M', 'F') NOT NULL,
    room_facilities VARCHAR(160) NOT NULL DEFAULT 'Standard Room (Shared Washroom & Shared Kitchen/Porch)',
    capacity INT NOT NULL DEFAULT 4,
    available_beds INT NOT NULL DEFAULT 4,
    price_per_bed DECIMAL(10, 2) NOT NULL,
    CONSTRAINT chk_available_beds CHECK (available_beds >= 0 AND available_beds <= capacity),
    CONSTRAINT uq_hostel_block_room UNIQUE (hostel_id, block_name, room_number),
    CONSTRAINT fk_rooms_hostel FOREIGN KEY (hostel_id) REFERENCES hostels(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE bookings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_code VARCHAR(30) NOT NULL UNIQUE,
    student_id INT NOT NULL,
    room_id INT NOT NULL,
    semester VARCHAR(50) NOT NULL DEFAULT '2026/2027 Academic Year (Sem 1 & 2)',
    status ENUM('Pending_Payment', 'Confirmed', 'Checked_In', 'Expired', 'Cancelled', 'Refunded_Exited') NOT NULL DEFAULT 'Pending_Payment',
    exit_type ENUM('Voluntary_Withdrawal', 'Disciplinary_Expulsion') NULL,
    exit_reason VARCHAR(255) NULL,
    manager_letter_ref VARCHAR(120) NULL,
    months_spent TINYINT UNSIGNED NULL,
    refund_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    exited_at DATETIME NULL,
    expires_at DATETIME NOT NULL,
    checked_in_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_bookings_student FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_bookings_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    paystack_reference VARCHAR(80) NOT NULL UNIQUE,
    amount DECIMAL(10, 2) NOT NULL,
    school_commission DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    owner_payout DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    settlement_account VARCHAR(120) NOT NULL DEFAULT 'University Central Treasury',
    currency CHAR(3) NOT NULL DEFAULT 'GHS',
    channel VARCHAR(40) NULL,
    status ENUM('pending', 'success', 'failed') NOT NULL DEFAULT 'pending',
    refund_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    refund_status ENUM('None', 'Processed') NOT NULL DEFAULT 'None',
    refunded_at DATETIME NULL,
    paid_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_payments_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE maintenance_tickets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_code VARCHAR(30) NOT NULL UNIQUE,
    student_id INT NOT NULL,
    room_id INT NOT NULL,
    category ENUM('Electrical', 'Plumbing', 'Carpentry', 'Other') NOT NULL,
    description TEXT NOT NULL,
    priority ENUM('Low', 'Medium', 'High') NOT NULL DEFAULT 'Medium',
    status ENUM('Open', 'In_Progress', 'Resolved') NOT NULL DEFAULT 'Open',
    porter_notes TEXT NULL,
    materials_used TEXT NULL,
    material_cost DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    service_cost DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    total_cost DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    evidence_media_path VARCHAR(255) NULL,
    evidence_media_type ENUM('image', 'video') NULL,
    approval_status ENUM('Not_Submitted', 'Pending_Verification', 'Approved_Dispatched', 'Rejected') NOT NULL DEFAULT 'Not_Submitted',
    admin_verification_notes TEXT NULL,
    approved_by INT NULL,
    approved_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,
    CONSTRAINT fk_tickets_student FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_tickets_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
    CONSTRAINT fk_tickets_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE notices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    target_scope ENUM('ALL', 'HOSTEL', 'ROOM', 'STUDENT') NOT NULL DEFAULT 'ALL',
    target_hostel_id INT NULL,
    target_room_id INT NULL,
    target_student_id INT NULL,
    notice_type ENUM('Maintenance', 'Charges_Fees', 'Caution_Warning', 'General_Notice') NOT NULL DEFAULT 'General_Notice',
    priority ENUM('Normal', 'Important', 'Urgent') NOT NULL DEFAULT 'Normal',
    title VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    send_sms TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notices_sender FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_notices_hostel FOREIGN KEY (target_hostel_id) REFERENCES hostels(id) ON DELETE CASCADE,
    CONSTRAINT fk_notices_room FOREIGN KEY (target_room_id) REFERENCES rooms(id) ON DELETE CASCADE,
    CONSTRAINT fk_notices_student FOREIGN KEY (target_student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE portal_settings (
    setting_key VARCHAR(60) PRIMARY KEY,
    setting_value VARCHAR(255) NOT NULL,
    updated_by VARCHAR(120) NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO portal_settings (setting_key, setting_value, updated_by) VALUES
('academic_year', '2026/2027 Academic Year (Sem 1 & 2)', 'System Administrator'),
('paystack_mode', 'sandbox', 'System Administrator'),
('paystack_public_key', '', 'System Administrator'),
('paystack_secret_key', '', 'System Administrator'),
('paystack_default_subaccount', '', 'System Administrator');

CREATE TABLE audit_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_name VARCHAR(80) NOT NULL,
    reference_id INT NULL,
    details TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ==========================================================
-- INITIAL SYSTEM ADMINISTRATOR ACCOUNT ONLY (Clean System)
-- Sign in with Username: Hosteladmin | Password: 123456
-- All Porters, Halls/Hostels, Rooms, and Students are created fresh via the portal.
-- ==========================================================
INSERT INTO users (id, index_number, full_name, email, phone, department, course, gender, student_level, assigned_hall_id, role, password_hash, terms_accepted_at) VALUES
(1, 'Hosteladmin', 'System Administrator', 'admin@usted.edu.gh', '0244000001', 'Halls Directorate', 'System Administration', 'M', '100', NULL, 'admin', 'SEED_123456', NOW());
