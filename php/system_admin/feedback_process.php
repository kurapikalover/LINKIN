
<?php

require_once __DIR__ . '/process_helper.php';

$action = $_POST['action'] ?? '';

$feedbackId = filter_input(
    INPUT_POST,
    'feedback_id',
    FILTER_VALIDATE_INT
);

$returnSearch = trim($_POST['return_search'] ?? '');
$returnStatus = trim($_POST['return_status'] ?? 'Pending');

$allowedStatuses = [
    'Pending',
    'Reviewed',
    'Archived'
];

if (!in_array($returnStatus, $allowedStatuses, true)) {
    $returnStatus = 'Pending';
}

$redirectParams = [
    'status' => $returnStatus
];

if ($returnSearch !== '') {
    $redirectParams['search'] = $returnSearch;
}

if (!$feedbackId || $feedbackId < 1) {

    systemAdminProcessError(
        'Invalid feedback selected.',
        $redirectParams
    );
}

try {

    if ($action === 'mark_feedback_reviewed') {

        $pdo->beginTransaction();

        // Mark feedback as reviewed.

        $success = markSystemFeedbackReviewed(
            $pdo,
            $feedbackId
        );

        if (!$success) {

            $pdo->rollBack();

            systemAdminProcessError(
                'Unable to update feedback. It may already have been reviewed or archived.',
                $redirectParams
            );
        }

        // Retrieve the original student who submitted the feedback.

        $stmt = $pdo->prepare("
            SELECT user_id
            FROM public.feedback
            WHERE feedback_id = :feedback_id
            LIMIT 1
        ");

        $stmt->execute([
            'feedback_id' => $feedbackId
        ]);

        $studentId = $stmt->fetchColumn();

        if (!$studentId) {

            $pdo->rollBack();

            systemAdminProcessError(
                'Unable to identify the student who submitted this feedback.',
                $redirectParams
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
            'message' => 'Your feedback #' . $feedbackId . ' has been reviewed by the System Admin.'
        ]);

        $pdo->commit();

        $_SESSION['system_admin_success'] =
            'Feedback marked as reviewed. The student has been notified.';

    } elseif ($action === 'archive_feedback') {

        $success = archiveSystemFeedback(
            $pdo,
            $feedbackId
        );

        if (!$success) {

            systemAdminProcessError(
                'Unable to archive feedback. It may already be archived.',
                $redirectParams
            );
        }

        $_SESSION['system_admin_success'] =
            'Feedback archived successfully.';

    } else {

        systemAdminProcessError(
            'Invalid feedback action.',
            $redirectParams
        );
    }

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Feedback processing error: ' . $e->getMessage()
    );

    systemAdminProcessError(
        'Something went wrong while processing the feedback.',
        $redirectParams
    );
}

systemAdminProcessRedirect($redirectParams);
