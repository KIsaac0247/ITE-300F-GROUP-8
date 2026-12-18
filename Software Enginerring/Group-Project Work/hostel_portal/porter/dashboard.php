<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/notice_helper.php';

use App\Observers\SmsAndAuditObserver;

$user = requireRole(['porter', 'admin']);
$pdo = getPDO();
$observer = new SmsAndAuditObserver($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'checkin') {
        $bookingCode = strtoupper(trim((string)($_POST['booking_code'] ?? '')));
        $stmt = $pdo->prepare("SELECT id, status FROM bookings WHERE booking_code = ? LIMIT 1");
        $stmt->execute([$bookingCode]);
        $b = $stmt->fetch();

        if (!$b) {
            setFlash('error', 'Booking code ' . $bookingCode . ' was not found.');
        } elseif ($b['status'] === 'Checked_In') {
            setFlash('error', 'Student with booking ' . $bookingCode . ' is already checked in.');
        } elseif ($b['status'] !== 'Confirmed') {
            setFlash('error', 'Cannot check in: Booking status is ' . $b['status'] . ' (Deposit must be Confirmed first).');
        } else {
            $upd = $pdo->prepare("UPDATE bookings SET status = 'Checked_In', checked_in_at = NOW() WHERE id = ?");
            $upd->execute([$b['id']]);
            $observer->onEvent('STUDENT_CHECKED_IN', [
                'reference_id' => (int)$b['id'],
                'details'      => "Porter {$user['full_name']} checked in booking {$bookingCode}",
            ]);
            setFlash('success', 'Student booking ' . $bookingCode . ' verified and marked as Checked_In.');
        }
        header('Location: ' . BASE_URL . '/porter/dashboard.php');
        exit;
    } elseif ($action === 'warn_unverified_checkins') {
        $deadlineNote = trim((string)($_POST['checkin_deadline'] ?? 'within 48 hours'));
        if ($deadlineNote === '') {
            $deadlineNote = 'within 48 hours';
        }

        // Find ONLY paid ('Confirmed') students in Porter's assigned hostels who have NOT yet completed lodge check-in;
        // Students with status = 'Checked_In' are automatically EXEMPT!
        $unvSql = "SELECT b.id AS booking_id, b.booking_code, b.paid_at,
                          u.id AS student_id, u.full_name, u.index_number, u.phone,
                          r.block_name, r.room_number, h.name AS hostel_name
                   FROM bookings b
                   INNER JOIN users u ON u.id = b.student_id
                   INNER JOIN rooms r ON r.id = b.room_id
                   INNER JOIN hostels h ON h.id = r.hostel_id
                   WHERE b.status = 'Confirmed'";
        $unvParams = [];
        if ($user['role'] === 'porter') {
            $unvSql .= " AND h.porter_id = ?";
            $unvParams[] = $user['id'];
        }
        $unvStmt = $pdo->prepare($unvSql);
        $unvStmt->execute($unvParams);
        $unverifiedList = $unvStmt->fetchAll();

        if (empty($unverifiedList)) {
            setFlash('success', 'All paid students in your assigned facility have already completed Porter Lodge check-in (100% compliant — 0 warnings needed).');
        } else {
            $sentCount = 0;
            foreach ($unverifiedList as $st) {
                $body = sprintf(
                    "FINAL CHECK-IN WARNING: Dear %s (%s), you paid for %s (%s - Room %s, Ref: %s) but have NOT reported to the Porter Lodge for physical Clearance Slip verification. Report %s to collect your room key and complete check-in, or your allocation will be flagged for revocation/re-allocation. (Students already Checked_In are exempt.)",
                    $st['full_name'],
                    $st['index_number'],
                    $st['hostel_name'],
                    $st['block_name'],
                    $st['room_number'],
                    $st['booking_code'],
                    $deadlineNote
                );
                dispatchTargetedNotice($pdo, $user, [
                    'target_scope'      => 'STUDENT',
                    'target_student_id' => (int)$st['student_id'],
                    'notice_type'       => 'Caution_Warning',
                    'priority'          => 'Urgent',
                    'title'             => 'Mandatory Porter Lodge Check-In Warning (' . $st['booking_code'] . ')',
                    'message'           => $body,
                    'send_sms'          => '1',
                ]);
                $sentCount++;
            }
            $observer->onEvent('UNVERIFIED_CHECKIN_WARNING_BATCH', [
                'reference_id' => (int)$user['id'],
                'details'      => "Sent check-in warning to {$sentCount} unverified Confirmed student(s); Checked_In residents exempted.",
            ]);
            setFlash('success', "Caution warning & SMS dispatched to {$sentCount} unverified student(s). All Checked_In students were automatically exempted.");
        }
        header('Location: ' . BASE_URL . '/porter/dashboard.php');
        exit;
    } elseif ($action === 'send_notice') {
        try {
            $msg = dispatchTargetedNotice($pdo, $user, $_POST);
            setFlash('success', $msg);
        } catch (Throwable $e) {
            setFlash('error', $e->getMessage());
        }
        header('Location: ' . BASE_URL . '/porter/dashboard.php');
        exit;
    } elseif ($action === 'submit_maintenance_quote') {
        // Anti-Fraud Gate: Porter must attach live image or short video evidence + materials & service cost breakdown before Management approves funds
        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        $materialsUsed = trim((string)($_POST['materials_used'] ?? ''));
        $materialCost = max(0, (float)($_POST['material_cost'] ?? 0));
        $serviceCost = max(0, (float)($_POST['service_cost'] ?? 0));
        $totalCost = round($materialCost + $serviceCost, 2);
        $notes = trim((string)($_POST['porter_notes'] ?? ''));

        $tStmt = $pdo->prepare("SELECT * FROM maintenance_tickets WHERE id = ? LIMIT 1");
        $tStmt->execute([$ticketId]);
        $ticket = $tStmt->fetch();

        if (!$ticket) {
            setFlash('error', 'Maintenance ticket not found.');
            header('Location: ' . BASE_URL . '/porter/dashboard.php');
            exit;
        }

        if ($materialsUsed === '' || $totalCost <= 0) {
            setFlash('error', 'Please list the materials/parts required and enter valid material or service costs.');
            header('Location: ' . BASE_URL . '/porter/dashboard.php');
            exit;
        }

        // Validate live image or short video upload
        $mediaPath = $ticket['evidence_media_path'];
        $mediaType = $ticket['evidence_media_type'];

        if (!empty($_FILES['evidence_file']['name']) && $_FILES['evidence_file']['error'] === UPLOAD_ERR_OK) {
            $tmpName = $_FILES['evidence_file']['tmp_name'];
            $origName = basename((string)$_FILES['evidence_file']['name']);
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            $fileSize = (int)$_FILES['evidence_file']['size'];

            $allowedImages = ['jpg', 'jpeg', 'png', 'webp'];
            $allowedVideos = ['mp4', 'webm', 'mov'];

            if (in_array($ext, $allowedImages, true)) {
                $mediaType = 'image';
            } elseif (in_array($ext, $allowedVideos, true)) {
                $mediaType = 'video';
            } else {
                setFlash('error', 'Invalid evidence format. Upload a live photo (JPG, PNG, WEBP) or short video (MP4, WEBM, MOV).');
                header('Location: ' . BASE_URL . '/porter/dashboard.php');
                exit;
            }

            if ($fileSize > 25 * 1024 * 1024) {
                setFlash('error', 'Evidence file exceeds 25MB limit. Please keep videos short (10-15 seconds).');
                header('Location: ' . BASE_URL . '/porter/dashboard.php');
                exit;
            }

            $uploadDir = __DIR__ . '/../uploads/evidence';
            if (!is_dir($uploadDir)) {
                @mkdir($uploadDir, 0775, true);
            }
            $safeFilename = $ticket['ticket_code'] . '_' . time() . '.' . $ext;
            if (move_uploaded_file($tmpName, $uploadDir . '/' . $safeFilename)) {
                $mediaPath = 'uploads/evidence/' . $safeFilename;
            }
        }

        if (empty($mediaPath)) {
            setFlash('error', 'Anti-Fraud Verification Required: You must attach a live photo or short video showing the fault/repair before requesting management approval.');
            header('Location: ' . BASE_URL . '/porter/dashboard.php');
            exit;
        }

        $upd = $pdo->prepare(
            "UPDATE maintenance_tickets
             SET status = 'In_Progress',
                 porter_notes = ?,
                 materials_used = ?,
                 material_cost = ?,
                 service_cost = ?,
                 total_cost = ?,
                 evidence_media_path = ?,
                 evidence_media_type = ?,
                 approval_status = 'Pending_Verification'
             WHERE id = ?"
        );
        $upd->execute([
            $notes,
            $materialsUsed,
            $materialCost,
            $serviceCost,
            $totalCost,
            $mediaPath,
            $mediaType,
            $ticketId,
        ]);

        $observer->onEvent('MAINTENANCE_EVIDENCE_SUBMITTED', [
            'reference_id' => $ticketId,
            'details'      => "Porter {$user['full_name']} submitted {$mediaType} evidence & GHS {$totalCost} estimate for {$ticket['ticket_code']} (Awaiting Management Room Verification)",
        ]);

        setFlash('success', "Evidence ({$mediaType}) and cost estimate (GHS " . number_format($totalCost, 2) . ") submitted for Management room verification and fund dispatch.");
        header('Location: ' . BASE_URL . '/porter/dashboard.php');
        exit;
    } elseif ($action === 'mark_resolved') {
        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        $tStmt = $pdo->prepare(
            "SELECT t.*, u.full_name, u.phone, r.room_number
             FROM maintenance_tickets t
             INNER JOIN users u ON u.id = t.student_id
             INNER JOIN rooms r ON r.id = t.room_id
             WHERE t.id = ? LIMIT 1"
        );
        $tStmt->execute([$ticketId]);
        $row = $tStmt->fetch();

        if (!$row) {
            setFlash('error', 'Ticket not found.');
        } elseif ($row['approval_status'] !== 'Approved_Dispatched') {
            setFlash('error', 'Blocked: Management must first inspect the room/evidence and approve & dispatch maintenance funds before closing this ticket.');
        } else {
            $pdo->prepare("UPDATE maintenance_tickets SET status = 'Resolved', resolved_at = NOW() WHERE id = ?")->execute([$ticketId]);
            $observer->onEvent('TICKET_RESOLVED', [
                'reference_id' => $ticketId,
                'details'      => "Ticket {$row['ticket_code']} completed & resolved by {$user['full_name']} (Approved Cost: GHS {$row['total_cost']})",
                'phone'        => $row['phone'],
                'sms_message'  => "Hello {$row['full_name']}, your maintenance issue ({$row['ticket_code']}) in Room {$row['room_number']} has been RESOLVED.",
            ]);
            setFlash('success', "Ticket {$row['ticket_code']} marked as Resolved and student notified via SMS.");
        }
        header('Location: ' . BASE_URL . '/porter/dashboard.php');
        exit;
    }
}

$whereHostel = ($user['role'] === 'porter') ? 'WHERE h.porter_id = :pid' : '';
$params = ($user['role'] === 'porter') ? [':pid' => $user['id']] : [];

$bStmt = $pdo->prepare(
    "SELECT b.booking_code, b.status, b.checked_in_at, u.full_name, u.index_number, r.block_name, r.room_number, r.room_gender, r.room_facilities, h.name AS hostel_name
     FROM bookings b
     INNER JOIN users u ON u.id = b.student_id
     INNER JOIN rooms r ON r.id = b.room_id
     INNER JOIN hostels h ON h.id = r.hostel_id
     {$whereHostel}
     ORDER BY b.id DESC LIMIT 20"
);
$bStmt->execute($params);
$bookings = $bStmt->fetchAll();

$totalPaidCount = 0;
$checkedInCount = 0;
$pendingCheckInCount = 0;
foreach ($bookings as $bkRow) {
    if ($bkRow['status'] === 'Checked_In') {
        $totalPaidCount++;
        $checkedInCount++;
    } elseif ($bkRow['status'] === 'Confirmed') {
        $totalPaidCount++;
        $pendingCheckInCount++;
    }
}
$checkInRatioPct = $totalPaidCount > 0 ? round(($checkedInCount / $totalPaidCount) * 100, 1) : 100.0;


$tStmt = $pdo->prepare(
    "SELECT t.*, u.full_name AS student_name, r.room_number, h.name AS hostel_name
     FROM maintenance_tickets t
     INNER JOIN users u ON u.id = t.student_id
     INNER JOIN rooms r ON r.id = t.room_id
     INNER JOIN hostels h ON h.id = r.hostel_id
     {$whereHostel}
     ORDER BY FIELD(t.status, 'Open', 'In_Progress', 'Resolved'), t.id DESC"
);
$tStmt->execute($params);
$tickets = $tStmt->fetchAll();

$hListStmt = $pdo->prepare("SELECT h.id, h.name FROM hostels h {$whereHostel} ORDER BY h.name");
$hListStmt->execute($params);
$assignedHostels = $hListStmt->fetchAll();

$rListStmt = $pdo->prepare(
    "SELECT r.id, r.block_name, r.room_number, h.name AS hostel_name
     FROM rooms r INNER JOIN hostels h ON h.id = r.hostel_id
     {$whereHostel}
     ORDER BY h.name, r.block_name, r.room_number"
);
$rListStmt->execute($params);
$assignedRooms = $rListStmt->fetchAll();

// Registered Students Summary & Roster for Porter's Assigned Hall(s)/Hostel(s)
// Includes students with active bookings in the porter's hall/hostel OR Level 100 students assigned to that hall
$porterStudentWhere = ($user['role'] === 'porter')
    ? "WHERE (bh.porter_id = :pid_b OR ah.porter_id = :pid_a)"
    : "WHERE 1=1";
$porterStudentParams = ($user['role'] === 'porter')
    ? [':pid_b' => $user['id'], ':pid_a' => $user['id']]
    : [];

$regStuStmt = $pdo->prepare(
    "SELECT DISTINCT u.id, u.index_number, u.full_name, u.gender, u.student_level, u.phone, u.email, u.department, u.course,
            COALESCE(bh.name, ah.name, 'Unassigned') AS facility_name,
            b.booking_code, b.status AS booking_status, r.block_name, r.room_number
     FROM users u
     LEFT JOIN bookings b ON b.student_id = u.id AND b.status IN ('Pending_Payment', 'Confirmed', 'Checked_In')
     LEFT JOIN rooms r ON r.id = b.room_id
     LEFT JOIN hostels bh ON bh.id = r.hostel_id
     LEFT JOIN hostels ah ON ah.id = u.assigned_hall_id
     {$porterStudentWhere}
       AND u.role = 'student'
     ORDER BY facility_name ASC, u.full_name ASC"
);
$regStuStmt->execute($porterStudentParams);
$porterRegisteredStudents = $regStuStmt->fetchAll();

$porterTotalStudents = count($porterRegisteredStudents);
$porterMaleStudents = 0;
$porterFemaleStudents = 0;
foreach ($porterRegisteredStudents as $prs) {
    if ($prs['gender'] === 'M') {
        $porterMaleStudents++;
    } elseif ($prs['gender'] === 'F') {
        $porterFemaleStudents++;
    }
}

$allPortersRoster = [];
if ($user['role'] === 'admin') {
    $rosterStmt = $pdo->query(
        "SELECT u.id, u.index_number, u.full_name, u.email, u.phone, u.gender,
                GROUP_CONCAT(CONCAT(h.name, ' (', CASE WHEN h.ownership_type = 'University_Owned' THEN 'University Hall' ELSE 'Private Hostel' END, ')') ORDER BY h.name SEPARATOR ', ') AS assigned_facilities
         FROM users u
         LEFT JOIN hostels h ON h.porter_id = u.id
         WHERE u.role = 'porter'
         GROUP BY u.id, u.index_number, u.full_name, u.email, u.phone, u.gender
         ORDER BY u.full_name"
    );
    $allPortersRoster = $rosterStmt->fetchAll();
}


$pageTitle = 'Porter Lodge Console - ' . APP_NAME;
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1><?= $user['role'] === 'admin' ? 'All Porters &amp; Lodge Operations (Admin View)' : 'Hostel Porter Console' ?></h1>
    <?php if ($user['role'] === 'porter'): ?>
        <span class="badge badge-scope">
            Assigned Facility:
            <?= !empty($assignedHostels) ? e(implode(', ', array_column($assignedHostels, 'name'))) : 'Not Assigned Yet' ?>
        </span>
    <?php endif; ?>
</div>

<?php if ($user['role'] === 'admin'): ?>
    <div class="card">
        <h2>Registered Hostel Porters &amp; Assigned Halls / Hostels</h2>
        <p class="muted-note">List of all school porters and the hall or hostel each porter manages. When a porter logs in, they only see their own assigned facility.</p>
        <table>
            <thead>
                <tr>
                    <th>Username</th>
                    <th>Porter Name</th>
                    <th>Gender</th>
                    <th>Phone &amp; Email</th>
                    <th>Assigned Hall / Hostel</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($allPortersRoster)): ?>
                    <tr><td colspan="5">No porters registered yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($allPortersRoster as $pr): ?>
                        <tr>
                            <td><code><?= e($pr['index_number']) ?></code></td>
                            <td><strong><?= e($pr['full_name']) ?></strong></td>
                            <td><?= $pr['gender'] === 'F' ? 'Female' : 'Male' ?></td>
                            <td><?= e($pr['phone']) ?><br><small><?= e($pr['email']) ?></small></td>
                            <td>
                                <?php if (!empty($pr['assigned_facilities'])): ?>
                                    <strong><?= e($pr['assigned_facilities']) ?></strong>
                                <?php else: ?>
                                    <span style="color:#b45309;">Unassigned</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<div class="grid-3" style="margin-bottom:14px;">
    <div class="stat-box" style="border-left-color:#1e3a5f;">
        <div class="label">Total Registered Students</div>
        <div class="value"><?= $porterTotalStudents ?></div>
        <small style="color:#4b5563;">Students in your assigned hall(s) / hostel(s)</small>
    </div>
    <div class="stat-box" style="border-left-color:#2563eb;">
        <div class="label">Total Male Students</div>
        <div class="value" style="color:#1d4ed8;"><?= $porterMaleStudents ?></div>
        <small style="color:#4b5563;">Registered male residents / allocations</small>
    </div>
    <div class="stat-box" style="border-left-color:#db2777;">
        <div class="label">Total Female Students</div>
        <div class="value" style="color:#be185d;"><?= $porterFemaleStudents ?></div>
        <small style="color:#4b5563;">Registered female residents / allocations</small>
    </div>
</div>

<div class="grid-3" style="margin-bottom:20px;">
    <div class="stat-box" style="border-left-color:#15803d;">
        <div class="label">Checked-In Compliance Ratio</div>
        <div class="value" style="color:#166534;"><?= $checkedInCount ?> / <?= $totalPaidCount ?> (<?= $checkInRatioPct ?>%)</div>
        <small style="color:#4b5563;">Verified at Porter Lodge &amp; <strong>Exempt</strong> from warnings</small>
    </div>
    <div class="stat-box" style="border-left-color:#b45309;">
        <div class="label">Paid But Not Checked In</div>
        <div class="value" style="color:#b45309;"><?= $pendingCheckInCount ?> Student(s)</div>
        <small style="color:#4b5563;">Status: <code>Confirmed</code> (Due within 7 days of reopening)</small>
    </div>
    <div class="stat-box" style="border-left-color:#1e3a5f;">
        <div class="label">Total Paid Allocations</div>
        <div class="value"><?= $totalPaidCount ?></div>
        <small style="color:#4b5563;">Confirmed &amp; Checked-In bed spaces</small>
    </div>
</div>

<div class="card">
    <h2>Registered Students Summary &amp; Roster (Total: <?= $porterTotalStudents ?> | Male: <?= $porterMaleStudents ?> | Female: <?= $porterFemaleStudents ?>)</h2>
    <p class="muted-note">All registered students assigned to or booked under your hall(s) / hostel(s).</p>
    <table>
        <thead>
            <tr>
                <th>Index No.</th>
                <th>Student Name</th>
                <th>Gender</th>
                <th>Level &amp; Programme</th>
                <th>Phone</th>
                <th>Hall / Hostel &amp; Room</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($porterRegisteredStudents)): ?>
                <tr><td colspan="7">No registered students recorded for your assigned hall/hostel yet.</td></tr>
            <?php else: ?>
                <?php foreach ($porterRegisteredStudents as $prs): ?>
                    <tr>
                        <td><strong><?= e($prs['index_number']) ?></strong></td>
                        <td><?= e($prs['full_name']) ?></td>
                        <td><?= $prs['gender'] === 'F' ? 'Female' : 'Male' ?></td>
                        <td>Level <?= e($prs['student_level']) ?><br><small><?= e($prs['course'] ?? '') ?></small></td>
                        <td><?= e($prs['phone']) ?></td>
                        <td>
                            <strong><?= e($prs['facility_name']) ?></strong>
                            <?php if (!empty($prs['room_number'])): ?>
                                <br><small><?= e($prs['block_name']) ?> &mdash; Room <?= e($prs['room_number']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($prs['booking_status'])): ?>
                                <span class="badge badge-<?= e(strtolower($prs['booking_status'])) ?>"><?= e($prs['booking_status']) ?></span>
                            <?php else: ?>
                                <span class="badge badge-scope">Registered (No Bed Yet)</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<div class="card">
    <h2>Verify Clearance Slip &amp; Check-In Student (Porter Lodge Desk)</h2>
    <p class="muted-note">Verify a student's clearance slip within 7 days of reopening (or 72 hours for late bookings). Checking a student in records key collection and exempts them from warning notices.</p>
    <div class="grid-2">
        <form method="post" action="" class="inline-form">
            <input type="hidden" name="action" value="checkin">
            <div style="min-width:210px;">
                <label for="booking_code">Booking Reference Code</label>
                <input type="text" id="booking_code" name="booking_code" placeholder="e.g. BK-2026-8801" required>
            </div>
            <div style="min-width:230px;">
                <label class="checkbox-label" for="porter_rules_confirm">
                    <input type="checkbox" id="porter_rules_confirm" name="porter_rules_confirm" value="1" required>
                    <span>Clearance slip verified &amp; briefed on rules</span>
                </label>
            </div>
            <button type="submit" class="btn btn-success">Verify &amp; Check In</button>
        </form>

        <form method="post" action="" class="inline-form" style="background:#fffbeb; border:1px solid #fde68a; padding:12px; border-radius:6px;" onsubmit="return confirm('Send an Urgent Check-In Warning & SMS ONLY to the <?= $pendingCheckInCount ?> student(s) who have paid (Confirmed) but have NOT checked in? All Checked_In students will be exempted.');">
            <input type="hidden" name="action" value="warn_unverified_checkins">
            <div style="min-width:190px;">
                <label for="checkin_deadline">Grace Deadline for Unverified</label>
                <input type="text" id="checkin_deadline" name="checkin_deadline" value="within 48 hours" required>
            </div>
            <button type="submit" class="btn btn-danger btn-sm" <?= $pendingCheckInCount === 0 ? 'disabled' : '' ?>>
                Warn Unverified Only (<?= $pendingCheckInCount ?>) &mdash; Exempt Checked-In
            </button>
        </form>
    </div>
</div>

<div class="card">
    <h2>Assigned Hostel Bookings &amp; Lodge Check-In Status</h2>
    <table>
        <thead>
            <tr>
                <th>Booking Code</th>
                <th>Student</th>
                <th>Index No.</th>
                <th>Hostel &amp; Room</th>
                <th>Status &amp; Warning Exemption</th>
                <th>Lodge Verification</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($bookings as $b): ?>
                <tr>
                    <td><strong><?= e($b['booking_code']) ?></strong></td>
                    <td><?= e($b['full_name']) ?></td>
                    <td><?= e($b['index_number']) ?></td>
                    <td><?= e($b['hostel_name']) ?> (<?= e($b['block_name']) ?>) &mdash; <strong><?= e($b['room_number']) ?></strong> (<?= $b['room_gender'] === 'M' ? 'Male' : 'Female' ?>)<br><small><?= e($b['room_facilities']) ?></small></td>
                    <td>
                        <span class="badge badge-<?= e(strtolower($b['status'])) ?>"><?= e($b['status']) ?></span><br>
                        <?php if ($b['status'] === 'Checked_In'): ?>
                            <small style="color:#166534; font-weight:600;">Checked In: <?= e((string)$b['checked_in_at']) ?> (Exempt)</small>
                        <?php elseif ($b['status'] === 'Confirmed'): ?>
                            <small style="color:#b45309; font-weight:600;">Awaiting Lodge Check-In</small>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($b['status'] === 'Confirmed'): ?>
                            <form method="post" action="" style="display:inline;" onsubmit="return confirm('Confirm physical Clearance Slip verification and check in <?= e($b['full_name']) ?> (<?= e($b['booking_code']) ?>)?');">
                                <input type="hidden" name="action" value="checkin">
                                <input type="hidden" name="booking_code" value="<?= e($b['booking_code']) ?>">
                                <button type="submit" class="btn btn-success btn-sm">Verify &amp; Check In</button>
                            </form>
                        <?php elseif ($b['status'] === 'Checked_In'): ?>
                            <span class="badge badge-checked_in">Verified &amp; Exempt</span>
                        <?php else: ?>
                            <small class="muted-note">&mdash;</small>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="card">
    <h2>Maintenance Tickets, Evidence Upload &amp; Cost Estimation</h2>
    <p class="muted-note">Upload a clear photo or short video of the reported fault along with material and labour costs for management approval.</p>

    <?php if (empty($tickets)): ?>
        <p>No maintenance tickets reported for your assigned hostels.</p>
    <?php else: ?>
        <?php foreach ($tickets as $t): ?>
            <div class="ticket-work-card">
                <div class="ticket-work-header">
                    <div>
                        <strong><?= e($t['ticket_code']) ?></strong> &mdash; <?= e($t['hostel_name']) ?> (Room <strong><?= e($t['room_number']) ?></strong>)
                        <span class="badge badge-<?= e(strtolower($t['status'])) ?>"><?= e($t['status']) ?></span>
                        <span class="badge badge-approval-<?= e(strtolower($t['approval_status'])) ?>">Approval: <?= e($t['approval_status']) ?></span>
                    </div>
                    <small>Reported by: <?= e($t['student_name']) ?> | Priority: <strong><?= e($t['priority']) ?></strong></small>
                </div>

                <p style="margin:8px 0;"><strong><?= e($t['category']) ?> Fault:</strong> <?= e($t['description']) ?></p>

                <?php if (!empty($t['evidence_media_path'])): ?>
                    <div class="evidence-preview-box">
                        <strong>Uploaded Evidence (<?= e(strtoupper((string)$t['evidence_media_type'])) ?>):</strong>
                        <a href="<?= e(BASE_URL . '/' . $t['evidence_media_path']) ?>" target="_blank" class="btn btn-secondary btn-sm">View Attached <?= e(ucfirst((string)$t['evidence_media_type'])) ?></a>
                        <?php if (!empty($t['admin_verification_notes'])): ?>
                            <p style="margin-top:6px; font-size:0.88rem;"><strong>Management Verification Note:</strong> <?= e($t['admin_verification_notes']) ?></p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if ($t['status'] !== 'Resolved'): ?>
                    <form method="post" action="" enctype="multipart/form-data" style="margin-top:10px;">
                        <input type="hidden" name="action" value="submit_maintenance_quote">
                        <input type="hidden" name="ticket_id" value="<?= (int)$t['id'] ?>">

                        <div class="grid-3">
                            <div class="form-group">
                                <label>Materials / Spare Parts Needed</label>
                                <input type="text" name="materials_used" value="<?= e($t['materials_used'] ?? '') ?>" placeholder="e.g. 1x Fan Regulator, 2m Cable" required>
                            </div>
                            <div class="form-group">
                                <label>Material Cost (GHS)</label>
                                <input type="number" name="material_cost" step="0.01" min="0" value="<?= e((string)$t['material_cost']) ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Artisan / Service Cost (GHS)</label>
                                <input type="number" name="service_cost" step="0.01" min="0" value="<?= e((string)$t['service_cost']) ?>" required>
                            </div>
                        </div>

                        <div class="grid-2">
                            <div class="form-group">
                                <label>Live Photo or Short Video Evidence (JPG, PNG, MP4, WEBM)</label>
                                <input type="file" name="evidence_file" accept="image/*,video/*" <?= empty($t['evidence_media_path']) ? 'required' : '' ?>>
                            </div>
                            <div class="form-group">
                                <label>Porter Inspection Notes</label>
                                <input type="text" name="porter_notes" value="<?= e($t['porter_notes'] ?? '') ?>" placeholder="Condition observed in room..." required>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary btn-sm">Submit Evidence &amp; Cost for Management Approval</button>
                    </form>

                    <?php if ($t['approval_status'] === 'Approved_Dispatched'): ?>
                        <form method="post" action="" style="margin-top:10px;" onsubmit="return confirm('Confirm repair work is completed and notify student?');">
                            <input type="hidden" name="action" value="mark_resolved">
                            <input type="hidden" name="ticket_id" value="<?= (int)$t['id'] ?>">
                            <button type="submit" class="btn btn-success btn-sm">Mark Repair Completed &amp; Resolved</button>
                        </form>
                    <?php endif; ?>
                <?php else: ?>
                    <p style="font-size:0.88rem; color:#166534;"><strong>Completed:</strong> Materials: <?= e($t['materials_used'] ?? 'N/A') ?> | Total Approved Cost: <strong>GHS <?= number_format((float)$t['total_cost'], 2) ?></strong></p>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Send Notice, Maintenance Alert or Caution to Residents</h2>
    <p class="muted-note">Send a notice to an entire hostel, a specific room, or an individual student by index number.</p>
    <form method="post" action="">
        <input type="hidden" name="action" value="send_notice">
        <div class="grid-3">
            <div class="form-group">
                <label for="pt_scope">Target Audience</label>
                <select id="pt_scope" name="target_scope" onchange="togglePorterNoticeTargets(this.value)">
                    <option value="HOSTEL">Assigned Hostel</option>
                    <option value="ROOM">Specific Room Only</option>
                    <option value="STUDENT">Individual Resident (Index No.)</option>
                </select>
            </div>
            <div class="form-group">
                <label for="pt_ntype">Notice Category</label>
                <select id="pt_ntype" name="notice_type">
                    <option value="Maintenance">Maintenance / Utility Alert</option>
                    <option value="Caution_Warning">Caution / Lodge Rule Warning</option>
                    <option value="Charges_Fees">Damage / Utility Charge Notice</option>
                    <option value="General_Notice">General Lodge Notice</option>
                </select>
            </div>
            <div class="form-group">
                <label for="pt_prio">Priority</label>
                <select id="pt_prio" name="priority">
                    <option value="Normal">Normal</option>
                    <option value="Important" selected>Important</option>
                    <option value="Urgent">Urgent</option>
                </select>
            </div>
        </div>

        <div class="form-group" id="pt_hostel_box">
            <label for="pt_thostel">Select Assigned Hostel</label>
            <select id="pt_thostel" name="target_hostel_id">
                <?php foreach ($assignedHostels as $ah): ?>
                    <option value="<?= (int)$ah['id'] ?>"><?= e($ah['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group" id="pt_room_box" style="display:none;">
            <label for="pt_troom">Select Target Room</label>
            <select id="pt_troom" name="target_room_id">
                <?php foreach ($assignedRooms as $ar): ?>
                    <option value="<?= (int)$ar['id'] ?>"><?= e($ar['hostel_name']) ?> (<?= e($ar['block_name']) ?>) &mdash; Room <?= e($ar['room_number']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group" id="pt_student_box" style="display:none;">
            <label for="pt_tstudent">Student Index Number or Email</label>
            <input type="text" id="pt_tstudent" name="student_identifier" placeholder="e.g. 522104002">
        </div>

        <div class="form-group">
            <label for="pt_ntitle">Notice Title</label>
            <input type="text" id="pt_ntitle" name="title" placeholder="e.g. Scheduled Electrician Visit for Room YA-101" required>
        </div>

        <div class="form-group">
            <label for="pt_nmsg">Message</label>
            <textarea id="pt_nmsg" name="message" rows="2" placeholder="Enter details for the affected students..." required></textarea>
        </div>

        <div class="form-group">
            <label class="checkbox-label" for="pt_nsms">
                <input type="checkbox" id="pt_nsms" name="send_sms" value="1">
                <span>Also send SMS alert to concerned student(s)</span>
            </label>
        </div>

        <button type="submit" class="btn btn-primary btn-sm">Send Notice</button>
    </form>
</div>

<script>
function togglePorterNoticeTargets(scope) {
    document.getElementById('pt_hostel_box').style.display = (scope === 'HOSTEL') ? 'block' : 'none';
    document.getElementById('pt_room_box').style.display = (scope === 'ROOM') ? 'block' : 'none';
    document.getElementById('pt_student_box').style.display = (scope === 'STUDENT') ? 'block' : 'none';
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
