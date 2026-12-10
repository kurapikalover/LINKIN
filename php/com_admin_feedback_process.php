
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/com_admin_funct.php';


/* =========================
   REDIRECT HELPER
========================= */

function committeeFeedbackRedirect(
    int $clubId,
    string $status,
    string $search = ''
): void {

    $params = [
        'id' => $clubId,
        'feedback_status' => $status
    ];

    if ($search !== '') {
        $params['feedback_search'] = $search;
    }

    header(
        'Location: ../pages/com-admin.php?' .
        http_build_query($params) .
        '#clubFeedback'
    );

    exit();
}


/* =========================
   ERROR HELPER
========================= */

function committeeFeedbackError(
    string $message,
    int $clubId,
    string $status,
    string $search = ''
): void {

    $_SESSION['error_message'] = $message;

    committeeFeedbackRedirect(
        $clubId,
        $status,
        $search
    );
}


/* =========================
   CHECK LOGIN
========================= */

if (!isset($_SESSION['user_id'])) {
    header('Location: ../pages/login.php');
    exit();
}

$adminUserId = (string) $_SESSION['user_id'];


/* =========================
   CHECK POST REQUEST
========================= */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../pages/com-admin.php');
    exit();
}


/* =========================
   GET POST VALUES
========================= */

$action = $_POST['action'] ?? '';

$feedbackId = filter_input(
    INPUT_POST,
    'feedback_id',
    FILTER_VALIDATE_INT
);

$clubId = filter_input(
    INPUT_POST,
    'club_id',
    FILTER_VALIDATE_INT
);

$csrfToken = $_POST['csrf_token'] ?? '';

$returnSearch = trim(
    (string) ($_POST['return_search'] ?? '')
);

$returnStatus = trim(
    (string) ($_POST['return_status'] ?? 'Pending')
);

$allowedStatuses = [
    'Pending',
    'Reviewed',
    'Archived'
];

if (!in_array($returnStatus, $allowedStatuses, true)) {
    $returnStatus = 'Pending';
}


/* =========================
   VALIDATE CLUB
========================= */

if (!$clubId || $clubId < 1) {

    committeeFeedbackError(
        'Invalid club selected.',
        0,
        $returnStatus,
        $returnSearch
    );
}


/* =========================
   VALIDATE CSRF
========================= */

if (
    empty($_SESSION['csrf_token']) ||
    !is_string($csrfToken) ||
    !hash_equals($_SESSION['csrf_token'], $csrfToken)
) {

    committeeFeedbackError(
        'Invalid request. Please try again.',
        $clubId,
        $returnStatus,
        $returnSearch
    );
}


/* =========================
   VALIDATE FEEDBACK ID
========================= */

if (!$feedbackId || $feedbackId < 1) {

    committeeFeedbackError(
        'Invalid feedback selected.',
        $clubId,
        $returnStatus,
        $returnSearch
    );
}


/* =========================
   CHECK COMMITTEE ADMIN ACCESS
========================= */

try {

    if (
        !isCommitteeAdminForClub(
            $pdo,
            $adminUserId,
            $clubId
        )
    ) {

        committeeFeedbackError(
            'You do not have permission to manage feedback for this club.',
            $clubId,
            $returnStatus,
            $returnSearch
        );
    }


    /* =========================
       PROCESS FEEDBACK ACTION
    ========================= */

    if ($action === 'mark_feedback_reviewed') {

        $pdo->beginTransaction();

        $studentId = markClubFeedbackReviewed(
            $pdo,
            $feedbackId,
            $clubId,
            $adminUserId
        );

        if ($studentId === false) {

            $pdo->rollBack();

            committeeFeedbackError(
                'Unable to mark this feedback as reviewed. It may already have been reviewed or archived.',
                $clubId,
                $returnStatus,
                $returnSearch
            );
        }


        // Notify the original student.

        $stmt = $pdo->prepare("
            INSERT INTO public.notification (
                user_id,
                title,
                message,
                notif_date,
                notif_type,
                is_read,
                link_url
            )
            VALUES (
                :user_id,
                :title,
                :message,
                CURRENT_TIMESTAMP,
                'FEEDBACK',
                FALSE,
                NULL
            )
        ");

        $stmt->execute([
            'user_id' => $studentId,
            'title' => 'Feedback Reviewed',
            'message' =>
                'Your feedback #' . $feedbackId .
                ' has been reviewed by the Committee Admin.'
        ]);

        $pdo->commit();

        $_SESSION['success_message'] =
            'Feedback marked as reviewed. The student has been notified.';


    } elseif ($action === 'archive_feedback') {

        $success = archiveClubFeedback(
            $pdo,
            $feedbackId,
            $clubId,
            $adminUserId
        );

        if (!$success) {

            committeeFeedbackError(
                'Unable to archive this feedback. It may already have been archived.',
                $clubId,
                $returnStatus,
                $returnSearch
            );
        }

        $_SESSION['success_message'] =
            'Feedback archived successfully.';


    } else {

        committeeFeedbackError(
            'Invalid feedback action.',
            $clubId,
            $returnStatus,
            $returnSearch
        );
    }


} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Committee Admin feedback processing error: ' .
        $e->getMessage()
    );

    committeeFeedbackError(
        'Something went wrong while processing the feedback.',
        $clubId,
        $returnStatus,
        $returnSearch
    );

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Committee Admin feedback error: ' .
        $e->getMessage()
    );

    committeeFeedbackError(
        'Something went wrong while processing the feedback.',
        $clubId,
        $returnStatus,
        $returnSearch
    );
}


/* =========================
   RETURN TO COMMITTEE ADMIN
========================= */

committeeFeedbackRedirect(
    $clubId,
    $returnStatus,
    $returnSearch
);

?>
