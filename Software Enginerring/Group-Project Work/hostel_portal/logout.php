<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

session_destroy();
session_start();
setFlash('success', 'You have been logged out.');
header('Location: ' . BASE_URL . '/index.php');
exit;
