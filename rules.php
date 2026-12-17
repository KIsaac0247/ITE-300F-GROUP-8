<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/rules_content.php';

$rulesData = getHostelRulesAndTerms();
$pageTitle = 'Hostel Rules, Regulations & Terms - ' . APP_NAME;
require_once __DIR__ . '/includes/header.php';
?>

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

<?php require_once __DIR__ . '/includes/footer.php'; ?>
