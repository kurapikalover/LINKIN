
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
// SAFE HTML OUTPUT
// ========================================

function comRegistrationE($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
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

// Select first administered club by default.
if (
    $selectedClubId === 0 &&
    !empty($allowedClubIds)
) {
    $selectedClubId = $allowedClubIds[0];
}


// ========================================
// CHECK CLUB ADMIN ACCESS
// ========================================

if (
    $selectedClubId <= 0 ||
    !in_array($selectedClubId, $allowedClubIds, true) ||
    !comAppIsClubAdmin($pdo, $userId, $selectedClubId)
) {
    http_response_code(403);
    exit('You do not have permission to access this page.');
}


// ========================================
// INITIALISE VARIABLES
// ========================================

$club = null;
$positions = [];

$successMessage = $_SESSION['registration_success'] ?? '';
$errorMessage = $_SESSION['registration_error'] ?? '';

unset(
    $_SESSION['registration_success'],
    $_SESSION['registration_error']
);


// ========================================
// HANDLE FORM SUBMISSION
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        // ========================================
        // CHECK CSRF TOKEN
        // ========================================

        if (
            !isset($_POST['csrf_token']) ||
            !is_string($_POST['csrf_token']) ||
            !hash_equals(
                $_SESSION['csrf_token'],
                $_POST['csrf_token']
            )
        ) {
            throw new Exception(
                'Invalid request. Please refresh the page and try again.'
            );
        }


        // ========================================
        // CHECK COMMITTEE ADMIN ACCESS
        // ========================================

        if (!comAppIsClubAdmin($pdo, $userId, $selectedClubId)) {
            throw new Exception(
                'You do not have permission to update these settings.'
            );
        }


        // ========================================
        // EXPERIENCE LEVEL SETTING
        // ========================================

        $expRequirement = isset($_POST['exp_requirement']);


        // ========================================
        // POSITION SETTINGS
        // ========================================

        $availablePositions = $_POST['available_positions'] ?? [];
        $interviewPositions = $_POST['interview_required'] ?? [];

        if (
            !is_array($availablePositions) ||
            !is_array($interviewPositions)
        ) {
            throw new Exception('Invalid position settings.');
        }


        // Convert submitted position IDs to integers.
        $availablePositions = array_unique(
            array_filter(
                array_map('intval', $availablePositions),
                fn($id) => $id > 0
            )
        );

        $interviewPositions = array_unique(
            array_filter(
                array_map('intval', $interviewPositions),
                fn($id) => $id > 0
            )
        );


        // ========================================
        // GET VALID CLUB POSITION IDS
        // ========================================

        $stmt = $pdo->prepare("
            SELECT position_id
            FROM position
            WHERE club_id = :club_id
        ");

        $stmt->execute([
            ':club_id' => $selectedClubId
        ]);

        $clubPositionIds = array_map(
            'intval',
            $stmt->fetchAll(PDO::FETCH_COLUMN)
        );


        // ========================================
        // VALIDATE AVAILABLE POSITIONS
        // ========================================

        foreach ($availablePositions as $positionId) {

            if (!in_array($positionId, $clubPositionIds, true)) {
                throw new Exception(
                    'Invalid committee position selected.'
                );
            }
        }


        // ========================================
        // VALIDATE INTERVIEW POSITIONS
        // ========================================

        foreach ($interviewPositions as $positionId) {

            if (!in_array($positionId, $clubPositionIds, true)) {
                throw new Exception(
                    'Invalid interview position selected.'
                );
            }

            // An unavailable position cannot require an interview.
            if (!in_array($positionId, $availablePositions, true)) {
                throw new Exception(
                    'Only available positions can require interviews.'
                );
            }
        }


        // ========================================
        // SAVE SETTINGS
        // ========================================

        $pdo->beginTransaction();


        // ========================================
        // SAVE EXPERIENCE LEVEL SETTING
        // ========================================

        $stmt = $pdo->prepare("
            UPDATE club
            SET exp_requirement = :exp_requirement
            WHERE club_id = :club_id
        ");

        $stmt->bindValue(
            ':exp_requirement',
            $expRequirement,
            PDO::PARAM_BOOL
        );

        $stmt->bindValue(
            ':club_id',
            $selectedClubId,
            PDO::PARAM_INT
        );

        $stmt->execute();


        // ========================================
        // RESET POSITION SETTINGS
        // ========================================

        $stmt = $pdo->prepare("
            UPDATE position
            SET
                available_for_application = FALSE,
                interview_required = FALSE
            WHERE club_id = :club_id
        ");

        $stmt->execute([
            ':club_id' => $selectedClubId
        ]);


        // ========================================
        // ENABLE SELECTED POSITIONS
        // ========================================

        if (!empty($availablePositions)) {

            $placeholders = implode(
                ',',
                array_fill(0, count($availablePositions), '?')
            );

            $sql = "
                UPDATE position
                SET available_for_application = TRUE
                WHERE club_id = ?
                  AND position_id IN ($placeholders)
            ";

            $stmt = $pdo->prepare($sql);

            $stmt->execute(
                array_merge(
                    [$selectedClubId],
                    array_values($availablePositions)
                )
            );
        }


        // ========================================
        // ENABLE INTERVIEW REQUIREMENTS
        // ========================================

        if (!empty($interviewPositions)) {

            $placeholders = implode(
                ',',
                array_fill(0, count($interviewPositions), '?')
            );

            $sql = "
                UPDATE position
                SET interview_required = TRUE
                WHERE club_id = ?
                  AND position_id IN ($placeholders)
            ";

            $stmt = $pdo->prepare($sql);

            $stmt->execute(
                array_merge(
                    [$selectedClubId],
                    array_values($interviewPositions)
                )
            );
        }


        // ========================================
        // COMMIT TRANSACTION
        // ========================================

        $pdo->commit();


        $_SESSION['registration_success'] =
            'Registration form settings have been saved successfully.';

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $_SESSION['registration_error'] = $e->getMessage();
    }


    // ========================================
    // PREVENT FORM RESUBMISSION
    // ========================================

    header(
        "Location: com-registration-settings.php?club_id=" .
        $selectedClubId
    );

    exit();
}


// ========================================
// GET CLUB DETAILS
// ========================================

$stmt = $pdo->prepare("
    SELECT
        club_id,
        club_name,
        exp_requirement
    FROM club
    WHERE club_id = :club_id
");

$stmt->execute([
    ':club_id' => $selectedClubId
]);

$club = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$club) {
    http_response_code(404);
    exit('Club not found.');
}


// ========================================
// GET CLUB POSITIONS
// ========================================

$stmt = $pdo->prepare("
    SELECT
        position_id,
        position_name,
        COALESCE(available_for_application, FALSE)
            AS available_for_application,
        COALESCE(interview_required, FALSE)
            AS interview_required
    FROM position
    WHERE club_id = :club_id
    ORDER BY position_id ASC
");

$stmt->execute([
    ':club_id' => $selectedClubId
]);

$positions = $stmt->fetchAll(PDO::FETCH_ASSOC);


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
<link rel="stylesheet" href="../css/com-registration-settings.css">


<main class="page-content">

    <div class="registration-settings-page">


        <!-- ========================================
             BACK BUTTON
        ========================================= -->

        <?php
        backLink(
            'com-applications.php?club_id=' . $selectedClubId,
            'View Applications'
        );
        ?>


        <!-- ========================================
             PAGE TITLE
        ========================================= -->

        <h1 class="committee-admin-title">
            Registration Form Settings
        </h1>

        <h2 class="club-name">
            <?= comRegistrationE($club['club_name']) ?>
        </h2>


        <!-- ========================================
             SUCCESS MESSAGE
        ========================================= -->

        <?php if (!empty($successMessage)): ?>

            <div class="application-message success-message">

                <?= comRegistrationE($successMessage) ?>

            </div>

        <?php endif; ?>


        <!-- ========================================
             ERROR MESSAGE
        ========================================= -->

        <?php if (!empty($errorMessage)): ?>

            <div class="application-message error-message">

                <?= comRegistrationE($errorMessage) ?>

            </div>

        <?php endif; ?>


        <!-- ========================================
             SETTINGS FORM
        ========================================= -->

        <form
            method="POST"
            class="registration-settings-form"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= comRegistrationE($_SESSION['csrf_token']) ?>"
            >


            <!-- ========================================
                 EXPERIENCE LEVEL
            ========================================= -->

            <section class="registration-setting-section">

                <div class="setting-heading">

                    <div>

                        <h2>
                            Experience Level
                        </h2>

                        <p>
                            Choose whether applicants must provide their experience level.
                        </p>

                    </div>


                    <label class="toggle-switch">

                        <input
                            type="checkbox"
                            name="exp_requirement"
                            value="1"
                            <?= !empty($club['exp_requirement']) ? 'checked' : '' ?>
                        >

                        <span class="toggle-slider"></span>

                    </label>

                </div>


                <p class="setting-description">

                    When enabled, students can select Beginner,
                    Intermediate or Advanced in the registration form.

                </p>

            </section>


            <!-- ========================================
                 COMMITTEE POSITIONS
            ========================================= -->

            <section class="registration-setting-section">

                <h2>
                    Committee Positions
                </h2>

                <p>
                    Select which committee positions students can apply for.
                </p>


                <?php if (!empty($positions)): ?>

                    <div class="position-settings-list">

                        <?php foreach ($positions as $position): ?>

                            <?php

                            $positionId = (int) $position['position_id'];

                            $isAvailable = in_array(
                                strtolower(
                                    (string) $position['available_for_application']
                                ),
                                ['1', 't', 'true', 'yes'],
                                true
                            );

                            $requiresInterview = in_array(
                                strtolower(
                                    (string) $position['interview_required']
                                ),
                                ['1', 't', 'true', 'yes'],
                                true
                            );

                            ?>


                            <div class="position-setting-card">


                                <!-- POSITION NAME AND AVAILABILITY -->

                                <div class="position-setting-header">

                                    <h3>
                                        <?= comRegistrationE($position['position_name']) ?>
                                    </h3>


                                    <label class="toggle-switch">

                                        <input
                                            type="checkbox"
                                            name="available_positions[]"
                                            value="<?= $positionId ?>"
                                            <?= $isAvailable ? 'checked' : '' ?>
                                            class="position-availability-toggle"
                                        >

                                        <span class="toggle-slider"></span>

                                    </label>

                                </div>


                                <!-- INTERVIEW REQUIREMENT -->

                                <div class="position-interview-setting">

                                    <label>

                                        <input
                                            type="checkbox"
                                            name="interview_required[]"
                                            value="<?= $positionId ?>"
                                            <?= $requiresInterview && $isAvailable ? 'checked' : '' ?>
                                            <?= !$isAvailable ? 'disabled' : '' ?>
                                            class="interview-requirement-toggle"
                                        >

                                        Require interview for this position

                                    </label>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>


                <?php else: ?>

                    <p class="no-positions-message">
                        No committee positions have been created for this club.
                    </p>

                <?php endif; ?>

            </section>


            <!-- ========================================
                 SAVE AND CANCEL BUTTONS
            ========================================= -->

            <div class="registration-settings-actions">

                <button
                    type="submit"
                    class="save-registration-btn"
                >
                    Save Changes
                </button>


                <a
                    href="com-applications.php?club_id=<?= $selectedClubId ?>"
                    class="cancel-registration-btn"
                >
                    Cancel
                </a>

            </div>

        </form>

    </div>

</main>


<!-- ========================================
     EXTERNAL JAVASCRIPT
======================================== -->

<script src="../js/com-registration-settings.js"></script>


<?php pageFooter(); ?>


</body>
</html>
