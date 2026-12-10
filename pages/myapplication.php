
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/functions.php';
require_once __DIR__ . '/../php/stu_profile_functions.php';
require_once __DIR__ . '/../php/com_admin_funct.php';

// ======================================
// CHECK LOGIN
// ======================================

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = $_SESSION['user_id'];

// ======================================
// PAGE DATA
// ======================================

// Get clubs the user is a committee admin of.
$adminClubs = getAdminClubs($pdo, $userId);

// Retrieve the user's profile.
$profile = getStudentProfile($pdo, $userId);

if (!$profile) {
    http_response_code(404);
    exit('User profile not found.');
}

$studentName = $profile['name'];
$studentId = $profile['user_id'];

$applications = [];
$errorMessage = null;

// ======================================
// GET STUDENT APPLICATIONS
// EXCLUDE ARCHIVED APPLICATIONS
// ======================================

try {

    $sql = "
        SELECT
            a.application_id,
            a.user_id,
            a.club_id,
            c.club_name,
            a.apply_date,
            a.application_type,
            a.application_status,

            STRING_AGG(
                p.position_name,
                ', ' ORDER BY ap.preference_order
            ) AS positions,

            (
                SELECT
                    COALESCE(accepted_p.position_name, 'Member')

                FROM membership m

                LEFT JOIN position accepted_p
                    ON m.position_id = accepted_p.position_id

                WHERE m.user_id = a.user_id
                  AND m.club_id = a.club_id
                  AND LOWER(m.membership_status) = 'enrolled'

                LIMIT 1

            ) AS accepted_position

        FROM application a

        INNER JOIN club c
            ON a.club_id = c.club_id

        LEFT JOIN application_position ap
            ON a.application_id = ap.application_id

        LEFT JOIN position p
            ON ap.position_id = p.position_id

        WHERE a.user_id = :user_id
          AND LOWER(a.application_status) <> 'archived'

        GROUP BY
            a.application_id,
            a.user_id,
            a.club_id,
            c.club_name,
            a.apply_date,
            a.application_type,
            a.application_status

        ORDER BY a.apply_date DESC
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':user_id' => $userId
    ]);

    $applications = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log('My Applications Error: ' . $e->getMessage());

    $errorMessage = 'Unable to load your applications at the moment.';
}

// ======================================
// HELPER FUNCTIONS
// ======================================

// Escape output safely.
function e($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// Get application status CSS class.
function getApplicationStatusClass($status)
{
    return strtolower(trim($status));
}

// Format application date.
function formatApplicationDate($date)
{
    if (empty($date)) {
        return '-';
    }

    return date('d/m/Y', strtotime($date));
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>ÜBuddy - My Applications</title>

    <?php pageIcons(); ?>

    <link rel="stylesheet" href="../css/base.css">
    <link rel="stylesheet" href="../css/shared.css">
    <link rel="stylesheet" href="../css/myapplication.css">

</head>

<body>

    <?php
    pageHeader(
        $studentName,
        $studentId,
        $adminClubs
    );
    ?>

    <main class="page-content">

        <?php backLink('homepage.php', 'Home'); ?>

        <div class="myapplication-page">

            <h1 class="myapplication-title">
                My Applications
            </h1>

            <div class="myapplication-layout">

                <div class="application-list">

                    <?php if ($errorMessage !== null): ?>

                        <div class="info-section">

                            <p>
                                <?= e($errorMessage) ?>
                            </p>

                        </div>

                    <?php elseif (!empty($applications)): ?>

                        <?php foreach ($applications as $application): ?>

                            <?php

                            $status = $application['application_status'] ?? 'Pending';

                            $statusClass = getApplicationStatusClass($status);

                            $applicationType = $application['application_type'] ?? '';

                            $positions = $application['positions'] ?? null;

                            $acceptedPosition = $application['accepted_position'] ?? null;

                            $isAcceptedCommittee =
                                strtolower(trim($status)) === 'accepted'
                                && strtolower(trim($applicationType)) === 'committee';

                            $applicationDate = formatApplicationDate(
                                $application['apply_date']
                            );

                            ?>

                            <div class="info-section">

                                <div class="inline-row">

                                    <div class="app-main">

                                        <div class="app-title">

                                            <h2>
                                                <?= e($application['club_name'] ?? 'Unknown Club') ?>
                                            </h2>

                                            <span class="apply-date">
                                                <?= e($applicationDate) ?>
                                            </span>

                                        </div>

                                        <p>

                                            Application type:
                                            <?= e($applicationType) ?>

                                            <br>

                                            <?php if ($isAcceptedCommittee): ?>

                                                Accepted position:
                                                <?= e($acceptedPosition ?? 'Not available') ?>

                                            <?php else: ?>

                                                Position:
                                                <?= e(!empty($positions) ? $positions : '-') ?>

                                            <?php endif; ?>

                                        </p>

                                    </div>

                                    <span class="status <?= e($statusClass) ?>">

                                        <?= e($status) ?>

                                    </span>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <div class="info-section">

                            <p>
                                You have not submitted any applications yet.
                            </p>

                        </div>

                    <?php endif; ?>

                </div>

            </div>

        </div>

    </main>

    <?php pageFooter(); ?>

</body>

</html>
