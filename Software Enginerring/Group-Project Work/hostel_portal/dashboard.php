<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/notice_helper.php';

$user = requireRole(['student']);
$pdo = getPDO();
$bookingService = createBookingService();
$bookingService->expireOverdueHolds();

// Fetch student's active or latest booking
$stmt = $pdo->prepare(
    "SELECT b.*, r.hostel_id, r.block_name, r.room_number, r.room_gender, r.room_facilities, r.capacity, r.price_per_bed,
            h.name AS hostel_name, h.location, h.porter_id,
            ptr.full_name AS porter_name, ptr.phone AS porter_phone, ptr.email AS porter_email,
            p.paystack_reference, p.status AS payment_status, p.paid_at
     FROM bookings b
     INNER JOIN rooms r ON r.id = b.room_id
     INNER JOIN hostels h ON h.id = r.hostel_id
     LEFT JOIN users ptr ON ptr.id = h.porter_id
     LEFT JOIN payments p ON p.booking_id = b.id
     WHERE b.student_id = ?
     ORDER BY b.id DESC LIMIT 1"
);
$stmt->execute([$user['id']]);
$booking = $stmt->fetch();
$smsLog = null;
if ($booking) {
    $sLogStmt = $pdo->prepare(
        "SELECT details, created_at FROM audit_logs
         WHERE reference_id = ? AND event_name IN ('BOOKING_HOLD_CREATED', 'PAYMENT_CONFIRMED')
         ORDER BY id DESC LIMIT 1"
    );
    $sLogStmt->execute([$booking['id']]);
    $smsLog = $sLogStmt->fetch();
}

// Handle Paystack initiation or hold cancellation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $booking) {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'pay_now') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $callbackUrl = $scheme . '://' . $host . BASE_URL . '/payment/callback.php';
            $authUrl = $bookingService->startPayment((int)$booking['id'], (int)$user['id'], $callbackUrl);
            header('Location: ' . $authUrl);
            exit;
        } elseif ($action === 'cancel_hold') {
            $bookingService->cancelPendingBooking((int)$booking['id'], (int)$user['id']);
            setFlash('success', 'Your pending reservation has been cancelled and the bed has been released.');
            header('Location: ' . BASE_URL . '/student/dashboard.php');
            exit;
        }
    } catch (Throwable $e) {
        setFlash('error', $e->getMessage());
        header('Location: ' . BASE_URL . '/student/dashboard.php');
        exit;
    }
}

$assignedHallInfo = null;
$assignedHallFreeBeds = 0;
if (!empty($user['assigned_hall_id'])) {
    $ahStmt = $pdo->prepare(
        "SELECT h.id, h.name, h.location,
                ptr.full_name AS porter_name, ptr.phone AS porter_phone, ptr.email AS porter_email,
                (SELECT COALESCE(SUM(r.available_beds), 0) FROM rooms r WHERE r.hostel_id = h.id AND r.room_gender = ?) AS free_for_sex
         FROM hostels h
         LEFT JOIN users ptr ON ptr.id = h.porter_id
         WHERE h.id = ? LIMIT 1"
    );
    $ahStmt->execute([$user['gender'], $user['assigned_hall_id']]);
    $assignedHallInfo = $ahStmt->fetch();
    $assignedHallFreeBeds = $assignedHallInfo ? (int)$assignedHallInfo['free_for_sex'] : 0;
}
$studentLevel = (string)($user['student_level'] ?? '100');

$activeHostelId = $booking ? (int)$booking['hostel_id'] : null;
$activeRoomId = $booking ? (int)$booking['room_id'] : null;
$notices = getStudentRelevantNotices($pdo, (int)$user['id'], $activeHostelId, $activeRoomId);

$pageTitle = 'Student Dashboard - ' . APP_NAME;
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1>Student Dashboard</h1>
    <div>
        <a href="<?= e(BASE_URL) ?>/student/rooms.php" class="btn btn-primary">Browse Available Rooms</a>
        <a href="<?= e(BASE_URL) ?>/student/tickets.php" class="btn btn-secondary">Maintenance Issues</a>
    </div>
</div>

<?php if (!$booking): ?>
    <?php if ($studentLevel === '100' && $assignedHallInfo): ?>
        <?php if ($assignedHallFreeBeds > 0): ?>
            <div class="card" style="border-left:5px solid #15803d; background:#f0fdf4;">
                <h3 style="color:#166534; margin-bottom:6px;">Level 100 Admission Hall Allocation: <?= e($assignedHallInfo['name']) ?></h3>
                <p style="margin-bottom:10px;">Your admission letter places you in <strong><?= e($assignedHallInfo['name']) ?></strong> (<?= e($assignedHallInfo['location']) ?>). There are currently <strong><?= $assignedHallFreeBeds ?> bed(s)</strong> left for your gender—register and pay early before spaces fill up!</p>
                <a href="<?= e(BASE_URL) ?>/student/rooms.php?hostel_id=<?= (int)$assignedHallInfo['id'] ?>" class="btn btn-success">View <?= e($assignedHallInfo['name']) ?> Rooms &amp; Gallery</a>
            </div>
        <?php else: ?>
            <div class="card" style="border-left:5px solid #b45309; background:#fffbeb;">
                <h3 style="color:#92400e; margin-bottom:6px;"><?= e($assignedHallInfo['name']) ?> Is Currently Full</h3>
                <p style="margin-bottom:10px;">All beds in your assigned University Hall (<strong><?= e($assignedHallInfo['name']) ?></strong>) have been taken by early payers. Browse accredited <strong>Private Affiliated Hostels</strong> with photo &amp; video tours below.</p>
                <a href="<?= e(BASE_URL) ?>/student/rooms.php?ownership_type=Private_Affiliated" class="btn btn-primary">Explore Affiliated Private Hostels</a>
            </div>
        <?php endif; ?>
    <?php elseif ($studentLevel !== '100'): ?>
        <?php
            $openHallBedsStmt = $pdo->prepare(
                "SELECT COALESCE(SUM(r.available_beds), 0)
                 FROM rooms r
                 INNER JOIN hostels h ON h.id = r.hostel_id
                 WHERE h.ownership_type = 'University_Owned' AND r.room_gender = ? AND r.available_beds > 0"
            );
            $openHallBedsStmt->execute([$user['gender']]);
            $openHallBeds = (int)$openHallBedsStmt->fetchColumn();
        ?>
        <div class="card" style="border-left:5px solid #1e3a5f; background:#eff6ff;">
            <h3 style="color:#1e3a5f; margin-bottom:6px;">Level <?= e($studentLevel) ?> Room Options</h3>
            <p style="margin-bottom:10px;">You are not restricted to your former Level 100 hall. You can book any accredited <strong>Private Affiliated Hostel</strong> or take any of the <strong><?= $openHallBeds ?> empty bed space(s)</strong> available in any University Hall.</p>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <a href="<?= e(BASE_URL) ?>/student/rooms.php?ownership_type=Private_Affiliated" class="btn btn-primary">Browse Affiliated Private Hostels</a>
                <?php if ($openHallBeds > 0): ?>
                    <a href="<?= e(BASE_URL) ?>/student/rooms.php?ownership_type=University_Owned" class="btn btn-secondary">View Open University Hall Spaces (<?= $openHallBeds ?> Free)</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<div class="card">
    <h2>Student Profile &amp; Contact Details</h2>
    <table>
        <tr>
            <th>Full Name</th>
            <td><strong><?= e($user['full_name']) ?></strong></td>
            <th>Index Number</th>
            <td><strong><?= e($user['index_number'] ?? 'N/A') ?></strong></td>
        </tr>
        <tr>
            <th>Department</th>
            <td><?= e($user['department'] ?? 'Not Specified') ?></td>
            <th>Course / Programme</th>
            <td><?= e($user['course'] ?? 'Not Specified') ?></td>
        </tr>
        <tr>
            <th>Mobile Number (SMS Alerts)</th>
            <td><strong><?= e($user['phone']) ?></strong></td>
            <th>E-mail Address</th>
            <td><?= e($user['email']) ?></td>
        </tr>
    </table>
</div>

<?php
    $porterFacilityName = null;
    $porterName = null;
    $porterPhone = null;
    $porterEmail = null;

    if ($booking && !empty($booking['hostel_name'])) {
        $porterFacilityName = $booking['hostel_name'];
        $porterName = $booking['porter_name'] ?? null;
        $porterPhone = $booking['porter_phone'] ?? null;
        $porterEmail = $booking['porter_email'] ?? null;
    } elseif ($assignedHallInfo) {
        $porterFacilityName = $assignedHallInfo['name'];
        $porterName = $assignedHallInfo['porter_name'] ?? null;
        $porterPhone = $assignedHallInfo['porter_phone'] ?? null;
        $porterEmail = $assignedHallInfo['porter_email'] ?? null;
    }
?>
<?php if ($porterFacilityName): ?>
    <div class="card" style="border-left:4px solid #1e3a5f; background:#f8fafc;">
        <h2>My Hall / Hostel Porter Contact (<?= e($porterFacilityName) ?>)</h2>
        <?php if (!empty($porterName)): ?>
            <p class="muted-note">Reach out directly to your hall/hostel porter for check-in assistance, room keys, or urgent lodge matters.</p>
            <table>
                <tr>
                    <th>Porter Name</th>
                    <td><strong><?= e($porterName) ?></strong></td>
                    <th>Assigned Hall / Hostel</th>
                    <td><?= e($porterFacilityName) ?></td>
                </tr>
                <tr>
                    <th>Direct Phone Number</th>
                    <td><strong><?= e((string)$porterPhone) ?></strong></td>
                    <th>Official E-mail</th>
                    <td><?= e((string)$porterEmail) ?></td>
                </tr>
            </table>
            <div style="margin-top:12px; display:flex; gap:10px; flex-wrap:wrap;">
                <?php if (!empty($porterPhone)): ?>
                    <?php $cleanDial = preg_replace('/\D+/', '', (string)$porterPhone); ?>
                    <a href="tel:<?= e($cleanDial) ?>" class="btn btn-success btn-sm">Call Porter (<?= e((string)$porterPhone) ?>)</a>
                    <a href="sms:<?= e($cleanDial) ?>" class="btn btn-primary btn-sm">Send SMS to Porter</a>
                <?php endif; ?>
                <?php if (!empty($porterEmail)): ?>
                    <a href="mailto:<?= e((string)$porterEmail) ?>?subject=<?= rawurlencode('Student Inquiry - ' . $porterFacilityName . ' (' . $user['index_number'] . ')') ?>" class="btn btn-secondary btn-sm">Send E-mail</a>
                <?php endif; ?>
                <?php if ($booking && in_array($booking['status'], ['Confirmed', 'Checked_In'], true)): ?>
                    <a href="<?= e(BASE_URL) ?>/student/tickets.php" class="btn btn-secondary btn-sm">Report Room Issue to Porter</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <p class="muted-note" style="margin:0;">No porter has been assigned to <strong><?= e($porterFacilityName) ?></strong> by the Administrator yet.</p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="grid-3" style="margin-bottom:20px;">
    <div class="stat-box">
        <div class="label">Student Index Number</div>
        <div class="value" style="font-size:1.3rem;"><?= e($user['index_number']) ?></div>
    </div>
    <div class="stat-box">
        <div class="label">Eligible Room Category</div>
        <div class="value" style="font-size:1.25rem;"><?= $user['gender'] === 'M' ? 'Male-Only Rooms' : 'Female-Only Rooms' ?></div>
    </div>
    <div class="stat-box">
        <div class="label">Current Booking Status</div>
        <div class="value" style="font-size:1.3rem;"><?= $booking ? e($booking['status']) : 'No Active Booking' ?></div>
    </div>
</div>

<div class="card">
    <h2>My Hostel Allocation (<?= e(getCurrentAcademicYear()) ?>)</h2>
    <?php if (!$booking): ?>
        <p style="margin-bottom:14px;">You have not reserved a hostel bed for the current academic year (Semesters 1 &amp; 2) yet.</p>
        <a href="<?= e(BASE_URL) ?>/student/rooms.php" class="btn btn-primary">Find &amp; Reserve a Bed</a>
    <?php else: ?>
        <table>
            <tr>
                <th>Booking Code</th>
                <td><strong><?= e($booking['booking_code']) ?></strong></td>
                <th>Status</th>
                <td><span class="badge badge-<?= e(strtolower($booking['status'])) ?>"><?= e($booking['status']) ?></span></td>
            </tr>
            <tr>
                <th>Hostel Name</th>
                <td><?= e($booking['hostel_name']) ?> (<?= e($booking['location']) ?>)</td>
                <th>Room &amp; Capacity</th>
                <td><strong><?= e($booking['block_name']) ?> &mdash; Room <?= e($booking['room_number']) ?></strong> (<?= (int)$booking['capacity'] ?> in a room, <?= $booking['room_gender'] === 'M' ? 'Male Only' : 'Female Only' ?>)<br><small><?= e($booking['room_facilities']) ?></small></td>
            </tr>
            <tr>
                <th>Academic Year Fee (Sem 1 &amp; 2)</th>
                <td>GHS <?= number_format((float)$booking['price_per_bed'], 2) ?></td>
                <th>Payment Ref</th>
                <td><?= e($booking['paystack_reference'] ?? 'N/A') ?></td>
            </tr>
            <?php if ($booking['status'] === 'Pending_Payment'): ?>
                <tr>
                    <th>Hold Expires At</th>
                    <td colspan="3" style="color:#b91c1c; font-weight:600;"><?= e($booking['expires_at']) ?> (Complete payment before expiry)</td>
                </tr>
            <?php endif; ?>
        </table>

        <div style="margin-top:16px; display:flex; gap:10px; flex-wrap:wrap;">
            <?php if ($booking['status'] === 'Pending_Payment'): ?>
                <form method="post" action="">
                    <input type="hidden" name="action" value="pay_now">
                    <button type="submit" class="btn btn-success">Pay Deposit via Paystack (GHS <?= number_format((float)$booking['price_per_bed'], 2) ?>)</button>
                </form>
                <form method="post" action="" onsubmit="return confirm('Cancel this pending bed reservation?');">
                    <input type="hidden" name="action" value="cancel_hold">
                    <button type="submit" class="btn btn-danger">Cancel Reservation</button>
                </form>
            <?php elseif (in_array($booking['status'], ['Confirmed', 'Checked_In'], true)): ?>
                <a href="<?= e(BASE_URL) ?>/student/clearance_slip.php?id=<?= (int)$booking['id'] ?>" class="btn btn-primary">View / Print Clearance Slip</a>
            <?php else: ?>
                <a href="<?= e(BASE_URL) ?>/student/rooms.php" class="btn btn-primary">Book Another Room</a>
            <?php endif; ?>
        </div>
        <?php if ($smsLog): ?>
        <div class="evidence-preview-box" style="margin-top:14px;">
            <strong>SMS Registration Evidence Dispatched to <?= e($user['phone']) ?> (<?= e($smsLog['created_at']) ?>):</strong><br>
            <span style="font-size:0.9rem;"><?= e($smsLog['details']) ?></span>
        </div>
    <?php endif; ?>
<?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
