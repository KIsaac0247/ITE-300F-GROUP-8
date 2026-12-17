<?php
declare(strict_types=1);

namespace App\Services;

use App\Interfaces\BookingObserverInterface;
use App\Interfaces\PaymentGatewayInterface;
use PDO;
use RuntimeException;
use Throwable;

class BookingService
{
    private PDO $pdo;
    private PaymentGatewayInterface $paymentGateway;
    /** @var BookingObserverInterface[] */
    private array $observers = [];

    public function __construct(PDO $pdo, PaymentGatewayInterface $paymentGateway)
    {
        $this->pdo = $pdo;
        $this->paymentGateway = $paymentGateway;
    }

    public function attachObserver(BookingObserverInterface $observer): void
    {
        $this->observers[] = $observer;
    }

    private function notify(string $eventName, array $payload): void
    {
        foreach ($this->observers as $observer) {
            $observer->onEvent($eventName, $payload);
        }
    }

    public function expireOverdueHolds(): int
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->query(
                "SELECT id, room_id FROM bookings WHERE status = 'Pending_Payment' AND expires_at < NOW() FOR UPDATE"
            );
            $expired = $stmt->fetchAll();

            if (empty($expired)) {
                $this->pdo->commit();
                return 0;
            }

            $updBooking = $this->pdo->prepare("UPDATE bookings SET status = 'Expired' WHERE id = ?");
            $updRoom = $this->pdo->prepare("UPDATE rooms SET available_beds = LEAST(capacity, available_beds + 1) WHERE id = ?");

            foreach ($expired as $row) {
                $updBooking->execute([$row['id']]);
                $updRoom->execute([$row['room_id']]);
            }

            $this->pdo->commit();
            return count($expired);
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function getAvailableRoomsForStudent(
        string $gender,
        ?int $capacity = null,
        ?float $maxPrice = null,
        ?int $hostelId = null,
        ?string $ownershipType = null
    ): array {
        $this->expireOverdueHolds();

        $sql = "SELECT r.id, r.block_name, r.room_number, r.room_gender, r.room_facilities, r.capacity, r.available_beds, r.price_per_bed,
                       h.id AS hostel_id, h.name AS hostel_name, h.location, h.gender_type, h.ownership_type
                FROM rooms r
                INNER JOIN hostels h ON r.hostel_id = h.id
                WHERE r.room_gender = :gender AND r.available_beds > 0";
        $params = [':gender' => $gender];

        if ($hostelId !== null && $hostelId > 0) {
            $sql .= " AND h.id = :hostel_id";
            $params[':hostel_id'] = $hostelId;
        }
        if ($ownershipType !== null && in_array($ownershipType, ['University_Owned', 'Private_Affiliated'], true)) {
            $sql .= " AND h.ownership_type = :ownership_type";
            $params[':ownership_type'] = $ownershipType;
        }
        if ($capacity !== null && $capacity > 0) {
            $sql .= " AND r.capacity = :capacity";
            $params[':capacity'] = $capacity;
        }
        if ($maxPrice !== null && $maxPrice > 0) {
            $sql .= " AND r.price_per_bed <= :max_price";
            $params[':max_price'] = $maxPrice;
        }

        $sql .= " ORDER BY FIELD(h.ownership_type, 'University_Owned', 'Private_Affiliated'), h.name ASC, r.block_name ASC, r.room_number ASC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function reserveBed(int $studentId, int $roomId, string $semester = ''): array
    {
        if ($semester === '') {
            $semester = getCurrentAcademicYear();
        }
        $this->expireOverdueHolds();

        $this->pdo->beginTransaction();
        try {
            $uStmt = $this->pdo->prepare("SELECT id, full_name, email, phone, gender FROM users WHERE id = ? AND role = 'student'");
            $uStmt->execute([$studentId]);
            $student = $uStmt->fetch();
            if (!$student) {
                throw new RuntimeException('Student account not found.');
            }

            $activeStmt = $this->pdo->prepare(
                "SELECT id FROM bookings WHERE student_id = ? AND semester = ? AND status IN ('Pending_Payment', 'Confirmed', 'Checked_In') LIMIT 1"
            );
            $activeStmt->execute([$studentId, $semester]);
            if ($activeStmt->fetch()) {
                throw new RuntimeException('You already have an active booking or pending reservation for ' . $semester . '.');
            }

            $rStmt = $this->pdo->prepare(
                "SELECT r.id, r.block_name, r.room_number, r.room_gender, r.room_facilities, r.available_beds, r.price_per_bed,
                        h.name AS hostel_name, h.ownership_type, h.owner_name, h.paystack_subaccount, h.commission_rate
                 FROM rooms r
                 INNER JOIN hostels h ON r.hostel_id = h.id
                 WHERE r.id = ? FOR UPDATE"
            );
            $rStmt->execute([$roomId]);
            $room = $rStmt->fetch();

            if (!$room) {
                throw new RuntimeException('Selected room does not exist.');
            }

            if ($room['room_gender'] !== $student['gender']) {
                $allowedLabel = $student['gender'] === 'M' ? 'Male-only' : 'Female-only';
                throw new RuntimeException("Single-Sex Room Policy: You can only reserve spaces in {$allowedLabel} rooms.");
            }

            if ((int)$room['available_beds'] <= 0) {
                throw new RuntimeException('Sorry, this room just became full. Please select another room.');
            }

            $decStmt = $this->pdo->prepare("UPDATE rooms SET available_beds = available_beds - 1 WHERE id = ?");
            $decStmt->execute([$roomId]);

            $bookingCode = 'BK-' . date('Y') . '-' . random_int(1000, 9999);
            $insBooking = $this->pdo->prepare(
                "INSERT INTO bookings (booking_code, student_id, room_id, semester, status, expires_at)
                 VALUES (?, ?, ?, ?, 'Pending_Payment', DATE_ADD(NOW(), INTERVAL 24 HOUR))"
            );
            $insBooking->execute([$bookingCode, $studentId, $roomId, $semester]);
            $bookingId = (int)$this->pdo->lastInsertId();

            // Calculate Paystack Split Settlement (School Commission vs Hostel Owner Net Payout)
            $grossAmount = (float)$room['price_per_bed'];
            $commRate = (float)$room['commission_rate'];
            $schoolCommission = round(($grossAmount * $commRate) / 100, 2);
            $ownerPayout = round($grossAmount - $schoolCommission, 2);
            $subAcct = $room['paystack_subaccount'] ?: 'CENTRAL_TREASURY';
            $settlementLabel = "{$room['owner_name']} ({$subAcct})";

            $reference = 'PSK_' . time() . '_' . $bookingId;
            $insPay = $this->pdo->prepare(
                "INSERT INTO payments (booking_id, paystack_reference, amount, school_commission, owner_payout, settlement_account, currency, status)
                 VALUES (?, ?, ?, ?, ?, ?, 'GHS', 'pending')"
            );
            $insPay->execute([$bookingId, $reference, $grossAmount, $schoolCommission, $ownerPayout, $settlementLabel]);

            $this->pdo->commit();

            $holdSms = sprintf(
                "Hello %s (%s), your hostel reservation is RECORDED. Booking Code: %s | Hall/Hostel: %s | Block & Room: %s (%s) | Fee: GHS %.2f. Complete Paystack payment within 24 hours to confirm.",
                $student['full_name'],
                $student['phone'],
                $bookingCode,
                $room['hostel_name'],
                $room['block_name'],
                $room['room_number'],
                $grossAmount
            );

            $this->notify('BOOKING_HOLD_CREATED', [
                'reference_id' => $bookingId,
                'details'      => "Student {$student['full_name']} reserved space in {$room['hostel_name']} (Room {$room['room_number']}) [{$bookingCode}] -> SMS sent to {$student['phone']}",
                'phone'        => $student['phone'],
                'sms_message'  => $holdSms,
            ]);

            return [
                'booking_id'   => $bookingId,
                'booking_code' => $bookingCode,
                'reference'    => $reference,
                'amount'       => $grossAmount,
                'email'        => $student['email'],
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function startPayment(int $bookingId, int $studentId, string $callbackUrl): string
    {
        $stmt = $this->pdo->prepare(
            "SELECT b.id, b.status, p.paystack_reference, p.amount, u.email
             FROM bookings b
             INNER JOIN payments p ON p.booking_id = b.id
             INNER JOIN users u ON u.id = b.student_id
             WHERE b.id = ? AND b.student_id = ? AND b.status = 'Pending_Payment'
             ORDER BY p.id DESC LIMIT 1"
        );
        $stmt->execute([$bookingId, $studentId]);
        $row = $stmt->fetch();

        if (!$row) {
            throw new RuntimeException('No payable pending reservation found.');
        }

        $init = $this->paymentGateway->initializeTransaction(
            (float)$row['amount'],
            (string)$row['email'],
            (string)$row['paystack_reference'],
            $callbackUrl
        );

        return $init['authorization_url'];
    }

    public function verifyAndConfirmPayment(string $reference): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT p.id AS payment_id, p.booking_id, p.status AS pay_status, p.amount, p.school_commission, p.owner_payout, p.settlement_account,
                    b.booking_code, b.status AS booking_status,
                    u.full_name, u.phone, r.block_name, r.room_number, h.name AS hostel_name
             FROM payments p
             INNER JOIN bookings b ON b.id = p.booking_id
             INNER JOIN users u ON u.id = b.student_id
             INNER JOIN rooms r ON r.id = b.room_id
             INNER JOIN hostels h ON h.id = r.hostel_id
             WHERE p.paystack_reference = ? LIMIT 1"
        );
        $stmt->execute([$reference]);
        $record = $stmt->fetch();

        if (!$record) {
            throw new RuntimeException('Payment reference not found.');
        }

        if ($record['booking_status'] === 'Confirmed' || $record['booking_status'] === 'Checked_In') {
            return ['success' => true, 'booking_id' => (int)$record['booking_id'], 'message' => 'Booking already confirmed.'];
        }

        $verification = $this->paymentGateway->verifyTransaction($reference);
        if (!$verification['verified']) {
            $failStmt = $this->pdo->prepare("UPDATE payments SET status = 'failed' WHERE id = ?");
            $failStmt->execute([$record['payment_id']]);
            return ['success' => false, 'booking_id' => (int)$record['booking_id'], 'message' => $verification['message']];
        }

        $this->pdo->beginTransaction();
        try {
            $updPay = $this->pdo->prepare("UPDATE payments SET status = 'success', channel = ?, paid_at = NOW() WHERE id = ?");
            $updPay->execute([$verification['channel'], $record['payment_id']]);

            $updBook = $this->pdo->prepare("UPDATE bookings SET status = 'Confirmed' WHERE id = ?");
            $updBook->execute([$record['booking_id']]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $smsMsg = sprintf(
            "EVIDENCE OF REGISTRATION: Hello %s, payment verified! Booking Code: %s | Hall/Hostel: %s | Block & Room: %s (%s) | Paystack Ref: %s. Present this SMS or your Clearance Slip to the Hostel Porter for check-in.",
            $record['full_name'],
            $record['booking_code'],
            $record['hostel_name'],
            $record['block_name'],
            $record['room_number'],
            $reference
        );

        $this->notify('PAYMENT_CONFIRMED', [
            'reference_id' => (int)$record['booking_id'],
            'details'      => "Payment GHS {$record['amount']} verified for {$record['booking_code']} -> Split Payout GHS {$record['owner_payout']} to {$record['settlement_account']} (School Fee: GHS {$record['school_commission']})",
            'phone'        => $record['phone'],
            'sms_message'  => $smsMsg,
        ]);

        return ['success' => true, 'booking_id' => (int)$record['booking_id'], 'message' => 'Payment verified and booking confirmed!'];
    }

    public function cancelPendingBooking(int $bookingId, int $studentId): void
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("SELECT id, room_id FROM bookings WHERE id = ? AND student_id = ? AND status = 'Pending_Payment' FOR UPDATE");
            $stmt->execute([$bookingId, $studentId]);
            $booking = $stmt->fetch();
            if (!$booking) {
                throw new RuntimeException('Only unpaid reservations can be cancelled.');
            }

            $this->pdo->prepare("UPDATE bookings SET status = 'Cancelled' WHERE id = ?")->execute([$bookingId]);
            $this->pdo->prepare("UPDATE rooms SET available_beds = LEAST(capacity, available_beds + 1) WHERE id = ?")->execute([$booking['room_id']]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
