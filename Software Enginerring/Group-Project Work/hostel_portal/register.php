<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$pdo = getPDO();
$rulesData = getHostelRulesAndTerms();
$univHallsList = [];
try {
    $univHallsList = $pdo->query("SELECT id, name FROM hostels WHERE ownership_type = 'University_Owned' ORDER BY name")->fetchAll();
} catch (Throwable $e) {}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $indexNumber = strtoupper(trim((string)($_POST['index_number'] ?? '')));
    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $department = trim((string)($_POST['department'] ?? ''));
    $course = trim((string)($_POST['course'] ?? ''));
    $gender = ($_POST['gender'] ?? 'M') === 'F' ? 'F' : 'M';
    $studentLevel = in_array(($_POST['student_level'] ?? '100'), ['100', '200', '300', '400'], true) ? $_POST['student_level'] : '100';
    $assignedHallId = ($studentLevel === '100' && !empty($_POST['assigned_hall_id'])) ? (int)$_POST['assigned_hall_id'] : null;
    $password = (string)($_POST['password'] ?? '');
    $agreeTerms = isset($_POST['agree_terms']) && $_POST['agree_terms'] === '1';

    $blCheck = $pdo->prepare("SELECT index_number, account_status, blacklist_reason FROM users WHERE index_number = ? OR email = ? LIMIT 1");
    $blCheck->execute([$indexNumber, $email]);
    $existingUser = $blCheck->fetch();

    if ($existingUser && ($existingUser['account_status'] ?? 'Active') === 'Blacklisted') {
        $reason = $existingUser['blacklist_reason'] ?: 'Removed from university accommodation due to misconduct.';
        setFlash('error', "Registration blocked: Index Number {$existingUser['index_number']} is barred from registering or booking accommodation. Reason: {$reason}");
    } elseif (!$agreeTerms) {
        setFlash('error', 'Please read and tick the box to accept the hostel rules before registering.');
    } elseif ($indexNumber === '' || $fullName === '' || $email === '' || $phone === '' || strlen($password) < 6) {
        setFlash('error', 'Please fill in all fields and use a password with at least 6 characters.');
    } else {
        try {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $ins = $pdo->prepare(
                "INSERT INTO users (index_number, full_name, email, phone, department, course, gender, student_level, assigned_hall_id, role, password_hash, terms_accepted_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'student', ?, NOW())"
            );
            $ins->execute([$indexNumber, $fullName, $email, $phone, $department, $course, $gender, $studentLevel, $assignedHallId, $hash]);
            $newUserId = (int)$pdo->lastInsertId();

            $logStmt = $pdo->prepare("INSERT INTO audit_logs (event_name, reference_id, details) VALUES ('TERMS_ACCEPTED', ?, ?)");
            $logStmt->execute([$newUserId, "Student {$indexNumber} ({$fullName}) accepted Hostel Rules & Terms upon registration"]);

            setFlash('success', "Account created for {$fullName} ({$indexNumber}). Please sign in below to continue.");
            header('Location: ' . BASE_URL . '/index.php');
            exit;
        } catch (Throwable $e) {
            setFlash('error', 'This index number or email is already registered.');
        }
    }
}

$isRulesOnlyView = (($_GET['view'] ?? '') === 'rules');
$pageTitle = ($isRulesOnlyView ? 'Hostel Rules, Regulations & Terms - ' : 'New Student Registration - ') . APP_NAME;
require_once __DIR__ . '/includes/header.php';
?>

<?php if ($isRulesOnlyView): ?>
<div class="page-header">
    <h1>Hostel Rules, Regulations &amp; Portal Terms</h1>
    <a href="<?= e(BASE_URL) ?>/index.php" class="btn btn-primary">Proceed to Login / Registration</a>
</div>

<div class="card">
    <h2>Official Hostel Rules &amp; Booking Regulations</h2>
    <p class="muted-note">Read and accept these rules before registering, reserving a room, or checking in.</p>
    <ol class="rules-list" style="padding-left:22px;">
        <?php foreach ($rulesData['regulations'] as $rule): ?>
            <li><?= e($rule) ?></li>
        <?php endforeach; ?>
    </ol>
</div>

<div class="grid-2">
    <div class="card card-do">
        <h2>Resident Do's (Mandatory Conduct)</h2>
        <ul class="rules-list">
            <?php foreach ($rulesData['dos'] as $item): ?>
                <li><?= e($item) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>

    <div class="card card-dont">
        <h2>Resident Don'ts (Prohibited Acts)</h2>
        <ul class="rules-list">
            <?php foreach ($rulesData['donts'] as $item): ?>
                <li><?= e($item) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
<?php else: ?>

<div class="auth-wrapper" style="max-width:760px;">
    <div class="card">
        <div class="ticket-work-header" style="margin-bottom:10px;">
            <h2 style="margin:0;">New Student Registration</h2>
            <a href="<?= e(BASE_URL) ?>/index.php" class="btn btn-secondary btn-sm">Back to Login</a>
        </div>
        <p class="muted-note">Read the hostel rules below, fill in your student details, and submit to create your account.</p>

        <div class="terms-scroll-box" aria-label="Hostel Rules and Regulations">
            <h4>1. Hostel Rules &amp; Regulations</h4>
            <ol style="padding-left:20px;">
                <?php foreach ($rulesData['regulations'] as $rule): ?>
                    <li><?= e($rule) ?></li>
                <?php endforeach; ?>
            </ol>

            <h4>2. Resident Do's</h4>
            <ul>
                <?php foreach ($rulesData['dos'] as $doItem): ?>
                    <li><?= e($doItem) ?></li>
                <?php endforeach; ?>
            </ul>

            <h4>3. Resident Don'ts</h4>
            <ul>
                <?php foreach ($rulesData['donts'] as $dontItem): ?>
                    <li><?= e($dontItem) ?></li>
                <?php endforeach; ?>
            </ul>
            <p style="margin-top:8px;"><a href="<?= e(BASE_URL) ?>/register.php?view=rules" target="_blank">Open full Rules &amp; Terms page in a new tab</a></p>
        </div>

        <form method="post" action="">
            <div class="grid-2">
                <div class="form-group">
                    <label for="index_number">Student Index Number</label>
                    <input type="text" id="index_number" name="index_number" placeholder="e.g. 522104099" required>
                </div>
                <div class="form-group">
                    <label for="full_name">Full Name</label>
                    <input type="text" id="full_name" name="full_name" placeholder="Enter full name" required>
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label for="email">Student E-mail</label>
                    <input type="email" id="email" name="email" placeholder="student@example.com" required>
                </div>
                <div class="form-group">
                    <label for="phone">Phone Number (for SMS Alerts)</label>
                    <input type="text" id="phone" name="phone" placeholder="e.g. 0244123456" required>
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label for="reg_dept">Department</label>
                    <input type="text" id="reg_dept" name="department" placeholder="e.g. Information Technology Education" required>
                </div>
                <div class="form-group">
                    <label for="reg_course">Course / Programme</label>
                    <input type="text" id="reg_course" name="course" placeholder="e.g. B.Sc. Information Technology" required>
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label for="gender">Gender</label>
                    <select id="gender" name="gender" required>
                        <option value="M">Male</option>
                        <option value="F">Female</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="student_level">Academic Level</label>
                    <select id="student_level" name="student_level" onchange="toggleAdmissionHallBox(this.value)" required>
                        <option value="100" selected>Level 100 (Freshman)</option>
                        <option value="200">Level 200 (Continuing)</option>
                        <option value="300">Level 300 (Continuing)</option>
                        <option value="400">Level 400 (Final Year)</option>
                    </select>
                </div>
            </div>
            <div class="form-group" id="admission_hall_box">
                <label for="assigned_hall_id">Hall on Admission Letter (Level 100 Only)</label>
                <select id="assigned_hall_id" name="assigned_hall_id">
                    <option value="">-- Not Assigned / Choose Any Available Hall --</option>
                    <?php foreach ($univHallsList as $uh): ?>
                        <option value="<?= (int)$uh['id'] ?>"><?= e($uh['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="reg_password">Create Password</label>
                <input type="password" id="reg_password" name="password" minlength="6" placeholder="Minimum 6 characters" required>
            </div>

            <div class="terms-consent-row">
                <label class="checkbox-label" for="agree_terms">
                    <input type="checkbox" id="agree_terms" name="agree_terms" value="1" required>
                    <span>I have read and agree to follow all <strong>Hostel Rules, Regulations, Do's &amp; Don'ts</strong>.</span>
                </label>
            </div>

            <button type="submit" class="btn btn-success btn-block">Create Student Account</button>
        </form>
    </div>
</div>

<script>
function toggleAdmissionHallBox(lvl) {
    var box = document.getElementById('admission_hall_box');
    if (box) box.style.display = (lvl === '100') ? 'block' : 'none';
}
</script>

<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
