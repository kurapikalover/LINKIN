
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/shared_functions.php';
require_once __DIR__ . '/../php/hep_admin_functions.php';
require_once __DIR__ . '/../php/hep_admin_queries.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

requireStudentAffairs();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: hep-admin.php');
    exit;
}

verifyCsrf();

$categories = getCategoryNames($pdo);

// Validate submitted fields.
[$clean, $errors] = cleanRequestFields($_POST, CLUB_CHANGE_FIELDS);

// Required fields.
if (empty($clean['club_name'])) {
    $errors[] = 'Club name is required.';
}

if (empty($clean['category_id'])) {
    $errors[] = 'Please choose a category.';
}

// Validate category.
if (
    !empty($clean['category_id']) &&
    !isset($categories[(int)$clean['category_id']])
) {
    $errors[] = 'Please choose a valid category.';
}

// Check duplicate club name.
if (
    !empty($clean['club_name']) &&
    clubNameExists($pdo, $clean['club_name'])
) {
    $errors[] = 'A club with that name already exists.';
}

if ($errors) {
    setFlash('error', implode(' ', array_unique($errors)));
    header('Location: hep-admin.php');
    exit;
}

try {

    $newId = createClub($pdo, $clean);

    setFlash(
        'ok',
        'Club "' . $clean['club_name'] . '" created (ID ' . $newId
        . '). A System Admin can now assign its first committee admin.'
    );

} catch (Throwable $e) {

    error_log($e->getMessage());

    setFlash(
        'error',
        'Unable to create the club. Please check the information and try again.'
    );
}

header('Location: hep-admin.php');
exit;
