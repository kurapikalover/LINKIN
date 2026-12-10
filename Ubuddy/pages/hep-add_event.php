<?php
// HEP adds its own event (registration opening, etc.). club_id stays NULL.

require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/hep_admin_functions.php';
require_once __DIR__ . '/../php/hep_admin_queries.php';

requireStudentAffairs();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}
verifyCsrf();

[$clean, $errors] = cleanRequestFields($_POST, EVENT_CHANGE_FIELDS);

foreach (['event_name', 'start_date', 'end_date', 'location'] as $required) {
    if (empty($clean[$required])) {
        $errors[] = fieldLabel($required) . ' is required.';
    }
}
if (!$errors && !dateOrderOk($clean['start_date'], $clean['end_date'])) {
    $errors[] = 'The end date is before the start date.';
}

if ($errors) {
    setFlash('error', implode(' ', array_unique($errors)));
    header('Location: hep-admin.php');
    exit;
}

try {
    createEvent($pdo, $clean, null);
    setFlash('ok', 'Event added.');
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit('Something went wrong.');
}

header('Location: hep-admin.php');
exit;