<?php
// HEP adds an achievement directly for a student (saved as Approved).

require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/hep_admin_functions.php';
require_once __DIR__ . '/../php/hep_admin_queries.php';
require_once __DIR__ . '/../php/notification_functions.php';

requireStudentAffairs();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}
verifyCsrf();

$userId   = strtoupper(trim($_POST['user_id'] ?? ''));
$title    = trim($_POST['title'] ?? '');
$type     = $_POST['type'] ?? '';
$date     = trim($_POST['date'] ?? '');
$desc     = trim($_POST['description'] ?? '');
$evidence = trim($_POST['evidence'] ?? '');
$clubRaw  = $_POST['club_id'] ?? '';
$clubId   = ($clubRaw === '') ? null : filter_var($clubRaw, FILTER_VALIDATE_INT);

$errors = [];

if (!studentExists($pdo, $userId))                       $errors[] = 'No student with that ID.';
if ($title === '' || mb_strlen($title) > 120)            $errors[] = 'Title must be 1 to 120 characters.';           
if (!in_array($type, ACHIEVEMENT_TYPES, true))           $errors[] = 'Please choose a valid type.';
if (!isValidDate($date) || $date > date('Y-m-d'))        $errors[] = 'Please enter a valid date that is not in the future.';
if ($desc === '' || mb_strlen($desc) > 1000)             $errors[] = 'Description must be 1 to 1000 characters.';
if ($evidence !== '' && safeUrl($evidence) === '')       $errors[] = 'Evidence must be an http(s) link.';
if ($clubRaw !== '' && ($clubId === false || !clubExists($pdo, $clubId))) {
    $errors[] = 'Please choose a valid club.';
}

if ($errors) {
    setFlash('error', implode(' ', $errors));
    header('Location: hep-admin.php');
    exit;
}

try {
    $pdo->beginTransaction();

    createApprovedAchievement($pdo, [
        'user_id' => $userId, 'club_id' => $clubId, 'title' => $title, 'description' => $desc,
        'date' => $date, 'type' => $type, 'evidence' => $evidence,
    ], $_SESSION['user_id']);

    createNotification(
        $pdo, $userId, 'ACHIEVEMENT', 'Achievement added',
        'Student Affairs added the achievement "' . $title . '" to your profile.'
    );

    $pdo->commit();
    setFlash('ok', 'Achievement added for ' . $userId . '.');

} catch (PDOException $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log($e->getMessage());
    http_response_code(500);
    exit('Something went wrong.');
}

header('Location: hep-admin.php');
exit;