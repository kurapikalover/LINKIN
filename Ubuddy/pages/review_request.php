<?php
// Approve/Reject a New Event, Club Detail Change or Event Detail Change request.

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

$id       = filter_input(INPUT_POST, 'request_id', FILTER_VALIDATE_INT);
$decision = $_POST['decision'] ?? '';
$note     = mb_substr(trim($_POST['note'] ?? ''), 0, 1000);

if (!$id || $id < 1 || !in_array($decision, ['Approved', 'Rejected'], true)) {
    http_response_code(400);
    exit('Invalid request');
}

try {
    // Decision, applied change and notification succeed together or not at all.
    $pdo->beginTransaction();

    $result = reviewChangeRequest($pdo, $id, $decision, $_SESSION['user_id'], $note);

    if ($result === false) {
        $pdo->rollBack();
        setFlash('error', 'That request was already reviewed.');
    } else {
        $approved = ($decision === 'Approved');
        $what     = $result['request_type'] . ($result['subject'] !== '' ? ' (' . $result['subject'] . ')' : '');
        $message  = 'Your request "' . $what . '" was ' . ($approved ? 'approved.' : 'not approved.');
        if ($note !== '') {
            $message .= ' Feedback: ' . $note;
        }

        createNotification(
            $pdo,
            $result['requested_by'],
            'REQUEST',
            $approved ? 'Request approved' : 'Request not approved',
            $message
        );

        $pdo->commit();
        setFlash('ok', 'Request ' . strtolower($decision) . '.');
    }

} catch (RuntimeException $e) {          // invalid stored data: nothing is saved
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    setFlash('error', 'Could not apply the request: ' . $e->getMessage());

} catch (PDOException $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log($e->getMessage());
    http_response_code(500);
    exit('Something went wrong.');
}

header('Location: hep-admin.php');
exit;