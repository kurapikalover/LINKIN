
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/functions.php';

// ======================================
// GET LOGGED-IN STUDENT
// ======================================

$userId = $_SESSION['user_id'] ?? null;

if (!$userId) {
    die('Please log in to register for a club.');
}

// ======================================
// GET SELECTED CLUB
// ======================================

$clubId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$clubId || $clubId <= 0) {
    die('Invalid club selected.');
}

$stmt = $pdo->prepare("
    SELECT club_id, club_name
    FROM club
    WHERE club_id = :club_id
");

$stmt->execute([
    'club_id' => $clubId
]);

$club = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$club) {
    die('Club not found.');
}

// ======================================
// GET STUDENT INFORMATION
// ======================================

$stmt = $pdo->prepare("
    SELECT user_id, name, faculty
    FROM users
    WHERE user_id = :user_id
");

$stmt->execute([
    'user_id' => $userId
]);

$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    die('Student information could not be found.');
}

// ======================================
// GET AVAILABLE COMMITTEE POSITIONS
// ======================================

$stmt = $pdo->prepare("
    SELECT
        position_id,
        position_name,
        interview_required
    FROM position
    WHERE club_id = :club_id
      AND available_for_application = TRUE
    ORDER BY position_id
");

$stmt->execute([
    'club_id' => $clubId
]);

$positions = $stmt->fetchAll(PDO::FETCH_ASSOC);

$hasAvailablePositions = !empty($positions);

// ======================================
// HELPER
// ======================================

function e($value)
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

// ======================================
// FORM MESSAGES
// ======================================

$formError = '';

$formSuccess = '';

if (isset($_SESSION['club_application_success'])) {

    $formSuccess = $_SESSION['club_application_success'];

    unset($_SESSION['club_application_success']);
}

// ======================================
// HANDLE APPLICATION SUBMISSION
// ======================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $phoneNumber = trim($_POST['phone_number'] ?? '');
    $experienceLevel = $_POST['experience_level'] ?? '';
    $applicationType = $_POST['application_type'] ?? '';

    // ----------------------------------
    // BASIC VALIDATION
    // ----------------------------------

    if ($phoneNumber === '') {

        $formError = 'Please enter your phone number.';

    } elseif (!in_array($experienceLevel, ['beginner', 'intermediate', 'advanced'], true)) {

        $formError = 'Please select a valid experience level.';

    } elseif (!in_array($applicationType, ['Member', 'Committee'], true)) {

        $formError = 'Please select an application type.';

    } elseif ($applicationType === 'Committee' && !$hasAvailablePositions) {

        $formError = 'Committee applications are currently unavailable for this club.';

    }

    // ----------------------------------
    // GET POSITION PREFERENCES
    // ----------------------------------

    $selectedPositions = [];

    if ($formError === '' && $applicationType === 'Committee') {

        $firstChoice = $_POST['first_choice'] ?? '';
        $secondChoice = $_POST['second_choice'] ?? '';
        $thirdChoice = $_POST['third_choice'] ?? '';

        if ($firstChoice === '') {

            $formError = 'Please select your first-choice position.';

        } else {

            $choices = [
                $firstChoice,
                $secondChoice,
                $thirdChoice
            ];

            foreach ($choices as $index => $choice) {

                if ($choice === '') {
                    continue;
                }

                $positionId = filter_var(
                    $choice,
                    FILTER_VALIDATE_INT
                );

                if (!$positionId || $positionId <= 0) {

                    $formError = 'Invalid position selection.';
                    break;
                }

                $selectedPositions[] = [
                    'position_id' => $positionId,
                    'preference_order' => $index + 1
                ];
            }

            // Prevent duplicate position selections.

            $positionIds = array_column(
                $selectedPositions,
                'position_id'
            );

            if (
                $formError === '' &&
                count($positionIds) !== count(array_unique($positionIds))
            ) {

                $formError = 'You cannot select the same position more than once.';

            }
        }
    }

    // ----------------------------------
    // SAVE APPLICATION
    // ----------------------------------

    if ($formError === '') {

        try {

            $pdo->beginTransaction();

            // ----------------------------------
            // CHECK EXISTING PENDING APPLICATION
            // ----------------------------------

            $stmt = $pdo->prepare("
                SELECT application_id
                FROM application
                WHERE user_id = :user_id
                  AND club_id = :club_id
                  AND application_status = 'Pending'
                LIMIT 1
            ");

            $stmt->execute([
                'user_id' => $userId,
                'club_id' => $clubId
            ]);

            if ($stmt->fetch(PDO::FETCH_ASSOC)) {

                throw new Exception(
                    'You already have a pending application for this club.'
                );

            }

            // ----------------------------------
            // VERIFY POSITIONS ARE STILL AVAILABLE
            // ----------------------------------

            if ($applicationType === 'Committee') {

                $positionIds = array_column(
                    $selectedPositions,
                    'position_id'
                );

                $placeholders = [];

                foreach ($positionIds as $index => $positionId) {

                    $placeholders[] = ':position_' . $index;

                }

                $sql = "
                    SELECT position_id
                    FROM position
                    WHERE club_id = :club_id
                      AND available_for_application = TRUE
                      AND position_id IN (" . implode(', ', $placeholders) . ")
                    FOR UPDATE
                ";

                $stmt = $pdo->prepare($sql);

                $params = [
                    'club_id' => $clubId
                ];

                foreach ($positionIds as $index => $positionId) {

                    $params['position_' . $index] = $positionId;

                }

                $stmt->execute($params);

                $availablePositionIds = array_map(
                    'intval',
                    $stmt->fetchAll(PDO::FETCH_COLUMN)
                );

                if (count($availablePositionIds) !== count($positionIds)) {

                    throw new Exception(
                        'One or more selected positions are no longer available. Please refresh the page and try again.'
                    );

                }
            }

            // ----------------------------------
            // INSERT APPLICATION
            // ----------------------------------

            $stmt = $pdo->prepare("
                INSERT INTO application (
                    user_id,
                    club_id,
                    application_type,
                    mobile_number,
                    experience_level
                )
                VALUES (
                    :user_id,
                    :club_id,
                    :application_type,
                    :mobile_number,
                    :experience_level
                )
                RETURNING application_id
            ");

            $stmt->execute([
                'user_id' => $userId,
                'club_id' => $clubId,
                'application_type' => $applicationType,
                'mobile_number' => $phoneNumber,
                'experience_level' => $experienceLevel
            ]);

            $applicationId = $stmt->fetchColumn();

            // ----------------------------------
            // INSERT COMMITTEE POSITION PREFERENCES
            // ----------------------------------

            if ($applicationType === 'Committee') {

                $stmt = $pdo->prepare("
                    INSERT INTO application_position (
                        application_id,
                        position_id,
                        preference_order
                    )
                    VALUES (
                        :application_id,
                        :position_id,
                        :preference_order
                    )
                ");

                foreach ($selectedPositions as $selectedPosition) {

                    $stmt->execute([
                        'application_id' => $applicationId,
                        'position_id' => $selectedPosition['position_id'],
                        'preference_order' => $selectedPosition['preference_order']
                    ]);

                }
            }

            // ----------------------------------
            // COMMIT TRANSACTION
            // ----------------------------------

            $pdo->commit();

            $_SESSION['club_application_success'] =
                'Your application has been submitted successfully!';

            header(
                'Location: club_registration_form.php?id=' . (int)$clubId
            );

            exit;

        } catch (Exception $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $formError = $e->getMessage();

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Club application submission error: ' . $e->getMessage()
            );

            $formError = 'Something went wrong while submitting your application. Please try again.';

        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Club Registration Form | ÜBuddy</title>

    <!-- Poppins -->
    <link
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap"
        rel="stylesheet"
    >

    <!-- Icons -->
    <?php pageIcons(); ?>

    <!-- CSS -->
    <link rel="stylesheet" href="club_registration_form.css">
    <link rel="stylesheet" href="../css/base.css">
    <link rel="stylesheet" href="../css/shared.css">

    <style>

        /* ======================================
           STUDENT INFORMATION CARD
        ====================================== */

        .student-info-card {
            background: #f3f7fc;
            border: 1px solid #d5e4f7;
            border-radius: 12px;
            padding: 20px;
            margin: 20px 0 25px;
        }

        .student-info-card h3 {
            color: #172A46;
            margin-top: 0;
            margin-bottom: 15px;
            font-size: 17px;
        }

        .student-info-card p {
            color: #697077;
            margin: 8px 0;
            font-size: 14px;
        }

        /* ======================================
           FORM SECTION LABELS
        ====================================== */

        .form-question {
            font-size: 17px;
            color: #697077;
            margin-top: 25px;
            margin-bottom: 12px;
        }

        .form-question b {
            font-weight: 600;
        }

        /* ======================================
           PHONE NUMBER INPUT
        ====================================== */

        .input-field {
            width: 100%;
            padding: 14px 16px;
            border: 1.5px solid #d5dce5;
            border-radius: 10px;
            margin: 5px 0 15px;
            background-color: #f8faff;
            color: #134a8e;
            font-family: 'Poppins', sans-serif;
            font-size: 14px;
            transition: all 0.2s ease;
        }

        .input-field::placeholder {
            color: #a0aab7;
        }

        .input-field:hover {
            border-color: #9bb8dc;
            background-color: #ffffff;
        }

        .input-field:focus {
            outline: none;
            border-color: #426fb1;
            background-color: #ffffff;
            box-shadow: 0 0 0 3px rgba(66, 111, 177, 0.12);
        }

        /* ======================================
           RADIO OPTIONS
        ====================================== */

        .radio-option {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin: 5px 0;
            color: #697077;
            font-size: 14px;
            cursor: pointer;
        }

        .radio-option input {
            accent-color: #426fb1;
            cursor: pointer;
        }

        .radio-option input:disabled {
            cursor: not-allowed;
        }

        /* ======================================
           POSITION PREFERENCES CONTAINER
        ====================================== */

        .position-preferences-box {
            width: 100%;
            border: 1.5px solid #c9cdd3;
            border-radius: 12px;
            padding: 22px;
            margin-top: 15px;
            margin-bottom: 20px;
            background: transparent;
        }

        .position-instruction {
            display: block;
            color: #697077;
            font-size: 14px;
            font-weight: 500;
            margin-bottom: 22px;
        }

        .preference-item {
            width: 100%;
            margin-bottom: 20px;
        }

        .preference-item:last-of-type {
            margin-bottom: 5px;
        }

        .preference-item label {
            display: block;
            color: #697077;
            font-size: 14px;
            margin-bottom: 10px;
        }

        .preference-item label b {
            font-weight: 600;
        }

        .preference-item .select-menu {
            position: relative;
            left: 0;
            display: block;
            width: 100%;
            padding: 0;
        }

        .preference-item select {
            appearance: none;
            width: 100%;
            padding: 12px 14px;
            border: 1px solid #d5d9df;
            border-radius: 8px;
            background-color: #ffffff;
            color: #697077;
            font-family: 'Poppins', sans-serif;
            font-size: 14px;
            outline: none;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .preference-item select:hover {
            border-color: #9bb8dc;
        }

        .preference-item select:focus {
            border-color: #426fb1;
            box-shadow: 0 0 0 3px rgba(66, 111, 177, 0.12);
        }

        .preference-item select:disabled {
            cursor: not-allowed;
            opacity: 0.6;
        }

        .preference-item select option[hidden] {
            display: none;
        }

        /* ======================================
           COMMITTEE POSITION VISIBILITY
        ====================================== */

        .committee-selected {
            display: none;
        }

        /* ======================================
           INTERVIEW NOTICE
        ====================================== */

        #interviewNotice {
            margin-top: 18px;
            font-size: 14px;
            color: #ff7a1a;
            display: none;
        }

        /* ======================================
           COMMITTEE APPLICATION NOTICE
        ====================================== */

        .committee-unavailable-notice {
            color: #d97706;
            font-size: 14px;
            margin-top: 10px;
        }

        /* ======================================
           FORM SUCCESS AND ERROR MESSAGES
        ====================================== */

        .form-message {
            padding: 14px 18px;
            border-radius: 10px;
            margin: 20px 0;
            font-size: 14px;
        }

        .form-success {
            background: #eaf7ee;
            border: 1px solid #b7dfc2;
            color: #24733d;
        }

        .form-error {
            background: #fff1f0;
            border: 1px solid #f3c1bd;
            color: #b42318;
        }

        /* ======================================
           SUBMIT BUTTON
        ====================================== */

        .join-club-button {
            width: 100%;
            padding: 14px;
            margin-top: 35px;
            border: none;
            border-radius: 10px;
            background: #134a8e;
            color: #ffffff;
            font-family: 'Poppins', sans-serif;
            font-size: 16px;
            font-weight: 600;
            letter-spacing: 0.4px;
            cursor: pointer;
            box-shadow: 0 4px 10px rgba(19, 74, 142, 0.18);
            transition: all 0.25s ease;
        }

        .join-club-button:hover {
            background: #0f386c;
            box-shadow: 0 6px 14px rgba(19, 74, 142, 0.25);
            transform: translateY(-2px);
        }

        .join-club-button:active {
            background: #0b2d57;
            box-shadow: 0 2px 5px rgba(19, 74, 142, 0.18);
            transform: translateY(0);
        }

        .join-club-button:focus-visible {
            outline: 3px solid rgba(66, 111, 177, 0.3);
            outline-offset: 3px;
        }

        /* ======================================
           MOBILE
        ====================================== */

        @media (max-width: 600px) {

            .position-preferences-box {
                padding: 16px;
            }

            .position-instruction {
                font-size: 13px;
            }

            .preference-item select {
                font-size: 13px;
            }

            .input-field {
                padding: 13px 14px;
            }

            .join-club-button {
                font-size: 15px;
                padding: 13px;
            }

        }

    </style>

</head>

<body>

<?php pageHeader(); ?>

<!-- =========================
     PAGE CONTENT
========================== -->

<main class="page-content">

    <!-- BACK BUTTON -->
    <?php backLink("club_page.php?id=" . (int)$clubId, 'Back'); ?>

    <div class="club-layout">

        <h1>Club Registration Form</h1>

        <div style="border-top: 2px solid #a9cdfc; margin: 10px;"></div>

        <!-- SELECTED CLUB -->
        <h2><?= e($club['club_name']) ?></h2>

        <!-- SUCCESS MESSAGE -->
        <?php if ($formSuccess !== ''): ?>

            <div class="form-message form-success">
                <?= e($formSuccess) ?>
            </div>

        <?php endif; ?>

        <!-- ERROR MESSAGE -->
        <?php if ($formError !== ''): ?>

            <div class="form-message form-error">
                <?= e($formError) ?>
            </div>

        <?php endif; ?>


        <!-- =========================
             STUDENT INFORMATION
        ========================== -->

        <div class="student-info-card">

            <h3>Student Information</h3>

            <p>
                <strong>Name:</strong>
                <?= e($student['name']) ?>
            </p>

            <p>
                <strong>Student ID:</strong>
                <?= e($student['user_id']) ?>
            </p>

            <p>
                <strong>Faculty:</strong>
                <?= e($student['faculty']) ?>
            </p>

        </div>


        <!-- =========================
             REGISTRATION FORM
        ========================== -->

        <form
            method="POST"
            action="club_registration_form.php?id=<?= (int)$clubId ?>"
            style="color: #697077;"
        >

            <!-- PHONE NUMBER -->

            <p class="form-question">
                <b>Phone number</b>
            </p>

            <input
                type="tel"
                name="phone_number"
                class="input-field"
                placeholder="+673 XXX XXXX"
                autocomplete="tel"
                value="<?= e($_POST['phone_number'] ?? '') ?>"
                required
            >


            <!-- EXPERIENCE LEVEL -->

            <p class="form-question">
                <b>What is your experience level?</b>
            </p>

            <label class="radio-option">
                <input
                    type="radio"
                    name="experience_level"
                    value="beginner"
                    <?= (($_POST['experience_level'] ?? '') === 'beginner') ? 'checked' : '' ?>
                    required
                >
                Beginner
            </label>

            <br>

            <label class="radio-option">
                <input
                    type="radio"
                    name="experience_level"
                    value="intermediate"
                    <?= (($_POST['experience_level'] ?? '') === 'intermediate') ? 'checked' : '' ?>
                >
                Intermediate
            </label>

            <br>

            <label class="radio-option">
                <input
                    type="radio"
                    name="experience_level"
                    value="advanced"
                    <?= (($_POST['experience_level'] ?? '') === 'advanced') ? 'checked' : '' ?>
                >
                Advanced
            </label>


            <!-- APPLICATION TYPE -->

            <p class="form-question">
                <b>Apply as</b>
            </p>

            <label class="radio-option">
                <input
                    type="radio"
                    name="application_type"
                    value="Member"
                    id="member"
                    <?= (($_POST['application_type'] ?? '') === 'Member') ? 'checked' : '' ?>
                    required
                >
                Member
            </label>

            <br>

            <label class="radio-option">
                <input
                    type="radio"
                    name="application_type"
                    value="Committee"
                    id="committee"
                    <?= (($_POST['application_type'] ?? '') === 'Committee') ? 'checked' : '' ?>
                    <?= !$hasAvailablePositions ? 'disabled' : '' ?>
                >
                Committee
            </label>

            <?php if (!$hasAvailablePositions): ?>

                <p class="committee-unavailable-notice">
                    Committee applications are currently unavailable
                    for this club. You can still apply as a regular member.
                </p>

            <?php endif; ?>


            <!-- =========================
                 COMMITTEE POSITION PREFERENCES
            ========================== -->

            <?php if ($hasAvailablePositions): ?>

                <div
                    class="committee-selected"
                    id="committeeSection"
                >

                    <p class="form-question">
                        <b>Position Preferences</b>
                    </p>

                    <!-- ONE LARGE OUTLINED CONTAINER -->

                    <div class="position-preferences-box">

                        <label class="position-instruction">
                            Please select your desired positions in order of preference.
                        </label>


                        <!-- 1ST CHOICE -->

                        <div class="preference-item">

                            <label for="first_choice">
                                <b>1st Choice</b>
                            </label>

                            <div class="select-menu">

                                <select
                                    name="first_choice"
                                    id="first_choice"
                                    class="position-select"
                                    required
                                >

                                    <option value="">
                                        Select a position
                                    </option>

                                    <?php foreach ($positions as $position): ?>

                                        <option
                                            value="<?= (int)$position['position_id'] ?>"
                                            data-interview="<?= $position['interview_required'] ? '1' : '0' ?>"
                                            <?= (($_POST['first_choice'] ?? '') == $position['position_id']) ? 'selected' : '' ?>
                                        >
                                            <?= e($position['position_name']) ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                        </div>


                        <!-- 2ND CHOICE -->

                        <div class="preference-item">

                            <label for="second_choice">
                                <b>2nd Choice</b>
                            </label>

                            <div class="select-menu">

                                <select
                                    name="second_choice"
                                    id="second_choice"
                                    class="position-select"
                                >

                                    <option value="">
                                        Select a position
                                    </option>

                                    <?php foreach ($positions as $position): ?>

                                        <option
                                            value="<?= (int)$position['position_id'] ?>"
                                            data-interview="<?= $position['interview_required'] ? '1' : '0' ?>"
                                            <?= (($_POST['second_choice'] ?? '') == $position['position_id']) ? 'selected' : '' ?>
                                        >
                                            <?= e($position['position_name']) ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                        </div>


                        <!-- 3RD CHOICE -->

                        <div class="preference-item">

                            <label for="third_choice">
                                <b>3rd Choice</b>
                            </label>

                            <div class="select-menu">

                                <select
                                    name="third_choice"
                                    id="third_choice"
                                    class="position-select"
                                >

                                    <option value="">
                                        Select a position
                                    </option>

                                    <?php foreach ($positions as $position): ?>

                                        <option
                                            value="<?= (int)$position['position_id'] ?>"
                                            data-interview="<?= $position['interview_required'] ? '1' : '0' ?>"
                                            <?= (($_POST['third_choice'] ?? '') == $position['position_id']) ? 'selected' : '' ?>
                                        >
                                            <?= e($position['position_name']) ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                        </div>


                        <!-- INTERVIEW NOTICE -->

                        <p id="interviewNotice">
                            *Your selected position requires you to attend an interview.
                        </p>

                    </div>

                </div>

            <?php endif; ?>


            <!-- SUBMIT BUTTON -->

            <button
                type="submit"
                class="join-club-button"
            >
                Submit Application
            </button>

        </form>

    </div>

</main>

<?php pageFooter(); ?>


<!-- =========================
     JAVASCRIPT
========================== -->

<script>

document.addEventListener('DOMContentLoaded', function () {

    const memberRadio = document.getElementById('member');
    const committeeRadio = document.getElementById('committee');

    const committeeSection = document.getElementById('committeeSection');

    const positionSelects = document.querySelectorAll('.position-select');

    const interviewNotice = document.getElementById('interviewNotice');


    // ======================================
    // SHOW OR HIDE COMMITTEE POSITIONS
    // ======================================

    function updateApplicationType() {

        if (!committeeSection) {
            return;
        }

        const isCommittee = committeeRadio.checked;

        committeeSection.style.display = isCommittee ? 'block' : 'none';

        positionSelects.forEach(function (select) {

            select.disabled = !isCommittee;

            if (!isCommittee) {
                select.value = '';
            }

        });

        updatePositionOptions();
        updateInterviewNotice();
    }


    // ======================================
    // CHECK INTERVIEW REQUIREMENT
    // ======================================

    function updateInterviewNotice() {

        if (!interviewNotice || !committeeRadio) {
            return;
        }

        let requiresInterview = false;

        positionSelects.forEach(function (select) {

            const selectedOption = select.options[select.selectedIndex];

            if (
                selectedOption &&
                selectedOption.dataset.interview === '1'
            ) {
                requiresInterview = true;
            }

        });

        interviewNotice.style.display =
            requiresInterview && committeeRadio.checked
                ? 'block'
                : 'none';
    }


    // ======================================
    // PREVENT DUPLICATE POSITION SELECTION
    // ======================================

    function updatePositionOptions() {

        const selectedValues = Array.from(positionSelects)
            .map(select => select.value)
            .filter(value => value !== '');

        positionSelects.forEach(function (select) {

            Array.from(select.options).forEach(function (option) {

                if (option.value === '') {
                    return;
                }

                const selectedInAnotherDropdown = selectedValues.some(function (value) {

                    return value === option.value && value !== select.value;

                });

                option.hidden = selectedInAnotherDropdown;

            });

        });

    }


    // ======================================
    // EVENT LISTENERS
    // ======================================

    if (memberRadio && committeeRadio) {

        memberRadio.addEventListener('change', updateApplicationType);

        committeeRadio.addEventListener('change', updateApplicationType);

        positionSelects.forEach(function (select) {

            select.addEventListener('change', function () {

                updatePositionOptions();
                updateInterviewNotice();

            });

        });

        updateApplicationType();

    }

});

</script>

</body>
</html>
