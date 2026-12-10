<?php
// Receives the Approve/Reject form, saves the decision, notifies the student,
// then goes back to the list. No HTML here.

require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/hep_admin_functions.php';
require_once __DIR__ . '/../php/hep_admin_queries.php';
require_once __DIR__ . '/../php/notification_functions.php';

requireStudentAffairs();                                  // 1. right role?

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {              // 2. POST only
    http_response_code(405);
    exit('Method not allowed');
}

verifyCsrf();                                             // 3. form came from our site?

$id       = filter_input(INPUT_POST, 'achievement_id', FILTER_VALIDATE_INT);
$decision = $_POST['decision'] ?? '';
$note     = mb_substr(trim($_POST['note'] ?? ''), 0, 1000);

// 4. Whitelist: never save a value just because the browser sent it
if (!$id || $id < 1 || !in_array($decision, ['Approved', 'Rejected'], true)) {
    http_response_code(400);
    exit('Invalid request');
}

try {
    // 5. Transaction: the decision and the notification are saved together.
    //    If the notification fails, the decision is rolled back too.
    $pdo->beginTransaction();

    $reviewed = reviewAchievement($pdo, $id, $decision, $_SESSION['user_id'], $note);

    // $reviewed is false when it was already reviewed: save nothing, notify nobody.
    if ($reviewed) {
        $approved = ($decision === 'Approved');

        $title   = $approved ? 'Achievement approved' : 'Achievement not approved';
        $message = 'Your achievement "' . $reviewed['achievement_title'] . '" was '
                 . ($approved ? 'approved.' : 'not approved.');

        if ($note !== '') {
            $message .= ' Feedback: ' . $note;
        }

        createNotification(
            $pdo,
            $reviewed['user_id'],
            'ACHIEVEMENT',
            $title,
            $message,
            null          // or a page, e.g. 'myactivity.php', if achievements show there
        );
    }

    $pdo->commit();

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($e->getMessage());       // details go to the server log, not the browser
    http_response_code(500);
    exit('Something went wrong.');
}

header('Location: hep-admin.php');     // also avoids "resubmit form?" on refresh
exit;