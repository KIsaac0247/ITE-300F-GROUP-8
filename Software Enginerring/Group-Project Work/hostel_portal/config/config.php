<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Africa/Accra');

// Application & Institution Constants
define('APP_NAME', 'Campus Hostel Booking & Issue Portal');
define('UNIVERSITY_NAME', 'University of Skills Training and Entrepreneurial Development (USTED)');
define('UNIVERSITY_SHORT_NAME', 'USTED — Kumasi Campus');
// Academic Year is managed dynamically via portal_settings in the Admin Console

// Automatically detect base URL under XAMPP (e.g. /hostel_portal)
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$rootPath = preg_replace('#/(student|porter|admin|payment|api)$#', '', $scriptDir);
define('BASE_URL', rtrim($rootPath, '/'));

// MySQL 8.0 Database Configuration (XAMPP / Standalone MySQL on port 3306)
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'campus_hostel_db');
define('DB_USER', 'hostel_user');
define('DB_PASS', 'HostelPass2026!');

// Paystack Sandbox Configuration
define('PAYSTACK_SECRET_KEY', 'sk_test_your_paystack_secret_key_here');
define('PAYSTACK_PUBLIC_KEY', 'pk_test_your_paystack_public_key_here');

// Offline Presentation Fallback Mode
define('PAYSTACK_OFFLINE_SIMULATOR', true);

// SMS Gateway Configuration (Arkesel Ghana)
define('SMS_SENDER_ID', 'USTEDHalls');
define('SMS_MODE', 'sandbox'); // 'sandbox' or 'live'
define('ARKESEL_API_KEY', '');

/**
 * Auto-detects the official "USTED LOGO" image inside assets/images/
 */
function getUstedLogoUrl(): string
{
    $imagesDir = __DIR__ . '/../assets/images';
    $candidates = [
        'USTED LOGO.png',
        'USTED LOGO.jpg',
        'USTED LOGO.jpeg',
        'USTED LOGO.webp',
        'usted_logo.png',
        'usted_logo.jpg',
        'usted_logo.jpeg',
        'usted_logo.webp',
        'usted_logo.svg',
    ];
    foreach ($candidates as $file) {
        if (is_file($imagesDir . '/' . $file)) {
            return BASE_URL . '/assets/images/' . rawurlencode($file);
        }
    }
    return BASE_URL . '/assets/images/usted_logo.svg';
}

/**
 * Shared PDO Connection Singleton
 */
function getPDO(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}
/**
 * Reads the active Academic Year from portal_settings (editable directly from the Admin UI)
 */
function getCurrentAcademicYear(): string
{
    static $cachedYear = null;
    if ($cachedYear !== null) {
        return $cachedYear;
    }
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare("SELECT setting_value FROM portal_settings WHERE setting_key = 'academic_year' LIMIT 1");
        $stmt->execute();
        $val = $stmt->fetchColumn();
        if (is_string($val) && trim($val) !== '') {
            $cachedYear = trim($val);
            return $cachedYear;
        }
    } catch (Throwable $e) {
        // Fallback if portal_settings table has not been imported yet
    }
    $cachedYear = '2026/2027 Academic Year (Sem 1 & 2)';
    return $cachedYear;
}
/**
 * Reads any key-value setting from portal_settings with safe fallback
 */
function getPortalSetting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            $pdo = getPDO();
            $stmt = $pdo->query("SELECT setting_key, setting_value FROM portal_settings");
            foreach ($stmt->fetchAll() as $row) {
                $cache[(string)$row['setting_key']] = (string)$row['setting_value'];
            }
        } catch (Throwable $e) {
            // Fallback if portal_settings table is not yet created
        }
    }
    return isset($cache[$key]) && trim($cache[$key]) !== '' ? trim($cache[$key]) : $default;
}

/**
 * Returns live Paystack gateway configuration stored in portal_settings (editable via Admin UI)
 */
function getPaystackConfig(): array
{
    $mode = getPortalSetting('paystack_mode', PAYSTACK_OFFLINE_SIMULATOR ? 'sandbox' : 'live');
    $publicKey = getPortalSetting('paystack_public_key', PAYSTACK_PUBLIC_KEY);
    $secretKey = getPortalSetting('paystack_secret_key', PAYSTACK_SECRET_KEY);
    $defaultSubaccount = getPortalSetting('paystack_default_subaccount', '');

    return [
        'mode'               => ($mode === 'live') ? 'live' : 'sandbox',
        'offline_simulator'  => ($mode !== 'live'),
        'public_key'         => $publicKey,
        'secret_key'         => $secretKey,
        'default_subaccount' => $defaultSubaccount,
    ];
}
