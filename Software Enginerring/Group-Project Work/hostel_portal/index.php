<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

// Handle logout directly inside index.php (?action=logout)
if (($_GET['action'] ?? '') === 'logout') {
    session_destroy();
    session_start();
    setFlash('success', 'You have been logged out.');
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

if ($user = currentUser()) {
    redirectToDashboard($user['role']);
}

$pdo = getPDO();
$viewMode = (($_GET['view'] ?? ($_POST['view_mode'] ?? 'login')) === 'forgot') ? 'forgot' : 'login';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($viewMode === 'forgot') {
        $identifier = trim((string)($_POST['identifier'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = preg_replace('/\D+/', '', (string)($_POST['phone'] ?? '')) ?? '';
        $newPassword = (string)($_POST['new_password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');

        if ($identifier === '' || $email === '' || $phone === '') {
            setFlash('error', 'Please enter your Index Number / Username, Registered E-mail, and Phone Number.');
        } elseif (strlen($newPassword) < 6) {
            setFlash('error', 'New password must be at least 6 characters long.');
        } elseif ($newPassword !== $confirmPassword) {
            setFlash('error', 'New password and confirmation password do not match.');
        } else {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE index_number = ? LIMIT 1");
            $stmt->execute([$identifier]);
            $account = $stmt->fetch();

            $storedEmail = $account ? strtolower(trim((string)$account['email'])) : '';
            $storedPhone = $account ? (preg_replace('/\D+/', '', (string)$account['phone']) ?? '') : '';

            if (!$account || $storedEmail !== $email || $storedPhone !== $phone) {
                setFlash('error', 'Verification failed: The Index Number/Username, E-mail, and Phone Number do not match our records.');
            } elseif (($account['account_status'] ?? 'Active') === 'Blacklisted') {
                setFlash('error', 'This account is blacklisted and cannot be reset.');
            } else {
                $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
                $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([$newHash, $account['id']]);

                $logStmt = $pdo->prepare("INSERT INTO audit_logs (event_name, reference_id, details) VALUES ('PASSWORD_RESET', ?, ?)");
                $logStmt->execute([(int)$account['id'], "Password reset completed for {$account['full_name']} ({$account['index_number']}) after credential verification."]);

                setFlash('success', "Password reset successful for {$account['full_name']} ({$account['index_number']}). Sign in with your new password.");
                header('Location: ' . BASE_URL . '/index.php');
                exit;
            }
        }
    } else {
        $identifier = trim((string)($_POST['identifier'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        $stmt = $pdo->prepare("SELECT * FROM users WHERE index_number = ? OR email = ? LIMIT 1");
        $stmt->execute([$identifier, $identifier]);
        $account = $stmt->fetch();

        $validPassword = false;
        if ($account) {
            if ($account['password_hash'] === 'SEED_123456' && $password === '123456') {
                $nativeHash = password_hash('123456', PASSWORD_BCRYPT);
                $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([$nativeHash, $account['id']]);
                $validPassword = true;
            } elseif (password_verify($password, $account['password_hash'])) {
                $validPassword = true;
            }
        }

        if ($account && $validPassword) {
            if (($account['account_status'] ?? 'Active') === 'Blacklisted') {
                $reason = $account['blacklist_reason'] ?: 'Removed from university accommodation due to misconduct.';
                setFlash('error', "Access Denied: Index Number {$account['index_number']} is barred from logging into or booking accommodation. Reason: {$reason}");
            } else {
                unset($account['password_hash']);
                $_SESSION['user'] = $account;
                setFlash('success', 'Welcome back, ' . $account['full_name'] . '.');
                redirectToDashboard($account['role']);
            }
        } else {
            setFlash('error', 'Invalid username/index number or password.');
        }
    }
}

$pageTitle = ($viewMode === 'forgot' ? 'Reset Forgotten Password - ' : 'Portal Sign In - ') . APP_NAME;
require_once __DIR__ . '/includes/header.php';
?>

<?php if ($viewMode === 'forgot'): ?>
<div class="auth-wrapper" style="max-width:540px;">
    <div class="card">
        <div class="ticket-work-header" style="margin-bottom:10px;">
            <h2 style="margin:0;">Reset Forgotten Password</h2>
            <a href="<?= e(BASE_URL) ?>/index.php" class="btn btn-secondary btn-sm">Back to Login</a>
        </div>
        <p class="muted-note">Verify your identity using your <strong>Index Number (or Staff Username)</strong>, <strong>Registered E-mail Address</strong>, and <strong>Registered Phone Number</strong> to set a new password.</p>

        <form method="post" action="<?= e(BASE_URL) ?>/index.php?view=forgot">
            <input type="hidden" name="view_mode" value="forgot">
            <div class="form-group">
                <label for="fp_identifier">Student Index Number or Staff Username</label>
                <input type="text" id="fp_identifier" name="identifier" placeholder="e.g. 5240100434 or Hostelporter1" required>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label for="fp_email">Registered E-mail Address</label>
                    <input type="email" id="fp_email" name="email" placeholder="Enter your registered email" required>
                </div>
                <div class="form-group">
                    <label for="fp_phone">Registered Phone Number</label>
                    <input type="text" id="fp_phone" name="phone" placeholder="e.g. 0548695321" required>
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label for="fp_new_pass">New Password (Min. 6 Characters)</label>
                    <input type="password" id="fp_new_pass" name="new_password" minlength="6" placeholder="Enter new password" required>
                </div>
                <div class="form-group">
                    <label for="fp_conf_pass">Confirm New Password</label>
                    <input type="password" id="fp_conf_pass" name="confirm_password" minlength="6" placeholder="Re-enter new password" required>
                </div>
            </div>
            <button type="submit" class="btn btn-primary btn-block">Verify Credentials &amp; Reset Password</button>
        </form>
    </div>
</div>
<?php else: ?>
<div class="auth-wrapper auth-login-compact">
    <div class="card auth-card-compact">
        <div class="auth-card-head">
            <h2>Portal Sign In</h2>
            <p class="muted-note">Enter your student index number or staff username.</p>
        </div>
        <form method="post" action="<?= e(BASE_URL) ?>/index.php">
            <input type="hidden" name="view_mode" value="login">
            <div class="form-group">
                <label for="identifier">Username or Student Index Number</label>
                <input type="text" id="identifier" name="identifier" placeholder="e.g. Hosteladmin, Hostelporterm, or 522104001" required>
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" placeholder="Enter password" required>
            </div>
            <div class="auth-actions-row">
                <button type="submit" class="btn btn-primary">Sign In</button>
                <a href="<?= e(BASE_URL) ?>/register.php" target="_blank" rel="noopener" class="btn btn-success">New Student Register</a>
            </div>
            <div style="margin-top:8px; text-align:right;">
                <a href="<?= e(BASE_URL) ?>/index.php?view=forgot" style="font-size:0.82rem; color:#1e3a5f; font-weight:600; text-decoration:none;">Forgot Password? Reset Password</a>
            </div>
        </form>

        <div class="demo-credentials-box">
            <strong>Initial Admin Setup:</strong> Username <code>Hosteladmin</code> &bull; Password <code>123456</code>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
