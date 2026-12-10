
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/functions.php';
require_once __DIR__ . '/../php/com_admin_funct.php';


/* =========================
   CHECK LOGIN
========================= */

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$userId = (string) $_SESSION['user_id'];


/* =========================
   SUCCESS AND ERROR MESSAGES
========================= */

$successMessage = $_SESSION['success_message'] ?? null;
$errorMessage = $_SESSION['error_message'] ?? null;

unset(
    $_SESSION['success_message'],
    $_SESSION['error_message']
);


/* =========================
   CSRF TOKEN
========================= */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


/* =========================
   GET ADMIN CLUBS
========================= */

$adminClubs = getAdminClubs($pdo, $userId);

$allowedClubIds = array_map(
    'intval',
    array_column($adminClubs, 'club_id')
);


/* =========================
   SELECT CLUB
========================= */

$selectedClubId = isset($_GET['id'])
    ? (int) $_GET['id']
    : 0;

if ($selectedClubId === 0 && !empty($allowedClubIds)) {
    $selectedClubId = $allowedClubIds[0];
}

if (!in_array($selectedClubId, $allowedClubIds, true)) {
    $selectedClubId = $allowedClubIds[0] ?? 0;
}


/* =========================
   CHECK CLUB PRESIDENT
========================= */

$isPresident = false;
$clubPositions = [];

if ($selectedClubId > 0) {

    $isPresident = isClubPresident(
        $pdo,
        $userId,
        $selectedClubId
    );

    $clubPositions = getClubPositions($pdo);
}


/* =========================
   MEMBER MANAGEMENT ACTIONS
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    $memberActions = [
        'update_member_mobile',
        'update_member_position',
        'update_member_admin',
        'remove_member'
    ];

    if (in_array($action, $memberActions, true)) {

        $postedClubId = (int) ($_POST['club_id'] ?? 0);
        $memberUserId = trim($_POST['member_user_id'] ?? '');
        $csrfToken = $_POST['csrf_token'] ?? '';

        if (
            empty($_SESSION['csrf_token']) ||
            !hash_equals($_SESSION['csrf_token'], $csrfToken)
        ) {

            $_SESSION['error_message'] =
                'Invalid request. Please try again.';

        } elseif (
            $postedClubId !== $selectedClubId ||
            !in_array($postedClubId, $allowedClubIds, true)
        ) {

            $_SESSION['error_message'] =
                'You do not have permission to manage this club.';

        } elseif ($memberUserId === '') {

            $_SESSION['error_message'] =
                'Invalid member information.';

        } else {

            try {

                $updated = false;

                switch ($action) {


                    /* =========================
                       UPDATE MOBILE NUMBER
                    ========================= */

                    case 'update_member_mobile':

                        $mobileNumber = trim(
                            $_POST['mobile_number'] ?? ''
                        );

                        if (
                            strlen($mobileNumber) > 30 ||
                            (
                                $mobileNumber !== '' &&
                                !preg_match(
                                    '/^[0-9+\-\s()]+$/',
                                    $mobileNumber
                                )
                            )
                        ) {

                            throw new InvalidArgumentException(
                                'Please enter a valid mobile number.'
                            );

                        }

                        $updated = updateClubMemberMobileNumber(
                            $pdo,
                            $userId,
                            $memberUserId,
                            $postedClubId,
                            $mobileNumber
                        );

                        if ($updated) {

                            $_SESSION['success_message'] =
                                'Member mobile number updated successfully.';

                        }

                        break;


                    /* =========================
                       UPDATE MEMBER POSITION
                       INCLUDING REGULAR MEMBER
                    ========================= */

                    case 'update_member_position':

                        if (!$isPresident) {
                            throw new RuntimeException(
                                'Only the Club President can change member positions.'
                            );
                        }

                        /*
                         * An empty position ID means
                         * the member is being changed
                         * to a Regular Member.
                         */

                        $rawPositionId = trim(
                            (string) ($_POST['position_id'] ?? '')
                        );

                        if ($rawPositionId === '') {

                            $positionId = null;

                        } else {

                            $validatedPositionId = filter_var(
                                $rawPositionId,
                                FILTER_VALIDATE_INT
                            );

                            if (
                                $validatedPositionId === false ||
                                $validatedPositionId <= 0
                            ) {
                                throw new InvalidArgumentException(
                                    'Please select a valid position.'
                                );
                            }

                            $positionId = (int) $validatedPositionId;
                        }


                        $updated = updateClubMemberPosition(
                            $pdo,
                            $userId,
                            $memberUserId,
                            $postedClubId,
                            $positionId
                        );

                        if ($updated) {

                            $_SESSION['success_message'] =
                                $positionId === null
                                    ? 'Member changed to Regular Member successfully.'
                                    : 'Member position updated successfully.';

                        }

                        break;


                    /* =========================
                       UPDATE COMMITTEE ADMIN
                    ========================= */

                    case 'update_member_admin':

                        if (!$isPresident) {
                            throw new RuntimeException(
                                'Only the Club President can manage Committee Admin access.'
                            );
                        }

                        $adminValue = $_POST['is_admin'] ?? '';

                        if (!in_array($adminValue, ['0', '1'], true)) {
                            throw new InvalidArgumentException(
                                'Invalid Committee Admin status.'
                            );
                        }

                        $newAdminStatus = ($adminValue === '1');

                        $updated = updateClubMemberAdminStatus(
                            $pdo,
                            $userId,
                            $memberUserId,
                            $postedClubId,
                            $newAdminStatus
                        );

                        if ($updated) {

                            $_SESSION['success_message'] =
                                $newAdminStatus
                                    ? 'Committee Admin access granted successfully.'
                                    : 'Committee Admin access revoked successfully.';

                        }

                        break;


                    /* =========================
                       REMOVE CLUB MEMBER
                    ========================= */

                    case 'remove_member':

                        if (!$isPresident) {
                            throw new RuntimeException(
                                'Only the Club President can remove club members.'
                            );
                        }

                        $updated = removeClubMember(
                            $pdo,
                            $userId,
                            $memberUserId,
                            $postedClubId
                        );

                        if ($updated) {

                            $_SESSION['success_message'] =
                                'Member has been removed from the club.';

                        }

                        break;

                }


                if (!$updated && empty($_SESSION['error_message'])) {

                    $_SESSION['error_message'] =
                        'Unable to complete the action. Please check the member record.';

                }

            } catch (InvalidArgumentException | RuntimeException $e) {

                $_SESSION['error_message'] = $e->getMessage();

            } catch (PDOException $e) {

                error_log(
                    'Committee member management error: ' . $e->getMessage()
                );

                $_SESSION['error_message'] =
                    'Something went wrong. Please try again.';

            } catch (Throwable $e) {

                error_log(
                    'Committee member management error: ' . $e->getMessage()
                );

                $_SESSION['error_message'] =
                    'Something went wrong. Please try again.';

            }

        }

        header('Location: com-admin.php?id=' . $selectedClubId);
        exit();
    }
}


/* =========================
   INITIALISE VARIABLES
========================= */

$clubName = '';
$admin = [];
$members = [];
$clubEvents = [];

$activeEvents = [];
$pastEvents = [];
$positions = [];

$feedbackItems = [];
$feedbackCounts = [
    'Pending' => 0,
    'Reviewed' => 0,
    'Archived' => 0
];

$feedbackStatus = trim(
    (string) ($_GET['feedback_status'] ?? 'Pending')
);

$allowedFeedbackStatuses = [
    'Pending',
    'Reviewed',
    'Archived'
];

if (!in_array($feedbackStatus, $allowedFeedbackStatuses, true)) {
    $feedbackStatus = 'Pending';
}

$feedbackSearch = trim(
    (string) ($_GET['feedback_search'] ?? '')
);


/* =========================
   GET CLUB INFORMATION
========================= */

if ($selectedClubId > 0) {

    $clubName = getClubName($pdo, $selectedClubId);

    $admin = getAdminDetails(
        $pdo,
        $userId,
        $selectedClubId
    );

    $members = getClubMembers(
        $pdo,
        $selectedClubId
    );


    // Get unique member positions for the filter.

    foreach ($members as $member) {

        $position = $member['position_name'] ?? 'Member';

        if (!in_array($position, $positions, true)) {
            $positions[] = $position;
        }
    }

    sort($positions);


    // Get all non-archived events belonging to this club.

    $clubEvents = getClubEvents(
        $pdo,
        $selectedClubId
    );


    // Separate active events from past and cancelled events.

    foreach ($clubEvents as $event) {

        $status = strtolower($event['event_status'] ?? '');

        if ($status === 'archived') {
            continue;
        }

        if (in_array($status, ['upcoming', 'ongoing'], true)) {

            $activeEvents[] = $event;

        } elseif (in_array($status, ['completed', 'cancelled'], true)) {

            $pastEvents[] = $event;

        }
    }


    // Get feedback counts for this club only.

    $feedbackCounts = getClubFeedbackCounts(
        $pdo,
        $selectedClubId
    );


    // Get feedback for the selected status and search.

    $feedbackItems = getClubFeedback(
        $pdo,
        $selectedClubId,
        $feedbackSearch,
        $feedbackStatus
    );

}


/* =========================
   SAFE HTML OUTPUT
========================= */

function e($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}


/* =========================
   MEMBER ADMIN STATUS
========================= */

function isClubMemberAdmin($value)
{
    return in_array(
        strtolower((string) $value),
        ['1', 't', 'true', 'yes'],
        true
    );
}


/* =========================
   CHECK FEEDBACK ATTACHMENT
========================= */

function committeeFeedbackAttachmentPath($filePath)
{
    $filePath = trim((string) $filePath);

    if ($filePath === '') {
        return false;
    }

    $normalisedPath = str_replace('\\', '/', $filePath);

    if (
        strpos($normalisedPath, 'uploads/feedback/') !== 0 ||
        strpos($normalisedPath, '..') !== false
    ) {
        return false;
    }

    $projectRoot = realpath(__DIR__ . '/..');

    $feedbackDirectory = realpath(
        __DIR__ . '/../uploads/feedback'
    );

    if (!$projectRoot || !$feedbackDirectory) {
        return false;
    }

    $fullPath = realpath(
        $projectRoot . '/' . $normalisedPath
    );

    if (!$fullPath || !is_file($fullPath)) {
        return false;
    }

    $basePath = rtrim($feedbackDirectory, DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR;

    if (strpos($fullPath, $basePath) !== 0) {
        return false;
    }

    return $fullPath;
}


/* =========================
   GET SAFE ATTACHMENT URL
========================= */

function committeeFeedbackAttachmentUrl($filePath)
{
    $normalisedPath = str_replace(
        '\\',
        '/',
        trim((string) $filePath)
    );

    $segments = explode('/', $normalisedPath);

    $encodedSegments = array_map(
        'rawurlencode',
        $segments
    );

    return '../' . implode('/', $encodedSegments);
}


/* =========================
   FORMAT FEEDBACK DATE
========================= */

function formatCommitteeFeedbackDate($date)
{
    if (empty($date)) {
        return 'Date unavailable';
    }

    $timestamp = strtotime($date);

    if ($timestamp === false) {
        return 'Date unavailable';
    }

    return date('d M Y, h:i A', $timestamp);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>ÜBuddy - Committee Admin</title>

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

    <?php pageIcons(); ?>

    <link rel="stylesheet" href="../css/base.css">
    <link rel="stylesheet" href="../css/shared.css">
    <link rel="stylesheet" href="../css/com-admin.css">

    <script src="../js/com-admin.js" defer></script>

</head>

<body>

<?php

pageHeader(
    $_SESSION['name'] ?? 'Student',
    $userId,
    $adminClubs
);

?>


<!-- =========================
     PAGE CONTENT
========================= -->

<main class="page-content">

    <div class="committee-admin-page">

        <?php backLink('homepage.php', 'Home'); ?>

        <h1 class="committee-admin-title">
            Committee Admin
        </h1>


        <?php if (empty($adminClubs)): ?>

            <p>You are not currently a committee admin of any club.</p>

        <?php else: ?>


            <h2 class="club-name">
                <?= e($clubName) ?>
            </h2>


            <!-- SUCCESS MESSAGE -->

            <?php if (!empty($successMessage)): ?>

                <div class="event-success" id="eventSuccess">

                    <span>
                        <?= e($successMessage) ?>
                    </span>

                    <button
                        type="button"
                        class="close-success"
                        onclick="document.getElementById('eventSuccess').remove()"
                        aria-label="Close success message"
                        title="Close"
                    >
                        &times;
                    </button>

                </div>

            <?php endif; ?>


            <!-- ERROR MESSAGE -->

            <?php if (!empty($errorMessage)): ?>

                <div class="event-error" id="eventError">

                    <span>
                        <?= e($errorMessage) ?>
                    </span>

                    <button
                        type="button"
                        class="close-success"
                        onclick="document.getElementById('eventError').remove()"
                        aria-label="Close error message"
                        title="Close"
                    >
                        &times;
                    </button>

                </div>

            <?php endif; ?>


            <!-- =========================
                 COMMITTEE CARD
            ========================== -->

            <section class="committee-card">

                <span class="material-symbols-outlined committee-icon">
                    diversity_3
                </span>

                <div class="committee-details">

                    <h3>
                        <?= e($admin['name'] ?? '') ?>
                    </h3>

                    <p class="p1">
                        <?= e($admin['user_id'] ?? '') ?>
                    </p>

                    <p class="p2">
                        <?= e($admin['faculty'] ?? '') ?>
                    </p>

                    <p class="p3">
                        <?= e($admin['position_name'] ?? 'Committee Admin') ?>
                    </p>

                </div>

            </section>


            <div class="committee-admin-layout">


                <!-- =========================
                     MAIN MEMBER LIST
                ========================== -->

                <section class="member-list">

                    <h2>Member List</h2>


                    <!-- SEARCH AND FILTERS -->

                    <div class="member-controls">

                        <input
                            type="text"
                            id="memberSearch"
                            placeholder="Search by name or registration number..."
                            aria-label="Search members"
                        >

                        <select
                            id="positionFilter"
                            aria-label="Filter by position"
                        >

                            <option value="all">All Positions</option>

                            <?php foreach ($positions as $position): ?>

                                <option value="<?= e(strtolower($position)) ?>">
                                    <?= e($position) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>


                        <select
                            id="adminFilter"
                            aria-label="Filter by admin status"
                        >

                            <option value="all">All Members</option>
                            <option value="admin">Admins Only</option>
                            <option value="non-admin">Non-admins Only</option>

                        </select>

                    </div>


                    <!-- MAIN MEMBER TABLE -->

                    <div class="table-wrap">

                        <table>

                            <thead>

                                <tr>
                                    <th>Name</th>
                                    <th>Student ID</th>
                                    <th>Position</th>
                                </tr>

                            </thead>


                            <tbody id="memberRows">

                                <?php if (!empty($members)): ?>

                                    <?php foreach ($members as $member): ?>

                                        <?php

                                        $position = $member['position_name'] ?? 'Member';

                                        $isAdmin = isClubMemberAdmin(
                                            $member['is_admin'] ?? ''
                                        );

                                        ?>

                                        <tr
                                            class="member-row"
                                            data-name="<?= e(strtolower($member['name'])) ?>"
                                            data-name-display="<?= e($member['name']) ?>"
                                            data-user-id="<?= e(strtolower($member['user_id'])) ?>"
                                            data-user-id-display="<?= e($member['user_id']) ?>"
                                            data-email="<?= e($member['email'] ?? '') ?>"
                                            data-faculty="<?= e($member['faculty'] ?? '') ?>"
                                            data-mobile-number="<?= e($member['mobile_number'] ?? '') ?>"
                                            data-position="<?= e(strtolower($position)) ?>"
                                            data-position-display="<?= e($position) ?>"
                                            data-position-id="<?= (int) ($member['position_id'] ?? 0) ?>"
                                            data-admin="<?= $isAdmin ? 'admin' : 'non-admin' ?>"
                                        >

                                            <td>
                                                <?= e($member['name']) ?>
                                            </td>

                                            <td>
                                                <?= e($member['user_id']) ?>
                                            </td>

                                            <td>
                                                <?= e($position) ?>
                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php else: ?>

                                    <tr>
                                        <td colspan="3">
                                            No members found.
                                        </td>
                                    </tr>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>


                    <!-- VIEW ALL MEMBERS BUTTON -->

                    <?php if (!empty($members)): ?>

                        <div class="view-all-members-wrapper">

                            <button
                                type="button"
                                id="viewAllMembersButton"
                                class="view-all-members-btn"
                                aria-expanded="false"
                                aria-controls="allMembersSection"
                            >
                                View All Members
                            </button>

                        </div>

                    <?php endif; ?>

                </section>


                <!-- =========================
                     RIGHT SIDE
                ========================== -->

                <aside class="admin-side">


                    <!-- VIEW CLUB DETAILS -->

                    <a
                        href="club.php?id=<?= (int) $selectedClubId ?>&from=com-admin&admin_club_id=<?= (int) $selectedClubId ?>"
                        class="side-btn"
                    >

                        <i class="fa-solid fa-eye"></i>
                        View Club Details

                    </a>


                    <!-- VIEW APPLICATIONS -->

                    <a
                        href="com-applications.php?club_id=<?= (int) $selectedClubId ?>"
                        class="side-btn"
                    >

                        View Applications

                    </a>


                    <!-- =========================
                         EVENTS
                    ========================== -->

                    <section class="upcoming-events">

                        <div class="events-header">

                            <h2>Events</h2>

                            <a
                                href="add-event.php?club_id=<?= (int) $selectedClubId ?>"
                                class="addbtn"
                                aria-label="Add event"
                                title="Add Event"
                            >
                                +
                            </a>

                        </div>


                        <!-- SHARED EVENT SEARCH -->

                        <div class="event-search">

                            <span class="material-symbols-outlined">
                                search
                            </span>

                            <input
                                type="text"
                                id="eventSearch"
                                placeholder="Search events by name..."
                                aria-label="Search all events"
                            >

                        </div>


                        <!-- ACTIVE EVENTS -->

                        <div class="event-section">

                            <h3 class="event-section-title">
                                Active Events
                            </h3>


                            <div
                                class="events-list event-scroll-list"
                                id="activeEventsList"
                            >

                                <?php if (!empty($activeEvents)): ?>

                                    <?php foreach ($activeEvents as $event): ?>

                                        <?php

                                        $startDate = date(
                                            'd M Y',
                                            strtotime($event['start_date'])
                                        );

                                        $endDate = date(
                                            'd M Y',
                                            strtotime($event['end_date'])
                                        );

                                        ?>

                                        <article
                                            class="event-details event-card"
                                            data-event-name="<?= e(strtolower($event['event_name'])) ?>"
                                        >

                                            <h3>
                                                <?= e($event['event_name']) ?>
                                            </h3>


                                            <p>

                                                <?= e(
                                                    $event['start_date'] === $event['end_date']
                                                        ? $startDate
                                                        : $startDate . ' - ' . $endDate
                                                ) ?>

                                                <br>

                                                <?= e(
                                                    $event['location'] ?? 'Location not specified'
                                                ) ?>

                                            </p>


                                            <?php if (!empty($event['description'])): ?>

                                                <p class="event-description">
                                                    <?= e($event['description']) ?>
                                                </p>

                                            <?php endif; ?>


                                            <span class="event-status <?= e($event['event_status']) ?>">
                                                <?= e(ucfirst($event['event_status'])) ?>
                                            </span>


                                            <div class="event-actions">

                                                <a
                                                    href="event_detail.php?id=<?= (int) $event['event_id'] ?>&from=com-admin&admin_club_id=<?= (int) $selectedClubId ?>"
                                                    class="view-eventbtn"
                                                >
                                                    View
                                                </a>


                                                <form
                                                    action="delete-event.php"
                                                    method="POST"
                                                    class="delete-event-form"
                                                >

                                                    <input
                                                        type="hidden"
                                                        name="event_id"
                                                        value="<?= (int) $event['event_id'] ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="csrf_token"
                                                        value="<?= e($_SESSION['csrf_token']) ?>"
                                                    >

                                                    <button
                                                        type="submit"
                                                        class="delete-eventbtn"
                                                    >
                                                        Delete
                                                    </button>

                                                </form>

                                            </div>

                                        </article>

                                    <?php endforeach; ?>

                                <?php else: ?>

                                    <p class="no-events">
                                        No upcoming or ongoing events.
                                    </p>

                                <?php endif; ?>

                            </div>

                        </div>


                        <!-- PAST AND CANCELLED EVENTS -->

                        <div class="event-section past-events-section">

                            <button
                                type="button"
                                class="past-events-toggle"
                                id="pastEventsToggle"
                                aria-expanded="false"
                                aria-controls="pastEventsContent"
                            >

                                <span>Past & Cancelled Events</span>

                                <span class="material-symbols-outlined dropdown-arrow">
                                    expand_more
                                </span>

                            </button>


                            <div
                                id="pastEventsContent"
                                class="past-events-content"
                                hidden
                            >

                                <div
                                    class="events-list event-scroll-list"
                                    id="pastEventsList"
                                >

                                    <?php if (!empty($pastEvents)): ?>

                                        <?php foreach ($pastEvents as $event): ?>

                                            <?php

                                            $startDate = date(
                                                'd M Y',
                                                strtotime($event['start_date'])
                                            );

                                            $endDate = date(
                                                'd M Y',
                                                strtotime($event['end_date'])
                                            );

                                            ?>

                                            <article
                                                class="event-details event-card"
                                                data-event-name="<?= e(strtolower($event['event_name'])) ?>"
                                            >

                                                <h3>
                                                    <?= e($event['event_name']) ?>
                                                </h3>


                                                <p>

                                                    <?= e(
                                                        $event['start_date'] === $event['end_date']
                                                            ? $startDate
                                                            : $startDate . ' - ' . $endDate
                                                    ) ?>

                                                    <br>

                                                    <?= e(
                                                        $event['location'] ?? 'Location not specified'
                                                    ) ?>

                                                </p>


                                                <?php if (!empty($event['description'])): ?>

                                                    <p class="event-description">
                                                        <?= e($event['description']) ?>
                                                    </p>

                                                <?php endif; ?>


                                                <span class="event-status <?= e($event['event_status']) ?>">
                                                    <?= e(ucfirst($event['event_status'])) ?>
                                                </span>


                                                <div class="event-actions">

                                                    <a
                                                        href="event_detail.php?id=<?= (int) $event['event_id'] ?>&from=com-admin&admin_club_id=<?= (int) $selectedClubId ?>"
                                                        class="view-eventbtn"
                                                    >
                                                        View
                                                    </a>


                                                    <form
                                                        action="delete-event.php"
                                                        method="POST"
                                                        class="delete-event-form"
                                                    >

                                                        <input
                                                            type="hidden"
                                                            name="event_id"
                                                            value="<?= (int) $event['event_id'] ?>"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="csrf_token"
                                                            value="<?= e($_SESSION['csrf_token']) ?>"
                                                        >

                                                        <button
                                                            type="submit"
                                                            class="delete-eventbtn"
                                                        >
                                                            Delete
                                                        </button>

                                                    </form>

                                                </div>

                                            </article>

                                        <?php endforeach; ?>

                                    <?php else: ?>

                                        <p class="no-events">
                                            No completed or cancelled events.
                                        </p>

                                    <?php endif; ?>

                                </div>

                            </div>

                        </div>


                        <!-- EVENT SEARCH RESULTS MESSAGE -->

                        <p
                            class="event-no-results"
                            id="eventNoResults"
                            hidden
                        >
                            No matching events found.
                        </p>

                    </section>

                </aside>

            </div>


            <!-- =========================
                 FULL MEMBER TABLE
            ========================== -->

            <?php if (!empty($members)): ?>

                <section
                    class="all-members-section"
                    id="allMembersSection"
                    hidden
                >

                    <div class="all-members-header">

                        <div>
                            <h2>All Club Members</h2>

                            <p>
                                Select a member to view their details.
                            </p>
                        </div>

                        <span class="member-count">
                            <?= count($members) ?>
                            <?= count($members) === 1 ? 'Member' : 'Members' ?>
                        </span>

                    </div>


                    <div class="all-members-table-wrap">

                        <table>

                            <thead>

                                <tr>
                                    <th>Name</th>
                                    <th>Student ID</th>
                                    <th>Position</th>
                                    <th>Admin Status</th>
                                    <th>Phone Number</th>
                                </tr>

                            </thead>


                            <tbody id="allMemberRows">

                                <?php foreach ($members as $member): ?>

                                    <?php

                                    $position = $member['position_name'] ?? 'Member';

                                    $isAdmin = isClubMemberAdmin(
                                        $member['is_admin'] ?? ''
                                    );

                                    ?>

                                    <tr
                                        class="all-member-row"
                                        tabindex="0"
                                        role="button"
                                        aria-label="View details for <?= e($member['name']) ?>"
                                        data-name="<?= e(strtolower($member['name'])) ?>"
                                        data-name-display="<?= e($member['name']) ?>"
                                        data-user-id="<?= e(strtolower($member['user_id'])) ?>"
                                        data-user-id-display="<?= e($member['user_id']) ?>"
                                        data-email="<?= e($member['email'] ?? '') ?>"
                                        data-faculty="<?= e($member['faculty'] ?? '') ?>"
                                        data-mobile-number="<?= e($member['mobile_number'] ?? '') ?>"
                                        data-position="<?= e(strtolower($position)) ?>"
                                        data-position-display="<?= e($position) ?>"
                                        data-position-id="<?= (int) ($member['position_id'] ?? 0) ?>"
                                        data-admin="<?= $isAdmin ? 'admin' : 'non-admin' ?>"
                                    >

                                        <td>
                                            <?= e($member['name']) ?>
                                        </td>

                                        <td>
                                            <?= e($member['user_id']) ?>
                                        </td>

                                        <td>
                                            <?= e($position) ?>
                                        </td>

                                        <td>

                                            <span class="member-admin-status <?= $isAdmin ? 'is-admin' : 'not-admin' ?>">
                                                <?= $isAdmin ? 'Admin' : 'Member' ?>
                                            </span>

                                        </td>

                                        <td>
                                            <?= e($member['mobile_number'] ?: 'Not provided') ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                </section>

            <?php endif; ?>


            <!-- =================================================
                 CLUB FEEDBACK
            ================================================== -->

            <section class="view-feedback" id="clubFeedback">

                <!-- SECTION HEADING -->

                <div class="section-heading">

                    <div>
                        <h2>Club Feedback</h2>

                        <p>
                            View and manage feedback submitted about
                            <?= e($clubName) ?>.
                        </p>
                    </div>

                    <span class="material-symbols-outlined section-icon">
                        forum
                    </span>

                </div>


                <!-- FEEDBACK STATUS TABS -->

                <nav
                    class="feedback-status-tabs"
                    aria-label="Feedback status"
                >

                    <?php foreach ($allowedFeedbackStatuses as $status): ?>

                        <?php

                        $tabParams = [
                            'id' => $selectedClubId,
                            'feedback_status' => $status
                        ];

                        if ($feedbackSearch !== '') {
                            $tabParams['feedback_search'] = $feedbackSearch;
                        }

                        $tabUrl = 'com-admin.php?' .
                            http_build_query($tabParams) .
                            '#clubFeedback';

                        ?>

                        <a
                            href="<?= e($tabUrl) ?>"
                            class="feedback-status-tab <?= $feedbackStatus === $status ? 'active' : '' ?>"
                            <?= $feedbackStatus === $status ? 'aria-current="page"' : '' ?>
                        >

                            <span class="feedback-tab-label">
                                <?= e($status) ?>
                            </span>

                            <span class="feedback-tab-count">
                                <?= (int) ($feedbackCounts[$status] ?? 0) ?>
                            </span>

                        </a>

                    <?php endforeach; ?>

                </nav>


                <!-- FEEDBACK SEARCH -->

                <form
                    action="com-admin.php"
                    method="GET"
                    class="feedback-search"
                >

                    <input
                        type="hidden"
                        name="id"
                        value="<?= (int) $selectedClubId ?>"
                    >

                    <input
                        type="hidden"
                        name="feedback_status"
                        value="<?= e($feedbackStatus) ?>"
                    >

                    <span class="material-symbols-outlined">
                        search
                    </span>

                    <input
                        type="text"
                        name="feedback_search"
                        value="<?= e($feedbackSearch) ?>"
                        placeholder="Search feedback..."
                        aria-label="Search club feedback"
                    >

                    <button type="submit">
                        Search
                    </button>

                    <?php if ($feedbackSearch !== ''): ?>

                        <a
                            href="com-admin.php?id=<?= (int) $selectedClubId ?>&feedback_status=<?= e(rawurlencode($feedbackStatus)) ?>#clubFeedback"
                            class="feedback-clear-search"
                        >
                            Clear
                        </a>

                    <?php endif; ?>

                </form>


                <!-- FEEDBACK LIST -->

                <div class="feedback-list">

                    <?php if (!empty($feedbackItems)): ?>

                        <?php foreach ($feedbackItems as $feedback): ?>

                            <?php

                            $attachments = getClubFeedbackAttachments(
                                $pdo,
                                (int) $feedback['feedback_id'],
                                $selectedClubId
                            );

                            $statusClass = strtolower(
                                (string) $feedback['feedback_status']
                            );

                            ?>

                            <article class="feedback-content">

                                <!-- FEEDBACK ID AND DATE -->

                                <div class="feedback-top">

                                    <h3>
                                        Feedback #<?= (int) $feedback['feedback_id'] ?>
                                    </h3>

                                    <p class="feedback-date">
                                        <?= e(
                                            formatCommitteeFeedbackDate(
                                                $feedback['feedback_date']
                                            )
                                        ) ?>
                                    </p>

                                </div>


                                <!-- FEEDBACK DETAILS -->

                                <div class="feedback-details">

                                    <strong class="feedback-title">
                                        <?= e(
                                            $feedback['feedback_title']
                                                ?: 'Untitled Feedback'
                                        ) ?>
                                    </strong>

                                    <p class="feedback-text">
                                        <?= nl2br(e($feedback['feedback_text'])) ?>
                                    </p>

                                    <p class="feedback-submitter">

                                        Submitted by:

                                        <?= e(
                                            $feedback['student_name']
                                                ?: $feedback['user_id']
                                        ) ?>

                                        (<?= e($feedback['user_id']) ?>)

                                    </p>

                                    <span class="feedback-status status-<?= e($statusClass) ?>">
                                        <?= e($feedback['feedback_status']) ?>
                                    </span>

                                </div>


                                <!-- FEEDBACK ATTACHMENTS -->

                                <?php if (!empty($attachments)): ?>

                                    <details class="feedback-attachment-toggle">

                                        <summary>

                                            <span class="attachment-summary-left">

                                                <span class="material-symbols-outlined attachment-main-icon">
                                                    attach_file
                                                </span>

                                                <span class="attachment-summary-text">

                                                    <strong>
                                                        Attachments
                                                    </strong>

                                                    <small>
                                                        <?= count($attachments) ?>
                                                        <?= count($attachments) === 1 ? 'file' : 'files' ?>
                                                    </small>

                                                </span>

                                            </span>

                                            <span class="material-symbols-outlined attachment-expand-icon">
                                                expand_more
                                            </span>

                                        </summary>


                                        <div class="feedback-attachment-list">

                                            <?php foreach ($attachments as $attachment): ?>

                                                <?php

                                                $attachmentExists =
                                                    committeeFeedbackAttachmentPath(
                                                        $attachment['file_path']
                                                    );

                                                $attachmentUrl =
                                                    committeeFeedbackAttachmentUrl(
                                                        $attachment['file_path']
                                                    );

                                                $fileType = strtolower(
                                                    trim((string) $attachment['file_type'])
                                                );

                                                $fileExtension = strtolower(
                                                    pathinfo(
                                                        $attachment['file_name'],
                                                        PATHINFO_EXTENSION
                                                    )
                                                );

                                                $isImage =
                                                    strpos($fileType, 'image/') === 0 ||
                                                    in_array(
                                                        $fileExtension,
                                                        ['jpg', 'jpeg', 'png', 'gif', 'webp'],
                                                        true
                                                    );

                                                $fileIcon = 'description';

                                                if ($fileExtension === 'pdf') {
                                                    $fileIcon = 'picture_as_pdf';
                                                } elseif (
                                                    in_array(
                                                        $fileExtension,
                                                        ['doc', 'docx'],
                                                        true
                                                    )
                                                ) {
                                                    $fileIcon = 'article';
                                                } elseif (
                                                    in_array(
                                                        $fileExtension,
                                                        ['xls', 'xlsx', 'csv'],
                                                        true
                                                    )
                                                ) {
                                                    $fileIcon = 'table_chart';
                                                } elseif (
                                                    in_array(
                                                        $fileExtension,
                                                        ['ppt', 'pptx'],
                                                        true
                                                    )
                                                ) {
                                                    $fileIcon = 'slideshow';
                                                }

                                                ?>

                                                <div class="feedback-attachment-item">

                                                    <?php if ($attachmentExists): ?>

                                                        <?php if ($isImage): ?>

                                                            <a
                                                                href="<?= e($attachmentUrl) ?>"
                                                                target="_blank"
                                                                rel="noopener noreferrer"
                                                                class="attachment-preview"
                                                                aria-label="Open image <?= e($attachment['file_name']) ?>"
                                                            >

                                                                <img
                                                                    src="<?= e($attachmentUrl) ?>"
                                                                    alt="<?= e($attachment['file_name']) ?>"
                                                                    loading="lazy"
                                                                >

                                                            </a>

                                                        <?php else: ?>

                                                            <span class="material-symbols-outlined attachment-file-icon">
                                                                <?= e($fileIcon) ?>
                                                            </span>

                                                        <?php endif; ?>


                                                        <div class="attachment-file-details">

                                                            <strong>
                                                                <?= e($attachment['file_name']) ?>
                                                            </strong>

                                                            <small>
                                                                <?= e(
                                                                    $attachment['file_type']
                                                                        ?: strtoupper($fileExtension)
                                                                ) ?>
                                                            </small>

                                                        </div>


                                                        <a
                                                            href="<?= e($attachmentUrl) ?>"
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            class="attachment-open-btn"
                                                            aria-label="Open attachment <?= e($attachment['file_name']) ?>"
                                                            title="Open attachment"
                                                        >

                                                            <span class="material-symbols-outlined">
                                                                open_in_new
                                                            </span>

                                                        </a>

                                                    <?php else: ?>

                                                        <?php if ($isImage): ?>

                                                            <div class="attachment-image-missing">

                                                                <span class="material-symbols-outlined">
                                                                    broken_image
                                                                </span>

                                                                <small>
                                                                    Unavailable
                                                                </small>

                                                            </div>

                                                        <?php else: ?>

                                                            <span class="material-symbols-outlined attachment-file-icon">
                                                                <?= e($fileIcon) ?>
                                                            </span>

                                                        <?php endif; ?>


                                                        <div class="attachment-file-details">

                                                            <strong>
                                                                <?= e($attachment['file_name']) ?>
                                                            </strong>

                                                            <small class="attachment-missing-message">
                                                                File is unavailable.
                                                            </small>

                                                        </div>


                                                        <span
                                                            class="attachment-open-btn attachment-open-disabled"
                                                            aria-label="File unavailable"
                                                            title="File unavailable"
                                                        >

                                                            <span class="material-symbols-outlined">
                                                                block
                                                            </span>

                                                        </span>

                                                    <?php endif; ?>

                                                </div>

                                            <?php endforeach; ?>

                                        </div>

                                    </details>

                                <?php endif; ?>


                                <!-- FEEDBACK ACTIONS -->

                                <?php if ($feedbackStatus !== 'Archived'): ?>

                                    <div class="feedback-actions">

                                        <?php if ($feedbackStatus === 'Pending'): ?>

                                            <form
                                                action="../php/com_admin_feedback_process.php"
                                                method="POST"
                                                class="feedback-action-form"
                                                data-confirm-action="review"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="action"
                                                    value="mark_feedback_reviewed"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="feedback_id"
                                                    value="<?= (int) $feedback['feedback_id'] ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="club_id"
                                                    value="<?= (int) $selectedClubId ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= e($_SESSION['csrf_token']) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="return_search"
                                                    value="<?= e($feedbackSearch) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="return_status"
                                                    value="<?= e($feedbackStatus) ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="reviewed-btn"
                                                >

                                                    <span class="material-symbols-outlined">
                                                        check_circle
                                                    </span>

                                                    Mark as Reviewed

                                                </button>

                                            </form>

                                        <?php endif; ?>


                                        <form
                                            action="../php/com_admin_feedback_process.php"
                                            method="POST"
                                            class="feedback-action-form"
                                            data-confirm-action="archive"
                                        >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="archive_feedback"
                                            >

                                            <input
                                                type="hidden"
                                                name="feedback_id"
                                                value="<?= (int) $feedback['feedback_id'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="club_id"
                                                value="<?= (int) $selectedClubId ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e($_SESSION['csrf_token']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="return_search"
                                                value="<?= e($feedbackSearch) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="return_status"
                                                value="<?= e($feedbackStatus) ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="archive-btn"
                                            >

                                                <span class="material-symbols-outlined">
                                                    archive
                                                </span>

                                                Archive

                                            </button>

                                        </form>

                                    </div>

                                <?php endif; ?>

                            </article>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <div class="no-feedback">

                            <?php if ($feedbackSearch !== ''): ?>

                                <span class="material-symbols-outlined">
                                    search_off
                                </span>

                                <p>
                                    No feedback matches your search.
                                </p>

                            <?php else: ?>

                                <span class="material-symbols-outlined">
                                    rate_review
                                </span>

                                <p>
                                    No <?= e(strtolower($feedbackStatus)) ?> feedback yet.
                                </p>

                            <?php endif; ?>

                        </div>

                    <?php endif; ?>

                </div>

            </section>


        <?php endif; ?>

    </div>

</main>


<?php if ($selectedClubId > 0 && !empty($adminClubs)): ?>


<!-- =========================
     MEMBER DETAILS MODAL
========================= -->

<div
    class="member-modal"
    id="memberModal"
    data-current-user-id="<?= e($userId) ?>"
    hidden
>

    <div
        class="member-modal-content"
        role="dialog"
        aria-modal="true"
        aria-labelledby="memberModalTitle"
    >

        <button
            type="button"
            class="member-modal-close"
            id="closeMemberModal"
            aria-label="Close"
        >
            &times;
        </button>


        <h2 id="memberModalTitle">
            Member Details
        </h2>


        <div class="member-detail-list">

            <div class="member-detail-item">
                <span>Name</span>
                <p id="detailName">-</p>
            </div>

            <div class="member-detail-item">
                <span>Student ID</span>
                <p id="detailUserId">-</p>
            </div>

            <div class="member-detail-item">
                <span>Email</span>
                <p id="detailEmail">-</p>
            </div>

            <div class="member-detail-item">
                <span>Faculty</span>
                <p id="detailFaculty">-</p>
            </div>

            <div class="member-detail-item">
                <span>Position</span>
                <p id="detailPosition">-</p>
            </div>

            <div class="member-detail-item">
                <span>Admin Status</span>
                <p id="detailAdmin">-</p>
            </div>

        </div>


        <!-- =========================
             MOBILE NUMBER EDIT
        ========================== -->

        <form
            action="com-admin.php?id=<?= (int) $selectedClubId ?>"
            method="POST"
            id="memberMobileForm"
        >

            <input
                type="hidden"
                name="action"
                value="update_member_mobile"
            >

            <input
                type="hidden"
                name="club_id"
                value="<?= (int) $selectedClubId ?>"
            >

            <input
                type="hidden"
                name="member_user_id"
                id="detailMemberUserId"
            >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_token']) ?>"
            >


            <div class="member-mobile-field">

                <label for="detailMobile">
                    Mobile Number
                </label>

                <input
                    type="tel"
                    name="mobile_number"
                    id="detailMobile"
                    maxlength="30"
                    placeholder="Enter mobile number"
                    disabled
                >

                <p class="member-mobile-note">
                    Leave empty if the member does not have a mobile number.
                </p>

            </div>


            <div class="member-modal-actions">

                <button
                    type="button"
                    id="editMemberButton"
                    class="member-edit-btn"
                >
                    Edit Member
                </button>

                <button
                    type="submit"
                    id="saveMemberButton"
                    class="member-save-btn"
                    hidden
                >
                    Save Changes
                </button>

                <button
                    type="button"
                    id="cancelMemberEdit"
                    class="member-cancel-btn"
                    hidden
                >
                    Cancel
                </button>

            </div>

        </form>


        <?php if ($isPresident): ?>

            <div class="president-member-controls" id="presidentMemberControls">

                <div class="president-controls-heading">
                    <h3>Manage Member</h3>
                    <p>These actions are available to the Club President only.</p>
                </div>


                <!-- =========================
                     CHANGE POSITION
                ========================== -->

                <form
                    action="com-admin.php?id=<?= (int) $selectedClubId ?>"
                    method="POST"
                    id="memberPositionForm"
                    class="president-member-form"
                >

                    <input
                        type="hidden"
                        name="action"
                        value="update_member_position"
                    >

                    <input
                        type="hidden"
                        name="club_id"
                        value="<?= (int) $selectedClubId ?>"
                    >

                    <input
                        type="hidden"
                        name="member_user_id"
                        class="presidentMemberUserId"
                    >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_token']) ?>"
                    >

                    <label for="memberPositionSelect">
                        Change Position
                    </label>

                    <select
                        name="position_id"
                        id="memberPositionSelect"
                    >

                        <option value="">
                            Regular Member
                        </option>

                        <?php foreach ($clubPositions as $clubPosition): ?>

                            <option value="<?= (int) $clubPosition['position_id'] ?>">
                                <?= e($clubPosition['position_name']) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <button type="submit" class="member-save-btn">
                        Update Position
                    </button>

                </form>


                <!-- =========================
                     COMMITTEE ADMIN STATUS
                ========================== -->

                <form
                    action="com-admin.php?id=<?= (int) $selectedClubId ?>"
                    method="POST"
                    id="memberAdminForm"
                    class="president-member-form"
                >

                    <input
                        type="hidden"
                        name="action"
                        value="update_member_admin"
                    >

                    <input
                        type="hidden"
                        name="club_id"
                        value="<?= (int) $selectedClubId ?>"
                    >

                    <input
                        type="hidden"
                        name="member_user_id"
                        class="presidentMemberUserId"
                    >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_token']) ?>"
                    >

                    <label for="memberAdminSelect">
                        Committee Admin Access
                    </label>

                    <select
                        name="is_admin"
                        id="memberAdminSelect"
                        required
                    >

                        <option value="0">
                            Not a Committee Admin
                        </option>

                        <option value="1">
                            Committee Admin
                        </option>

                    </select>

                    <button type="submit" class="member-save-btn">
                        Update Admin Access
                    </button>

                </form>


                <!-- =========================
                     REMOVE MEMBER
                ========================== -->

                <form
                    action="com-admin.php?id=<?= (int) $selectedClubId ?>"
                    method="POST"
                    id="removeMemberForm"
                    class="president-member-form remove-member-form"
                >

                    <input
                        type="hidden"
                        name="action"
                        value="remove_member"
                    >

                    <input
                        type="hidden"
                        name="club_id"
                        value="<?= (int) $selectedClubId ?>"
                    >

                    <input
                        type="hidden"
                        name="member_user_id"
                        class="presidentMemberUserId"
                    >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_token']) ?>"
                    >

                    <button
                        type="submit"
                        class="remove-member-btn"
                    >
                        Remove Member
                    </button>

                    <p class="remove-member-note">
                        The member will be marked as Disenrolled. Their university account and membership record will remain in the system.
                    </p>

                </form>

            </div>

        <?php endif; ?>

    </div>

</div>

<?php endif; ?>


<!-- =========================
     DELETE CONFIRMATION MODAL
========================= -->

<div class="delete-modal" id="deleteModal" hidden>

    <div class="delete-modal-content">

        <h2>Delete Event?</h2>

        <p>
            Are you sure you want to delete this event?
        </p>

        <div class="delete-modal-actions">

            <button
                type="button"
                class="cancel-delete"
                id="cancelDelete"
            >
                Cancel
            </button>

            <button
                type="button"
                class="confirm-delete"
                id="confirmDelete"
            >
                Delete
            </button>

        </div>

    </div>

</div>


<!-- =========================
     FEEDBACK CONFIRMATION MODAL
========================= -->

<div
    class="confirmation-modal"
    id="feedbackConfirmModal"
    hidden
>

    <div class="confirmation-modal-backdrop" data-confirm-cancel></div>

    <div
        class="confirmation-modal-content"
        role="dialog"
        aria-modal="true"
        aria-labelledby="feedbackConfirmTitle"
    >

        <div
            class="confirmation-modal-icon"
            id="feedbackConfirmIcon"
        >

            <span class="material-symbols-outlined">
                rate_review
            </span>

        </div>

        <h2 id="feedbackConfirmTitle">
            Confirm Action
        </h2>

        <p id="feedbackConfirmMessage">
            Are you sure you want to continue?
        </p>

        <div class="confirmation-modal-actions">

            <button
                type="button"
                class="confirmation-cancel-btn"
                data-confirm-cancel
            >
                Cancel
            </button>

            <button
                type="button"
                class="confirmation-submit-btn"
                id="feedbackConfirmSubmit"
            >
                Confirm
            </button>

        </div>

    </div>

</div>


<?php pageFooter(); ?>

</body>
</html>
