<?php
declare(strict_types=1);

use App\Observers\SmsAndAuditObserver;

/**
 * Dispatch a targeted notice (ALL, HOSTEL, ROOM, or STUDENT) with role-based access validation and optional SMS alerts.
 */
function dispatchTargetedNotice(PDO $pdo, array $sender, array $input): string
{
    $scope = (string)($input['target_scope'] ?? 'ALL');
    if (!in_array($scope, ['ALL', 'HOSTEL', 'ROOM', 'STUDENT'], true)) {
        throw new RuntimeException('Invalid target audience scope.');
    }

    $noticeType = (string)($input['notice_type'] ?? 'General_Notice');
    if (!in_array($noticeType, ['Maintenance', 'Charges_Fees', 'Caution_Warning', 'General_Notice'], true)) {
        $noticeType = 'General_Notice';
    }

    $priority = (string)($input['priority'] ?? 'Normal');
    if (!in_array($priority, ['Normal', 'Important', 'Urgent'], true)) {
        $priority = 'Normal';
    }

    $title = trim((string)($input['title'] ?? ''));
    $message = trim((string)($input['message'] ?? ''));
    $sendSms = !empty($input['send_sms']) ? 1 : 0;

    if ($title === '' || $message === '') {
        throw new RuntimeException('Notice title and message body are required.');
    }

    $isPorter = ($sender['role'] === 'porter');
    $porterId = (int)$sender['id'];

    // Porters cannot broadcast to ALL students campus-wide; they manage their assigned hostels/rooms/residents
    if ($isPorter && $scope === 'ALL') {
        throw new RuntimeException('Hostel Porters can only send notices to their assigned hostels, rooms, or individual residents.');
    }

    $targetHostelId = null;
    $targetRoomId = null;
    $targetStudentId = null;
    $recipientPhones = [];
    $targetSummary = 'All Students';

    if ($scope === 'ALL') {
        $q = $pdo->query("SELECT phone FROM users WHERE role = 'student' AND phone <> ''");
        $recipientPhones = $q->fetchAll(PDO::FETCH_COLUMN);
    } elseif ($scope === 'HOSTEL') {
        $targetHostelId = (int)($input['target_hostel_id'] ?? 0);
        if ($targetHostelId <= 0) {
            throw new RuntimeException('Please select a target hostel.');
        }
        $hStmt = $pdo->prepare("SELECT id, name, porter_id FROM hostels WHERE id = ?");
        $hStmt->execute([$targetHostelId]);
        $hostel = $hStmt->fetch();
        if (!$hostel) {
            throw new RuntimeException('Selected hostel does not exist.');
        }
        if ($isPorter && (int)$hostel['porter_id'] !== $porterId) {
            throw new RuntimeException('Access Denied: You can only send notices to hostels assigned to you.');
        }
        $targetSummary = 'Hostel: ' . $hostel['name'];

        $pStmt = $pdo->prepare(
            "SELECT DISTINCT u.phone
             FROM bookings b
             INNER JOIN users u ON u.id = b.student_id
             INNER JOIN rooms r ON r.id = b.room_id
             WHERE r.hostel_id = ? AND b.status IN ('Pending_Payment', 'Confirmed', 'Checked_In')"
        );
        $pStmt->execute([$targetHostelId]);
        $recipientPhones = $pStmt->fetchAll(PDO::FETCH_COLUMN);
    } elseif ($scope === 'ROOM') {
        $targetRoomId = (int)($input['target_room_id'] ?? 0);
        if ($targetRoomId <= 0) {
            throw new RuntimeException('Please select a target room.');
        }
        $rStmt = $pdo->prepare(
            "SELECT r.id, r.room_number, r.hostel_id, h.name AS hostel_name, h.porter_id
             FROM rooms r
             INNER JOIN hostels h ON h.id = r.hostel_id
             WHERE r.id = ?"
        );
        $rStmt->execute([$targetRoomId]);
        $room = $rStmt->fetch();
        if (!$room) {
            throw new RuntimeException('Selected room does not exist.');
        }
        if ($isPorter && (int)$room['porter_id'] !== $porterId) {
            throw new RuntimeException('Access Denied: You can only send notices to rooms in your assigned hostels.');
        }
        $targetHostelId = (int)$room['hostel_id'];
        $targetSummary = "Room {$room['room_number']} ({$room['hostel_name']})";

        $pStmt = $pdo->prepare(
            "SELECT DISTINCT u.phone
             FROM bookings b
             INNER JOIN users u ON u.id = b.student_id
             WHERE b.room_id = ? AND b.status IN ('Pending_Payment', 'Confirmed', 'Checked_In')"
        );
        $pStmt->execute([$targetRoomId]);
        $recipientPhones = $pStmt->fetchAll(PDO::FETCH_COLUMN);
    } elseif ($scope === 'STUDENT') {
        $studentQuery = trim((string)($input['student_identifier'] ?? ''));
        if ($studentQuery === '') {
            throw new RuntimeException('Please enter the student Index Number or Email.');
        }
        $sStmt = $pdo->prepare(
            "SELECT id, full_name, index_number, phone FROM users
             WHERE role = 'student' AND (index_number = ? OR email = ?) LIMIT 1"
        );
        $sStmt->execute([$studentQuery, strtolower($studentQuery)]);
        $stu = $sStmt->fetch();
        if (!$stu) {
            throw new RuntimeException('No student found matching Index Number / Email: ' . $studentQuery);
        }

        if ($isPorter) {
            $chk = $pdo->prepare(
                "SELECT b.id FROM bookings b
                 INNER JOIN rooms r ON r.id = b.room_id
                 INNER JOIN hostels h ON h.id = r.hostel_id
                 WHERE b.student_id = ? AND h.porter_id = ? AND b.status IN ('Pending_Payment', 'Confirmed', 'Checked_In')
                 LIMIT 1"
            );
            $chk->execute([(int)$stu['id'], $porterId]);
            if (!$chk->fetch()) {
                throw new RuntimeException('Access Denied: That student is not currently assigned to any of your hostels.');
            }
        }

        $targetStudentId = (int)$stu['id'];
        $targetSummary = "Student: {$stu['full_name']} ({$stu['index_number']})";
        if (!empty($stu['phone'])) {
            $recipientPhones = [$stu['phone']];
        }
    }

    $ins = $pdo->prepare(
        "INSERT INTO notices (sender_id, target_scope, target_hostel_id, target_room_id, target_student_id, notice_type, priority, title, message, send_sms)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $ins->execute([
        (int)$sender['id'],
        $scope,
        $targetHostelId,
        $targetRoomId,
        $targetStudentId,
        $noticeType,
        $priority,
        $title,
        $message,
        $sendSms,
    ]);
    $noticeId = (int)$pdo->lastInsertId();

    $observer = new SmsAndAuditObserver($pdo);
    $smsCount = 0;
    if ($sendSms === 1 && !empty($recipientPhones)) {
        $smsBody = "[{$noticeType} - {$priority}] {$title}: {$message}";
        foreach ($recipientPhones as $ph) {
            if (!empty($ph)) {
                $observer->onEvent('NOTICE_SMS_DISPATCHED', [
                    'reference_id' => $noticeId,
                    'details'      => "Notice #{$noticeId} ({$targetSummary}) sent by {$sender['full_name']}",
                    'phone'        => (string)$ph,
                    'sms_message'  => $smsBody,
                ]);
                $smsCount++;
            }
        }
    } else {
        $observer->onEvent('NOTICE_PUBLISHED', [
            'reference_id' => $noticeId,
            'details'      => "Notice #{$noticeId} [{$noticeType}] published by {$sender['full_name']} -> Target: {$targetSummary}",
        ]);
    }

    $feedback = "Notice published to {$targetSummary}.";
    if ($sendSms === 1) {
        $feedback .= " SMS alert queued/dispatched to {$smsCount} recipient(s).";
    }
    return $feedback;
}

/**
 * Fetch all active notices relevant to a specific student (ALL, their active Hostel, their active Room, or their Student ID).
 */
function getStudentRelevantNotices(PDO $pdo, int $studentId, ?int $activeHostelId, ?int $activeRoomId): array
{
    $sql = "SELECT n.*, u.full_name AS sender_name, u.role AS sender_role,
                   h.name AS hostel_name, r.room_number
            FROM notices n
            INNER JOIN users u ON u.id = n.sender_id
            LEFT JOIN hostels h ON h.id = n.target_hostel_id
            LEFT JOIN rooms r ON r.id = n.target_room_id
            WHERE n.target_scope = 'ALL'
               OR (n.target_scope = 'STUDENT' AND n.target_student_id = :sid)";

    $params = [':sid' => $studentId];

    if ($activeHostelId !== null && $activeHostelId > 0) {
        $sql .= " OR (n.target_scope = 'HOSTEL' AND n.target_hostel_id = :hid)";
        $params[':hid'] = $activeHostelId;
    }

    if ($activeRoomId !== null && $activeRoomId > 0) {
        $sql .= " OR (n.target_scope = 'ROOM' AND n.target_room_id = :rid)";
        $params[':rid'] = $activeRoomId;
    }

    $sql .= " ORDER BY FIELD(n.priority, 'Urgent', 'Important', 'Normal'), n.id DESC LIMIT 15";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}
