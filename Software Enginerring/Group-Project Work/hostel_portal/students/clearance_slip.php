<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$user = requireRole(['student', 'porter', 'admin']);
$pdo = getPDO();
$bookingId = (int)($_GET['id'] ?? 0);

$sql = "SELECT b.*, u.full_name, u.index_number, u.email, u.phone, u.department, u.course, u.gender,
               r.block_name, r.room_number, r.room_gender, r.room_facilities, r.capacity, r.price_per_bed,
               h.name AS hostel_name, h.location, h.ownership_type,
               p.paystack_reference, p.channel, p.paid_at, p.amount AS paid_amount
        FROM bookings b
        INNER JOIN users u ON u.id = b.student_id
        INNER JOIN rooms r ON r.id = b.room_id
        INNER JOIN hostels h ON h.id = r.hostel_id
        LEFT JOIN payments p ON p.booking_id = b.id AND p.status = 'success'
        WHERE b.id = ? AND b.status IN ('Confirmed', 'Checked_In')";
$params = [$bookingId];

if ($user['role'] === 'student') {
    $sql .= " AND b.student_id = ?";
    $params[] = $user['id'];
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$slip = $stmt->fetch();

if (!$slip) {
    setFlash('error', 'Confirmed clearance slip not found.');
    redirectToDashboard($user['role']);
}

$logoUrl = getUstedLogoUrl();
$pageTitle = 'Clearance Slip & Receipt - ' . $slip['booking_code'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="no-print" style="max-width:740px; margin:0 auto 14px auto; display:flex; justify-content:space-between;">
    <a href="<?= e(BASE_URL) ?>/student/dashboard.php" class="btn btn-secondary">Back</a>
    <button onclick="window.print()" class="btn btn-primary">Print Official Clearance Slip &amp; Receipt</button>
</div>

<div class="slip-box">
    <div class="slip-header letterhead-header">
        <img src="<?= e($logoUrl) ?>" alt="USTED Official Logo" class="letterhead-logo">
        <div class="letterhead-text">
            <div class="lh-univ"><?= e(strtoupper(UNIVERSITY_NAME)) ?></div>
            <div class="lh-dept">DIRECTORATE OF HALLS &amp; STUDENT ACCOMMODATION &mdash; KUMASI CAMPUS</div>
            <div class="lh-meta">Official Accommodation Receipt &amp; Check-In Clearance Slip &bull; <strong><?= e($slip['semester']) ?></strong></div>
        </div>
    </div>

    <table>
        <tr>
            <th style="width:32%;">Booking Reference Code</th>
            <td><strong><?= e($slip['booking_code']) ?></strong></td>
        </tr>
        <tr>
            <th>Allocation &amp; Billing Coverage</th>
            <td><strong><?= e(strtoupper($slip['status'])) ?></strong> &mdash; Full Academic Year (Semesters 1 &amp; 2)</td>
        </tr>
        <tr>
            <th>Student Full Name</th>
            <td><strong><?= e($slip['full_name']) ?></strong></td>
        </tr>
        <tr>
            <th>Index Number</th>
            <td><strong><?= e($slip['index_number']) ?></strong></td>
        </tr>
        <tr>
            <th>Department / Programme</th>
            <td><?= e($slip['department'] ?? 'N/A') ?> (<?= e($slip['course'] ?? 'N/A') ?>)</td>
        </tr>
        <tr>
            <th>Gender / Contact Phone</th>
            <td><?= $slip['gender'] === 'M' ? 'Male' : 'Female' ?> | <?= e($slip['phone']) ?></td>
        </tr>
        <tr>
            <th>Assigned Hall / Hostel</th>
            <td>
                <strong><?= e($slip['hostel_name']) ?></strong>
                (<?= $slip['ownership_type'] === 'University_Owned' ? 'University-Owned Hall' : 'Private Affiliated Hostel' ?> &bull; <?= e($slip['location']) ?>)
            </td>
        </tr>
        <tr>
            <th>Block, Room &amp; Capacity</th>
            <td><strong><?= e($slip['block_name']) ?> &mdash; <?= e($slip['room_number']) ?></strong> (<?= (int)$slip['capacity'] ?> in a room, <?= $slip['room_gender'] === 'M' ? 'Male Only' : 'Female Only' ?>)</td>
        </tr>
        <tr>
            <th>Room Facilities</th>
            <td><?= e($slip['room_facilities']) ?></td>
        </tr>
        <tr>
            <th>Academic Year Fee Paid</th>
            <td><strong>GHS <?= number_format((float)($slip['paid_amount'] ?? $slip['price_per_bed']), 2) ?></strong> (Covers Semester 1 &amp; Semester 2)</td>
        </tr>
        <tr>
            <th>Paystack Reference</th>
            <td><?= e($slip['paystack_reference'] ?? 'VERIFIED') ?> (<?= e($slip['channel'] ?? 'online') ?>)</td>
        </tr>
        <tr>
            <th>Payment Date</th>
            <td><?= e($slip['paid_at'] ?? $slip['created_at']) ?></td>
        </tr>
    </table>

    <p style="font-size:0.8rem; color:#475569; margin-top:12px;">
        <strong>Note:</strong> Full payment covers both Semester 1 and Semester 2 of the academic year. In the event of an approved mid-year withdrawal or disciplinary removal after Semester 1, any eligible pro-rata Semester 2 balance is computed by Management less verified room damage charges.
    </p>

    <div style="margin-top:28px; display:flex; justify-content:space-between; font-size:0.9rem;">
        <div>
            ___________________________<br>
            Student Signature &amp; Date
        </div>
        <div>
            ___________________________<br>
            Hall Porter / Directorate Stamp
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
