
<?php

// =========================
// SESSION AND FILES
// =========================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/hep_admin_functions.php';
require_once __DIR__ . '/../php/hep_admin_queries.php';
require_once __DIR__ . '/../php/notification_functions.php';


// =========================
// CHECK LOGIN AND ROLE
// =========================

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

requireStudentAffairs();


// =========================
// CHECK REQUEST METHOD
// =========================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}


// =========================
// VALIDATE CSRF TOKEN
// =========================

verifyCsrf();


// =========================
// GET FORM DATA
// =========================

$userId   = strtoupper(trim($_POST['user_id'] ?? ''));
$title    = trim($_POST['title'] ?? '');
$type     = trim($_POST['type'] ?? '');
$date     = trim($_POST['date'] ?? '');
$desc     = trim($_POST['description'] ?? '');
$evidence = trim($_POST['evidence'] ?? '');

$clubRaw = trim($_POST['club_id'] ?? '');

$clubId = ($clubRaw === '')
    ? null
    : filter_var($clubRaw, FILTER_VALIDATE_INT);


// =========================
// VALIDATE FORM DATA
// =========================

$errors = [];


// Student ID

if ($userId === '') {

    $errors[] = 'Please enter a student ID.';

} elseif (!studentExists($pdo, $userId)) {

    $errors[] = 'No student with that ID.';

}


// Achievement title

if ($title === '' || mb_strlen($title) > 120) {
    $errors[] = 'Title must be 1 to 120 characters.';
}


// Achievement type

if (!in_array($type, ACHIEVEMENT_TYPES, true)) {
    $errors[] = 'Please choose a valid achievement type.';
}


// Achievement date

if (!isValidDate($date) || $date > date('Y-m-d')) {
    $errors[] = 'Please enter a valid date that is not in the future.';
}


// Description

if ($desc === '' || mb_strlen($desc) > 1000) {
    $errors[] = 'Description must be 1 to 1000 characters.';
}


// Evidence link

if ($evidence !== '' && safeUrl($evidence) === '') {
    $errors[] = 'Evidence must be a valid HTTP or HTTPS link.';
}


// Optional club

if (
    $clubRaw !== '' &&
    (
        $clubId === false ||
        !clubExists($pdo, $clubId)
    )
) {
    $errors[] = 'Please choose a valid club.';
}


// =========================
// RETURN IF VALIDATION FAILS
// =========================

if (!empty($errors)) {

    setFlash('error', implode(' ', array_unique($errors)));

    header('Location: hep-admin.php');
    exit;
}


// =========================
// CREATE ACHIEVEMENT
// =========================

try {

    $pdo->beginTransaction();


    // Create achievement with Approved status.

    createApprovedAchievement(
        $pdo,
        [
            'user_id' => $userId,
            'club_id' => $clubId,
            'title' => $title,
            'description' => $desc,
            'date' => $date,
            'type' => $type,
            'evidence' => $evidence
        ],
        $_SESSION['user_id']
    );


    // Notify the student.

    createNotification(
        $pdo,
        $userId,
        'ACHIEVEMENT',
        'Achievement added',
        'Student Affairs added the achievement "' . $title . '" to your profile.'
    );


    // Save both operations.

    $pdo->commit();


    setFlash(
        'ok',
        'Achievement added successfully for ' . $userId . '.'
    );


} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    setFlash(
        'error',
        'Unable to add the achievement. Please try again.'
    );

}


// =========================
// RETURN TO HEP ADMIN
// =========================

header('Location: hep-admin.php');
exit;

