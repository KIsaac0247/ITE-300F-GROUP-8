<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$user = requireRole(['student']);
$pdo = getPDO();

// DR-03: Check if student is currently Checked_In
$chkStmt = $pdo->prepare(
    "SELECT b.id, b.room_id, r.room_number, h.name AS hostel_name
     FROM bookings b
     INNER JOIN rooms r ON r.id = b.room_id
     INNER JOIN hostels h ON h.id = r.hostel_id
     WHERE b.student_id = ? AND b.status = 'Checked_In'
     ORDER BY b.id DESC LIMIT 1"
);
$chkStmt->execute([$user['id']]);
$checkedInBooking = $chkStmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$checkedInBooking) {
        setFlash('error', 'Only checked-in students can submit room maintenance issues.');
        header('Location: ' . BASE_URL . '/student/tickets.php');
        exit;
    }

    $category = $_POST['category'] ?? 'Other';
    $priority = $_POST['priority'] ?? 'Medium';
    $description = trim((string)($_POST['description'] ?? ''));

    $validCats = ['Electrical', 'Plumbing', 'Carpentry', 'Other'];
    $validPrio = ['Low', 'Medium', 'High'];

    if (!in_array($category, $validCats, true) || !in_array($priority, $validPrio, true) || strlen($description) < 8) {
        setFlash('error', 'Please select a valid category, priority, and describe the issue clearly.');
    } else {
        $ticketCode = 'TKT-' . date('Y') . '-' . random_int(100, 999);
        $ins = $pdo->prepare(
            "INSERT INTO maintenance_tickets (ticket_code, student_id, room_id, category, description, priority, status)
             VALUES (?, ?, ?, ?, ?, ?, 'Open')"
        );
        $ins->execute([$ticketCode, $user['id'], $checkedInBooking['room_id'], $category, $description, $priority]);
        setFlash('success', 'Maintenance ticket ' . $ticketCode . ' submitted to the Hostel Porter.');
        header('Location: ' . BASE_URL . '/student/tickets.php');
        exit;
    }
}

$tStmt = $pdo->prepare(
    "SELECT t.*, r.room_number, h.name AS hostel_name
     FROM maintenance_tickets t
     INNER JOIN rooms r ON r.id = t.room_id
     INNER JOIN hostels h ON h.id = r.hostel_id
     WHERE t.student_id = ?
     ORDER BY t.id DESC"
);
$tStmt->execute([$user['id']]);
$tickets = $tStmt->fetchAll();

$pageTitle = 'Maintenance Issues - ' . APP_NAME;
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1>Room Maintenance Issue Tracker</h1>
    <a href="<?= e(BASE_URL) ?>/student/dashboard.php" class="btn btn-secondary">Back to Dashboard</a>
</div>

<div class="card">
    <h2>Report a New Room Fault</h2>
    <?php if (!$checkedInBooking): ?>
        <p style="color:#991b1b;">You must be <strong>Checked_In</strong> at a hostel before reporting room maintenance issues.</p>
    <?php else: ?>
        <p style="margin-bottom:12px;">Assigned Room: <strong><?= e($checkedInBooking['hostel_name']) ?> &mdash; Room <?= e($checkedInBooking['room_number']) ?></strong></p>
        <form method="post" action="">
            <div class="grid-2">
                <div class="form-group">
                    <label for="category">Fault Category</label>
                    <select id="category" name="category" required>
                        <option value="Electrical">Electrical (Sockets, Fan, Lighting)</option>
                        <option value="Plumbing">Plumbing (Tap, Shower, Toilet)</option>
                        <option value="Carpentry">Carpentry (Door Lock, Window, Bed Frame)</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="priority">Urgency / Priority</label>
                    <select id="priority" name="priority" required>
                        <option value="Low">Low</option>
                        <option value="Medium" selected>Medium</option>
                        <option value="High">High</option>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label for="description">Problem Description</label>
                <textarea id="description" name="description" rows="3" placeholder="Describe the fault in your room..." required></textarea>
            </div>
            <button type="submit" class="btn btn-primary">Submit Maintenance Ticket</button>
        </form>
    <?php endif; ?>
</div>

<div class="card">
    <h2>My Submitted Tickets</h2>
    <?php if (empty($tickets)): ?>
        <p>No maintenance tickets submitted yet.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Ticket ID</th>
                    <th>Room</th>
                    <th>Category</th>
                    <th>Priority</th>
                    <th>Description</th>
                    <th>Status</th>
                    <th>Verification &amp; Porter Notes</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($tickets as $t): ?>
                    <tr>
                        <td><strong><?= e($t['ticket_code']) ?></strong></td>
                        <td><?= e($t['hostel_name']) ?> (<?= e($t['room_number']) ?>)</td>
                        <td><?= e($t['category']) ?></td>
                        <td><?= e($t['priority']) ?></td>
                        <td><?= e($t['description']) ?></td>
                        <td><span class="badge badge-<?= e(strtolower($t['status'])) ?>"><?= e($t['status']) ?></span><br><small><?= e($t['approval_status']) ?></small></td>
                        <td><?= e($t['porter_notes'] ?? 'Awaiting porter inspection') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
