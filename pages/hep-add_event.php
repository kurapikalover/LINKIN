
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../php/db.php';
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

[$clean, $errors] = cleanRequestFields($_POST, EVENT_CHANGE_FIELDS);

// Required fields
foreach (['event_name', 'start_date', 'end_date', 'location'] as $required) {
    if (empty($clean[$required])) {
        $errors[] = fieldLabel($required) . ' is required.';
    }
}

// Validate date order
if (
    empty($errors) &&
    !dateOrderOk($clean['start_date'], $clean['end_date'])
) {
    $errors[] = 'The end date cannot be earlier than the start date.';
}

if ($errors) {
    setFlash('error', implode(' ', array_unique($errors)));
    header('Location: hep-admin.php');
    exit;
}

try {

    // HEP-created events do not belong to a specific club.
    createEvent($pdo, $clean, null);

    setFlash('ok', 'Event added successfully!');

} catch (Throwable $e) {

    error_log($e->getMessage());

    setFlash('error', 'Unable to add the event. Please try again.');
}

header('Location: hep-admin.php');
exit;
