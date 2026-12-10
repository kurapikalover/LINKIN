
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/functions.php';
require_once __DIR__ . '/../php/com_admin_funct.php';
require_once __DIR__ . '/../php/com_application_funct.php';


// ========================================
// CHECK LOGIN
// ========================================

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$userId = $_SESSION['user_id'];


// ========================================
// CSRF TOKEN
// ========================================

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


// ========================================
// GET ADMIN CLUBS
// ========================================

$adminClubs = getAdminClubs($pdo, $userId);

$allowedClubIds = array_map(
    'intval',
    array_column($adminClubs, 'club_id')
);


// ========================================
// SELECT CLUB
// ========================================

$selectedClubId = isset($_GET['club_id'])
    ? (int) $_GET['club_id']
    : (isset($_GET['id']) ? (int) $_GET['id'] : 0);

// Select the first administered club by default.
if ($selectedClubId === 0 && !empty($allowedClubIds)) {
    $selectedClubId = $allowedClubIds[0];
}

// Check whether the user administers this club.
if (!in_array($selectedClubId, $allowedClubIds, true)) {
    $selectedClubId = $allowedClubIds[0] ?? 0;
}


// ========================================
// SAFE HTML OUTPUT
// ========================================

function comApplicationsE($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}


// ========================================
// GET APPLICATION POSITIONS
// ========================================

function getApplicationPositions($pdo, $applicationId, $clubId)
{
    $sql = "
        SELECT
            ap.position_id,
            ap.preference_order,
            ap.interview_status,
            p.position_name,
            COALESCE(p.interview_required, FALSE) AS interview_required
        FROM application_position ap
        JOIN position p
            ON ap.position_id = p.position_id
        WHERE ap.application_id = :application_id
          AND p.club_id = :club_id
        ORDER BY
            ap.preference_order ASC NULLS LAST,
            ap.position_id ASC
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':application_id' => $applicationId,
        ':club_id' => $clubId
    ]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


// ========================================
// GET INTERVIEW INTERVIEWERS
// ========================================

function getInterviewInterviewers($pdo, $interviewId)
{
    $sql = "
        SELECT
            u.user_id,
            u.name
        FROM interview_interviewer ii
        JOIN users u
            ON ii.user_id = u.user_id
        WHERE ii.interview_id = :interview_id
        ORDER BY u.name ASC
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':interview_id' => $interviewId
    ]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


// ========================================
// GET POSITION RANK LABEL
// ========================================

function getApplicationRankLabel($rank)
{
    switch ((int) $rank) {
        case 1:
            return '1st';

        case 2:
            return '2nd';

        case 3:
            return '3rd';

        default:
            return (int) $rank . 'th';
    }
}


// ========================================
// HANDLE APPLICATION ACTIONS
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $selectedClubId > 0) {

    try {

        // Check CSRF token.
        if (
            !isset($_POST['csrf_token']) ||
            !hash_equals(
                $_SESSION['csrf_token'],
                $_POST['csrf_token']
            )
        ) {
            throw new Exception(
                'Invalid request. Please refresh the page and try again.'
            );
        }

        // Check Committee Admin access.
        if (!comAppIsClubAdmin($pdo, $userId, $selectedClubId)) {
            throw new Exception(
                'You do not have permission to manage this club.'
            );
        }

        $applicationId = (int) ($_POST['application_id'] ?? 0);
        $action = $_POST['action'] ?? '';

        if ($applicationId <= 0) {
            throw new Exception('Invalid application.');
        }


        // ========================================
        // PROCESS ACTION
        // ========================================

        switch ($action) {

            case 'reject':

                $result = comAppRejectApplication(
                    $pdo,
                    $userId,
                    $selectedClubId,
                    $applicationId
                );

                break;


            case 'accept_member':

                $result = comAppAcceptMemberApplication(
                    $pdo,
                    $userId,
                    $selectedClubId,
                    $applicationId
                );

                break;


            case 'send_interview':

                $result = comAppCreateInterview(
                    $pdo,
                    $userId,
                    $selectedClubId,
                    $applicationId
                );

                break;


            case 'accept_committee':

                $positionId = (int) ($_POST['position_id'] ?? 0);

                if ($positionId <= 0) {
                    throw new Exception(
                        'Please select a committee position.'
                    );
                }

                $result = comAppAcceptCommitteeApplication(
                    $pdo,
                    $userId,
                    $selectedClubId,
                    $applicationId,
                    $positionId
                );

                break;


            case 'accept_as_member':

                $result = comAppAcceptAsNormalMember(
                    $pdo,
                    $userId,
                    $selectedClubId,
                    $applicationId
                );

                break;


            default:

                throw new Exception('Invalid application action.');
        }


        // ========================================
        // SAVE RESULT MESSAGE
        // ========================================

        if (!empty($result['success'])) {

            $_SESSION['application_success'] = $result['message'];

        } else {

            $_SESSION['application_error'] = $result['message'];
        }

    } catch (Throwable $e) {

        $_SESSION['application_error'] = $e->getMessage();
    }


    // Prevent form resubmission.
    header(
        "Location: com-applications.php?club_id=" . $selectedClubId
    );

    exit();
}


// ========================================
// INITIALISE PAGE VARIABLES
// ========================================

$clubName = '';

$applications = [];
$interviews = [];

$successMessage = $_SESSION['application_success'] ?? null;
$errorMessage = $_SESSION['application_error'] ?? null;

unset(
    $_SESSION['application_success'],
    $_SESSION['application_error']
);


// ========================================
// GET CLUB APPLICATIONS AND INTERVIEWS
// ========================================

if ($selectedClubId > 0) {

    $clubName = getClubName($pdo, $selectedClubId);


    // ========================================
    // PENDING APPLICATIONS
    // Applications without an interview record
    // ========================================

    $sql = "
        SELECT
            a.application_id,
            a.user_id,
            a.club_id,
            a.apply_date,
            a.application_type,
            a.application_status,
            a.mobile_number,
            u.name,
            u.faculty
        FROM application a
        JOIN users u
            ON a.user_id = u.user_id
        WHERE a.club_id = :club_id
          AND a.application_status = 'Pending'
          AND NOT EXISTS (
              SELECT 1
              FROM interview i
              WHERE i.application_id = a.application_id
          )
        ORDER BY a.apply_date DESC
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':club_id' => $selectedClubId
    ]);

    $applications = $stmt->fetchAll(PDO::FETCH_ASSOC);


    // ========================================
    // INTERVIEW APPLICATIONS
    // ========================================

    $sql = "
        SELECT
            i.interview_id,
            i.application_id,
            i.interview_date,
            i.interview_time,
            i.interview_location,
            i.interview_status,
            i.created_at,

            a.user_id,
            a.application_type,
            a.application_status,

            u.name,
            u.faculty

        FROM interview i

        JOIN application a
            ON i.application_id = a.application_id

        JOIN users u
            ON a.user_id = u.user_id

        WHERE a.club_id = :club_id
          AND a.application_status = 'Pending'
          AND i.interview_status <> 'Cancelled'

        ORDER BY i.created_at DESC
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':club_id' => $selectedClubId
    ]);

    $interviews = $stmt->fetchAll(PDO::FETCH_ASSOC);
}


// ========================================
// PAGE HEADER
// ========================================

pageHeader(
    $_SESSION['name'] ?? 'Student',
    $userId,
    $adminClubs
);

?>

<?php pageIcons(); ?>

<link rel="stylesheet" href="../css/base.css">
<link rel="stylesheet" href="../css/shared.css">
<link rel="stylesheet" href="../css/com-application.css">

<main class="page-content">

    <div class="view-application-page">

        <?php
        backLink(
            'com-admin.php?id=' . (int) $selectedClubId,
            'Committee Admin'
        );
        ?>

        <h1 class="committee-admin-title">
            View Applications
        </h1>


        <?php if (empty($adminClubs)): ?>

            <p>
                You are not currently a committee admin of any club.
            </p>

        <?php else: ?>


            <!-- ========================================
                 CLUB NAME AND REGISTRATION SETTINGS
            ========================================= -->

            <div class="applications-header">

                <h2 class="club-name">
                    <?= comApplicationsE($clubName) ?>
                </h2>

                <a
                    href="com-registration-settings.php?club_id=<?= (int) $selectedClubId ?>"
                    class="edit-registration-btn"
                >
                    Edit Registration Form
                </a>

            </div>


            <!-- SUCCESS MESSAGE -->

            <?php if (!empty($successMessage)): ?>

                <div class="application-message success-message">
                    <?= comApplicationsE($successMessage) ?>
                </div>

            <?php endif; ?>


            <!-- ERROR MESSAGE -->

            <?php if (!empty($errorMessage)): ?>

                <div class="application-message error-message">
                    <?= comApplicationsE($errorMessage) ?>
                </div>

            <?php endif; ?>


            <!-- ========================================
                 VIEW APPLICATIONS
            ========================================= -->

            <div class="view-application-layout">


                <!-- SEARCH AND FILTERS -->

                <div class="search-bar">

                    <div class="search-input">

                        <span class="material-symbols-outlined search-icon">
                            search
                        </span>

                        <input
                            type="text"
                            id="applicationSearch"
                            placeholder="Search"
                            aria-label="Search applications"
                        >

                    </div>


                    <button
                        type="button"
                        class="filter-btn material-symbols-outlined"
                        id="applicationFilterToggle"
                        aria-label="Show application filters"
                        aria-expanded="false"
                        aria-controls="applicationFilterPanel"
                    >
                        filter_alt
                    </button>

                </div>


                <!-- FILTER PANEL -->

                <div
                    class="application-filter-panel"
                    id="applicationFilterPanel"
                    hidden
                >

                    <select
                        id="applicationTypeFilter"
                        aria-label="Filter application type"
                    >

                        <option value="all">
                            All Applications
                        </option>

                        <option value="member">
                            Member
                        </option>

                        <option value="committee">
                            Committee
                        </option>

                    </select>

                </div>


                <!-- APPLICATION LIST -->

                <div id="applicationList">

                    <?php if (!empty($applications)): ?>

                        <?php foreach ($applications as $application): ?>

                            <?php

                            $applicationId = (int) $application['application_id'];

                            $isCommittee =
                                $application['application_type'] === 'Committee';

                            $positions = $isCommittee
                                ? getApplicationPositions(
                                    $pdo,
                                    $applicationId,
                                    $selectedClubId
                                )
                                : [];

                            $requiresInterview = false;

                            foreach ($positions as $position) {

                                $required = in_array(
                                    strtolower(
                                        (string) $position['interview_required']
                                    ),
                                    ['1', 't', 'true', 'yes'],
                                    true
                                );

                                if ($required) {
                                    $requiresInterview = true;
                                    break;
                                }
                            }

                            ?>

                            <section
                                class="info-application application-card"
                                data-name="<?= comApplicationsE(strtolower($application['name'])) ?>"
                                data-user-id="<?= comApplicationsE(strtolower($application['user_id'])) ?>"
                                data-type="<?= $isCommittee ? 'committee' : 'member' ?>"
                            >


                                <!-- APPLICANT NAME AND DATE -->

                                <div class="inline-row">

                                    <h2>
                                        <?= comApplicationsE($application['name']) ?>
                                    </h2>

                                    <span class="apply-time">

                                        <?= !empty($application['apply_date'])
                                            ? date(
                                                'd/m/Y',
                                                strtotime($application['apply_date'])
                                            )
                                            : ''
                                        ?>

                                    </span>

                                </div>


                                <div class="student-detail">

                                    <!-- STUDENT ID -->

                                    <p class="p1">
                                        <?= comApplicationsE($application['user_id']) ?>
                                    </p>


                                    <!-- FACULTY -->

                                    <p class="p2">
                                        <?= comApplicationsE(
                                            $application['faculty'] ?? 'Faculty not specified'
                                        ) ?>
                                    </p>


                                    <!-- MOBILE NUMBER -->

                                    <?php if (!empty($application['mobile_number'])): ?>

                                        <p class="p2">
                                            <?= comApplicationsE($application['mobile_number']) ?>
                                        </p>

                                    <?php endif; ?>


                                    <div class="membership-type">

                                        <!-- APPLICATION TYPE AND POSITIONS -->

                                        <div class="type-info">

                                            <p class="p3">
                                                <?= $isCommittee ? 'Committee' : 'Member' ?>
                                            </p>


                                            <?php if ($isCommittee): ?>

                                                <?php if (!empty($positions)): ?>

                                                    <table class="rank-table">

                                                        <tbody>

                                                            <?php foreach ($positions as $position): ?>

                                                                <tr>

                                                                    <td>
                                                                        <?= comApplicationsE(
                                                                            getApplicationRankLabel(
                                                                                $position['preference_order']
                                                                            )
                                                                        ) ?>
                                                                    </td>

                                                                    <td>
                                                                        <?= comApplicationsE(
                                                                            $position['position_name']
                                                                        ) ?>
                                                                    </td>

                                                                </tr>

                                                            <?php endforeach; ?>

                                                        </tbody>

                                                    </table>

                                                <?php else: ?>

                                                    <p>
                                                        No committee positions found.
                                                    </p>

                                                <?php endif; ?>

                                            <?php endif; ?>

                                        </div>


                                        <!-- APPLICATION ACTION BUTTONS -->

                                        <div class="action-btns">


                                            <?php if (!$isCommittee): ?>

                                                <!-- ACCEPT MEMBER -->

                                                <form
                                                    method="POST"
                                                    class="inline-action-form"
                                                >

                                                    <input
                                                        type="hidden"
                                                        name="csrf_token"
                                                        value="<?= comApplicationsE($_SESSION['csrf_token']) ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="application_id"
                                                        value="<?= $applicationId ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="action"
                                                        value="accept_member"
                                                    >

                                                    <button
                                                        type="submit"
                                                        class="accept-btn"
                                                    >
                                                        Accept
                                                    </button>

                                                </form>


                                            <?php elseif ($requiresInterview): ?>

                                                <!-- SEND FOR INTERVIEW -->

                                                <form
                                                    method="POST"
                                                    class="inline-action-form"
                                                >

                                                    <input
                                                        type="hidden"
                                                        name="csrf_token"
                                                        value="<?= comApplicationsE($_SESSION['csrf_token']) ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="application_id"
                                                        value="<?= $applicationId ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="action"
                                                        value="send_interview"
                                                    >

                                                    <button
                                                        type="submit"
                                                        class="acceptinterview-btn"
                                                    >
                                                        Accept for Interview
                                                    </button>

                                                </form>


                                            <?php elseif (!empty($positions)): ?>

                                                <!-- DIRECT COMMITTEE ACCEPTANCE -->

                                                <form
                                                    method="POST"
                                                    class="inline-action-form direct-accept-form"
                                                >

                                                    <input
                                                        type="hidden"
                                                        name="csrf_token"
                                                        value="<?= comApplicationsE($_SESSION['csrf_token']) ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="application_id"
                                                        value="<?= $applicationId ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="action"
                                                        value="accept_committee"
                                                    >

                                                    <select
                                                        name="position_id"
                                                        class="select-position"
                                                        required
                                                        aria-label="Select committee position"
                                                    >

                                                        <option value="">
                                                            Select Position
                                                        </option>

                                                        <?php foreach ($positions as $position): ?>

                                                            <option value="<?= (int) $position['position_id'] ?>">

                                                                <?= comApplicationsE(
                                                                    $position['position_name']
                                                                ) ?>

                                                            </option>

                                                        <?php endforeach; ?>

                                                    </select>


                                                    <button
                                                        type="submit"
                                                        class="accept-btn"
                                                    >
                                                        Accept
                                                    </button>

                                                </form>

                                            <?php endif; ?>


                                            <!-- REJECT APPLICATION -->

                                            <form
                                                method="POST"
                                                class="inline-action-form"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= comApplicationsE($_SESSION['csrf_token']) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="application_id"
                                                    value="<?= $applicationId ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="action"
                                                    value="reject"
                                                >

                                                <button
                                                    type="submit"
                                                    class="reject-btn"
                                                >
                                                    Reject
                                                </button>

                                            </form>

                                        </div>

                                    </div>

                                </div>

                            </section>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <p class="no-applications">
                            There are no pending applications.
                        </p>

                    <?php endif; ?>

                </div>


                <p
                    id="applicationNoResults"
                    hidden
                >
                    No matching applications found.
                </p>

            </div>



            <!-- ========================================
                 INTERVIEWS
            ========================================= -->

            <div class="interviewslist-layout">

                <h1 class="committee-admin-title">
                    Interviews
                </h1>


                <!-- INTERVIEW SEARCH -->

                <div class="search-bar">

                    <div class="search-input">

                        <span class="material-symbols-outlined search-icon">
                            search
                        </span>

                        <input
                            type="text"
                            id="interviewSearch"
                            placeholder="Search"
                            aria-label="Search interviews"
                        >

                    </div>

                </div>


                <!-- INTERVIEW LIST -->

                <div id="interviewList">

                    <?php if (!empty($interviews)): ?>

                        <?php foreach ($interviews as $interview): ?>

                            <?php

                            $interviewPositions = getApplicationPositions(
                                $pdo,
                                $interview['application_id'],
                                $selectedClubId
                            );

                            $interviewers = getInterviewInterviewers(
                                $pdo,
                                $interview['interview_id']
                            );

                            ?>

                            <div
                                class="interview-section"
                                data-name="<?= comApplicationsE(strtolower($interview['name'])) ?>"
                                data-user-id="<?= comApplicationsE(strtolower($interview['user_id'])) ?>"
                            >


                                <!-- INTERVIEWEE DETAILS -->

                                <div class="interviewee-details">

                                    <h3>
                                        <?= comApplicationsE($interview['name']) ?>
                                    </h3>

                                    <p class="p1">
                                        <?= comApplicationsE($interview['user_id']) ?>
                                    </p>

                                    <p class="p2">
                                        <?= comApplicationsE(
                                            $interview['faculty'] ?? 'Faculty not specified'
                                        ) ?>
                                    </p>

                                </div>


                                <!-- INTERVIEW DATE, TIME AND LOCATION -->

                                <div class="interview-details">

                                    <h3>

                                        <?= !empty($interview['interview_date'])
                                            ? date(
                                                'd/m/Y',
                                                strtotime($interview['interview_date'])
                                            )
                                            : 'To be set'
                                        ?>

                                    </h3>


                                    <p>

                                        <?= !empty($interview['interview_time'])
                                            ? date(
                                                'g:i A',
                                                strtotime($interview['interview_time'])
                                            )
                                            : 'Time not set'
                                        ?>

                                    </p>


                                    <small>

                                        <?= comApplicationsE(
                                            $interview['interview_location'] ?? 'Location not set'
                                        ) ?>

                                    </small>


                                    <p class="interview-status">

                                        <?= comApplicationsE(
                                            $interview['interview_status']
                                        ) ?>

                                    </p>

                                </div>


                                <!-- POSITION CHOICES -->

                                <div class="position-choices">

                                    <p class="p3">
                                        Committee
                                    </p>

                                    <table class="rank-table">

                                        <tbody>

                                            <?php foreach ($interviewPositions as $position): ?>

                                                <tr>

                                                    <td>
                                                        <?= comApplicationsE(
                                                            getApplicationRankLabel(
                                                                $position['preference_order']
                                                            )
                                                        ) ?>
                                                    </td>

                                                    <td>
                                                        <?= comApplicationsE(
                                                            $position['position_name']
                                                        ) ?>
                                                    </td>

                                                </tr>

                                            <?php endforeach; ?>

                                        </tbody>

                                    </table>

                                </div>


                                <!-- EXPAND DETAILS BUTTON -->

                                <button
                                    type="button"
                                    class="expand-details-btn"
                                    aria-expanded="false"
                                >
                                    Expand Details
                                </button>


                                <!-- EXPANDED DETAILS -->

                                <div
                                    class="interview-extra"
                                    hidden
                                >


                                    <!-- INTERVIEWERS -->

                                    <div class="interviewers">

                                        <p class="interviewers-title">
                                            Interviewer(s)
                                        </p>


                                        <?php if (!empty($interviewers)): ?>

                                            <?php foreach ($interviewers as $interviewer): ?>

                                                <p>

                                                    <?= comApplicationsE(
                                                        $interviewer['user_id']
                                                    ) ?>

                                                    -

                                                    <?= comApplicationsE(
                                                        $interviewer['name']
                                                    ) ?>

                                                </p>

                                            <?php endforeach; ?>

                                        <?php else: ?>

                                            <p>
                                                Not assigned yet
                                            </p>

                                        <?php endif; ?>

                                    </div>


                                    <!-- INTERVIEW ACTIONS -->

                                    <div class="action-btns">


                                        <!-- ACCEPT INTO COMMITTEE POSITION -->

                                        <form
                                            method="POST"
                                            class="direct-accept-form"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= comApplicationsE($_SESSION['csrf_token']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="application_id"
                                                value="<?= (int) $interview['application_id'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="accept_committee"
                                            >

                                            <select
                                                name="position_id"
                                                class="select-position"
                                                required
                                                aria-label="Select committee position"
                                            >

                                                <option value="">
                                                    Select Role
                                                </option>

                                                <?php foreach ($interviewPositions as $position): ?>

                                                    <option value="<?= (int) $position['position_id'] ?>">

                                                        <?= comApplicationsE(
                                                            $position['position_name']
                                                        ) ?>

                                                    </option>

                                                <?php endforeach; ?>

                                            </select>


                                            <button
                                                type="submit"
                                                class="accept-btn"
                                            >
                                                Accept
                                            </button>

                                        </form>


                                        <!-- ACCEPT AS NORMAL MEMBER -->

                                        <form
                                            method="POST"
                                            class="inline-action-form"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= comApplicationsE($_SESSION['csrf_token']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="application_id"
                                                value="<?= (int) $interview['application_id'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="accept_as_member"
                                            >

                                            <button
                                                type="submit"
                                                class="accept-btn"
                                            >
                                                Normal Member
                                            </button>

                                        </form>


                                        <!-- REJECT APPLICATION -->

                                        <form
                                            method="POST"
                                            class="inline-action-form"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= comApplicationsE($_SESSION['csrf_token']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="application_id"
                                                value="<?= (int) $interview['application_id'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="reject"
                                            >

                                            <button
                                                type="submit"
                                                class="reject-btn"
                                            >
                                                Reject
                                            </button>

                                        </form>

                                    </div>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <p class="no-interviews">
                            There are no applicants waiting for interviews.
                        </p>

                    <?php endif; ?>

                </div>


                <p
                    id="interviewNoResults"
                    hidden
                >
                    No matching interviews found.
                </p>

            </div>

        <?php endif; ?>

    </div>

</main>


<?php pageFooter(); ?>


<!-- ========================================
     EXTERNAL JAVASCRIPT
======================================== -->

<script src="../js/com-application.js"></script>

</body>
</html>
