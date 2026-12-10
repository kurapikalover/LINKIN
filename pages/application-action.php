
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* ========================================
   INCLUDE REQUIRED FILES
======================================== */

require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/com_application_funct.php';


/* ========================================
   REDIRECT HELPER
======================================== */

function redirectToApplications($clubId = null)
{
    $url = 'com-application.php';

    if ($clubId !== null && $clubId > 0) {
        $url .= '?club_id=' . (int) $clubId;
    }

    header('Location: ' . $url);
    exit;
}


/* ========================================
   CHECK LOGIN
======================================== */

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = $_SESSION['user_id'];


/* ========================================
   ONLY ALLOW POST REQUESTS
======================================== */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['application_message'] = [
        'type' => 'error',
        'message' => 'Invalid request method.'
    ];

    redirectToApplications();
}


/* ========================================
   GET POST DATA
======================================== */

$clubId = filter_input(INPUT_POST, 'club_id', FILTER_VALIDATE_INT);
$applicationId = filter_input(INPUT_POST, 'application_id', FILTER_VALIDATE_INT);
$positionId = filter_input(INPUT_POST, 'position_id', FILTER_VALIDATE_INT);

$action = $_POST['action'] ?? '';
$csrfToken = $_POST['csrf_token'] ?? '';


/* ========================================
   VALIDATE CSRF TOKEN
======================================== */

if (
    empty($_SESSION['csrf_token']) ||
    !is_string($csrfToken) ||
    !hash_equals($_SESSION['csrf_token'], $csrfToken)
) {
    $_SESSION['application_message'] = [
        'type' => 'error',
        'message' => 'Your session has expired or the request is invalid. Please try again.'
    ];

    redirectToApplications($clubId);
}


/* ========================================
   VALIDATE REQUIRED DATA
======================================== */

if (
    !$clubId ||
    !$applicationId ||
    !is_string($action)
) {
    $_SESSION['application_message'] = [
        'type' => 'error',
        'message' => 'Missing or invalid application information.'
    ];

    redirectToApplications($clubId);
}


/* ========================================
   CHECK CLUB ADMIN PERMISSION
======================================== */

if (!comAppIsClubAdmin($pdo, $userId, $clubId)) {
    $_SESSION['application_message'] = [
        'type' => 'error',
        'message' => 'You do not have permission to manage applications for this club.'
    ];

    redirectToApplications();
}


/* ========================================
   PROCESS APPLICATION ACTION
======================================== */

try {

    switch ($action) {

        /* --------------------------------
           ACCEPT NORMAL MEMBER
        -------------------------------- */

        case 'accept':

            $result = comAppAcceptMemberApplication(
                $pdo,
                $userId,
                $clubId,
                $applicationId
            );

            break;


        /* --------------------------------
           SEND COMMITTEE APPLICATION
           FOR INTERVIEW
        -------------------------------- */

        case 'interview':

            $result = comAppCreateInterview(
                $pdo,
                $userId,
                $clubId,
                $applicationId
            );

            break;


        /* --------------------------------
           REJECT APPLICATION
        -------------------------------- */

        case 'reject':

            $result = comAppRejectApplication(
                $pdo,
                $userId,
                $clubId,
                $applicationId
            );

            break;


        /* --------------------------------
           FINAL ACCEPTANCE
        -------------------------------- */

        case 'final-accept':

            if ($positionId === false || $positionId === null || $positionId < 0) {
                throw new Exception('Invalid position selected.');
            }

            // Position ID 0 means accept as a normal member.
            if ($positionId === 0) {

                $result = comAppAcceptAsNormalMember(
                    $pdo,
                    $userId,
                    $clubId,
                    $applicationId
                );

            } else {

                $result = comAppAcceptCommitteeApplication(
                    $pdo,
                    $userId,
                    $clubId,
                    $applicationId,
                    $positionId
                );

            }

            break;


        /* --------------------------------
           INVALID ACTION
        -------------------------------- */

        default:

            throw new Exception('Unknown application action.');

    }


    /* ========================================
       STORE RESULT MESSAGE
    ======================================== */

    if (!isset($result) || !is_array($result)) {
        throw new Exception('Unable to process the application.');
    }

    $_SESSION['application_message'] = [
        'type' => !empty($result['success']) ? 'success' : 'error',
        'message' => $result['message'] ?? 'The request could not be completed.'
    ];

} catch (Throwable $e) {

    $_SESSION['application_message'] = [
        'type' => 'error',
        'message' => $e->getMessage()
    ];

}


/* ========================================
   RETURN TO APPLICATION PAGE
======================================== */

redirectToApplications($clubId);

