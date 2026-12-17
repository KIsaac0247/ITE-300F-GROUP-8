<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../src/Interfaces/PaymentGatewayInterface.php';
require_once __DIR__ . '/../src/Interfaces/BookingObserverInterface.php';
require_once __DIR__ . '/../src/Adapters/PaystackAdapter.php';
require_once __DIR__ . '/../src/Observers/SmsAndAuditObserver.php';
require_once __DIR__ . '/../src/Services/BookingService.php';

use App\Adapters\PaystackAdapter;
use App\Observers\SmsAndAuditObserver;
use App\Services\BookingService;

function createBookingService(): BookingService
{
    $pdo = getPDO();
    $psCfg = getPaystackConfig();
    $service = new BookingService(
        $pdo,
        new PaystackAdapter($psCfg['secret_key'], $psCfg['offline_simulator'], $psCfg['default_subaccount'])
    );
    $service->attachObserver(new SmsAndAuditObserver($pdo));
    return $service;
}

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function currentUser(): ?array
{
    return $_SESSION['user'] ?? null;
}

function requireRole(array $allowedRoles): array
{
    $user = currentUser();
    if (!$user || !in_array($user['role'], $allowedRoles, true)) {
        setFlash('error', 'Please log in with an authorized account to access that page.');
        header('Location: ' . BASE_URL . '/index.php');
        exit;
    }

    if ($user['role'] === 'student') {
        $pdo = getPDO();
        $chk = $pdo->prepare("SELECT account_status, blacklist_reason FROM users WHERE id = ? LIMIT 1");
        $chk->execute([$user['id']]);
        $fresh = $chk->fetch();
        if ($fresh && $fresh['account_status'] === 'Blacklisted') {
            unset($_SESSION['user']);
            $reason = $fresh['blacklist_reason'] ?: 'Disciplinary breach of Hall/Hostel Regulations.';
            setFlash('error', "ACCESS DENIED: Your Index Number ({$user['index_number']}) is BLACKLISTED from all USTED University Halls and Affiliated Hostels. Reason: {$reason}");
            header('Location: ' . BASE_URL . '/index.php');
            exit;
        }
    }

    return $user;
}

function redirectToDashboard(string $role): void
{
    $target = match ($role) {
        'admin'  => '/admin/dashboard.php',
        'porter' => '/porter/dashboard.php',
        default  => '/student/dashboard.php',
    };
    header('Location: ' . BASE_URL . $target);
    exit;
}
function getHostelRulesAndTerms(): array
{
    return [
        'regulations' => [
            'Non-Refundable Fee & Misconduct Expulsion Policy: All accommodation fees paid into either a University Hall or a Private Affiliated Hostel are strictly non-refundable upon voluntary exit, and a paid bed space remains reserved for the student until the end of the academic year. However, any resident found guilty of serious misconduct or breach of regulations will be sacked (dismissed) immediately and blacklisted from all USTED-managed halls and affiliated hostels.',
            'University Halls vs. Private Affiliated Hostels Dismissal Rule: In University-Owned Halls, dismissal for misconduct carries zero refund under any circumstance. In Private Affiliated Hostels only, if a Hostel Manager dismisses (sacks) a resident and submits a formal written dismissal & refund request letter to the University, the Administration may compute a pro-rata refund based strictly on the remaining unspent months of the academic year (less any damage or utility deductions).',
            'Single-Sex Room Occupancy Rule: A hall or hostel may be designated as Mixed or Single-Sex. In Mixed facilities, male rooms and female rooms may sit opposite or adjacent to each other and may share common corridor washrooms or kitchens, provided every individual room (whether 1-in-a-room, 2-in-a-room, or more) is occupied strictly by one sex (all-male or all-female).',
            'Room Facility Tiers & Shared Spaces: Students must select rooms matching their preferred facility package (Self-Contained Executive with Fridge/TV/Toilet & Bath/Private Porch, Self-Contained Plus with Toilet & Bath/Porch, En-Suite with Toilet & Bath only, or Standard Room sharing washroom and kitchen/porch) and respect shared corridor facilities.',
            'Single Bed Quota & Academic Year Billing: Each student is entitled to one (1) active bed space covering the full academic year (Semesters 1 & 2). Sub-letting, selling, or transferring a room slot to another person is strictly prohibited and leads to immediate dismissal and blacklisting.',
            '24-Hour Deposit Hold Rule: A reserved space is held for exactly 24 hours. Unpaid reservations expire automatically and return to the public room pool.',
            'Mandatory Porter Check-In: No student may occupy a room without presenting a verified Paystack Clearance Slip to the school-appointed Hostel Porter at the lodge for official Checked_In verification.',
            'Quiet Hours & Visitation: Quiet study hours run from 10:00 PM to 6:00 AM daily. Visitors are permitted only between 8:00 AM and 8:00 PM and must sign the Porter Lodge register.',
            'Electrical & Fire Safety: High-wattage cooking appliances (electric stoves, immersion heaters, gas cylinders) are banned inside bedrooms; cooking is permitted only on private porches or designated shared kitchen spaces.',
        ],
        'dos' => [
            'Read all hostel terms, non-refundable fee rules, and misconduct dismissal policies carefully before creating an account or reserving a room.',
            'Check your selected room capacity and facility package (Fridge, TV, Toilet & Bath, Porch, or Shared Kitchen) before paying.',
            'Complete your Paystack deposit within 24 hours of placing a hold and print or save your Clearance Slip.',
            'Keep shared corridor washrooms, kitchens, and porches clean and report any faulty sockets or plumbing via the Maintenance Issues portal.',
            'Cooperate with school-appointed Hostel Porters and Private Hostel Managers during check-in verification and routine inspections.',
        ],
        'donts' => [
            'Do NOT engage in any form of bad misconduct, fighting, theft, vandalism, or rule violations—you will be sacked immediately, blacklisted, and forfeit your University Hall fee.',
            'Do NOT share a bedroom with a member of the opposite sex; all multi-occupant rooms are strictly single-sex.',
            'Do NOT cook inside enclosed bedrooms—use only your private porch or designated shared kitchen area.',
            'Do NOT share your portal password, booking reference code, or clearance slip with unauthorized persons.',
            'Do NOT squat unregistered guests overnight or sub-let your bed space to another student.',
            'Do NOT tamper with room appliances (fridge, TV, fan), electrical boards, or plumbing fixtures.',
        ],
    ];
}
