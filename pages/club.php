
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../php/functions.php';
require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/club_functions.php';
require_once __DIR__ . '/../php/club_queries.php';
require_once __DIR__ . '/../php/shared_functions.php';
require_once __DIR__ . '/../php/com_admin_funct.php';

// ======================================
// USER AND ADMIN CLUBS
// ======================================

$userId = $_SESSION['user_id'] ?? null;

if (!$userId) {
    header('Location: login.php');
    exit;
}

$adminClubs = getAdminClubs($pdo, $userId);

// ======================================
// CLUB ID
// ======================================

$clubId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$clubId || $clubId <= 0) {
    http_response_code(400);
    exit('Invalid club ID.');
}

// ======================================
// CHECK ADMIN ACCESS
// ======================================

$isClubAdmin = false;

foreach ($adminClubs as $adminClub) {
    if ((int)$adminClub['club_id'] === (int)$clubId) {
        $isClubAdmin = true;
        break;
    }
}

// ======================================
// LOAD CLUB DETAILS
// ======================================

$club = getClubById($pdo, $clubId);

if (!$club) {
    http_response_code(404);
    exit('Club not found.');
}

$socialLinks = getClubSocialLinks($pdo, $clubId);
$meetingSchedules = getClubMeetingSchedules($pdo, $clubId);

$meetingFrequency = $meetingSchedules[0]['meeting_frequency'] ?? '';

// ======================================
// LOAD CLUB IMAGE
// ======================================

$imageStmt = $pdo->prepare("
    SELECT
        image_id,
        storage_path,
        caption,
        is_primary
    FROM public.club_image
    WHERE club_id = :club_id
    ORDER BY
        is_primary DESC NULLS LAST,
        uploaded_at DESC,
        image_id DESC
    LIMIT 1
");

$imageStmt->execute([
    'club_id' => $clubId
]);

$clubImage = $imageStmt->fetch(PDO::FETCH_ASSOC);

// ======================================
// ACTIVITIES
// ======================================

$activities = getClubActivities($club['activities'] ?? '');

// ======================================
// CSRF TOKEN
// ======================================

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ======================================
// NAVIGATION
// ======================================

$from = $_GET['from'] ?? '';

if (!in_array($from, ['com-admin', 'clubs', ''], true)) {
    $from = '';
}

$adminClubIdForBack = filter_input(
    INPUT_GET,
    'admin_club_id',
    FILTER_VALIDATE_INT
);

$backUrl = 'homepage.php';
$backLabel = 'Back to Home';

if ($from === 'clubs') {

    $backUrl = 'club_page.php';
    $backLabel = 'Back to Clubs';

} elseif ($from === 'com-admin') {

    if (!$adminClubIdForBack || $adminClubIdForBack <= 0) {
        $adminClubIdForBack = $clubId;
    }

    $backUrl = 'com-admin.php?id=' . (int)$adminClubIdForBack;
    $backLabel = 'Back to Committee Admin';
}

// ======================================
// DISPLAY VALUES
// ======================================

$categoryName = $club['category_name'] ?? 'Uncategorised';

$categoryClass = 'category-' . strtolower(
    preg_replace('/[^a-zA-Z0-9]+/', '-', trim($categoryName))
);

$membershipFee = $club['membership_fee'] ?? null;
$feeCurrency = $club['fee_currency'] ?? 'BND';

if ($membershipFee === null || $membershipFee === '') {
    $feeDisplay = 'No membership fee';
} else {
    $feeDisplay = $feeCurrency . ' ' . number_format((float)$membershipFee, 2);
}

// ======================================
// SOCIAL MEDIA ICONS
// ======================================

$socialIcons = [
    'instagram' => 'fa-brands fa-instagram',
    'tiktok' => 'fa-brands fa-tiktok',
    'facebook' => 'fa-brands fa-facebook',
    'youtube' => 'fa-brands fa-youtube',
    'twitter' => 'fa-brands fa-x-twitter',
    'linkedin' => 'fa-brands fa-linkedin',
    'whatsapp' => 'fa-brands fa-whatsapp'
];

// ======================================
// MEETING OPTIONS
// ======================================

$meetingFrequencies = [
    'Once a week',
    'Twice a week',
    'Once every two weeks',
    'Once a month',
    'Once per semester',
    'Flexible'
];

$meetingDays = [
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday',
    'Sunday',
    'Flexible'
];

// ======================================
// FORMAT MEETING TIME
// ======================================

function formatMeetingTime(?string $time): string
{
    if (empty($time)) {
        return '';
    }

    $timestamp = strtotime($time);

    return $timestamp !== false
        ? date('g:i A', $timestamp)
        : '';
}

// ======================================
// GET HOUR, MINUTE AND PERIOD
// ======================================

function getMeetingTimeParts(?string $time): array
{
    if (empty($time)) {
        return [
            'hour' => '',
            'minute' => '',
            'period' => ''
        ];
    }

    $timestamp = strtotime($time);

    if ($timestamp === false) {
        return [
            'hour' => '',
            'minute' => '',
            'period' => ''
        ];
    }

    return [
        'hour' => date('g', $timestamp),
        'minute' => date('i', $timestamp),
        'period' => date('A', $timestamp)
    ];
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= escapeHTML($club['club_name']) ?> | ÜBuddy</title>

    <?php pageIcons(); ?>

    <link rel="stylesheet" href="../css/base.css">
    <link rel="stylesheet" href="../css/shared.css">
    <link rel="stylesheet" href="../css/club.css">

    <style>

        /* ======================================
           EDIT MODAL
        ====================================== */

        .edit-modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 9990;
            background: rgba(15, 30, 50, 0.65);
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .edit-modal-overlay.modal-visible {
            display: flex;
        }

        .edit-modal {
            background: #FFFFFF;
            width: 100%;
            max-width: 750px;
            max-height: 90vh;
            overflow-y: auto;
            border-radius: 14px;
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.2);
        }

        .edit-modal-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
            padding: 24px 28px;
            border-bottom: 1px solid #DCE5F1;
            position: sticky;
            top: 0;
            background: #FFFFFF;
            z-index: 2;
        }

        .edit-modal-header h2 {
            color: #172A46;
            font-size: 21px;
            margin: 0 0 5px;
        }

        .edit-modal-header p {
            color: #858D99;
            font-size: 13px;
            margin: 0;
        }

        .close-modal-button {
            border: none;
            background: transparent;
            color: #172A46;
            font-size: 30px;
            cursor: pointer;
            line-height: 1;
        }

        .edit-modal-body {
            padding: 25px 28px;
        }

        .edit-modal-body .form-group {
            display: flex;
            flex-direction: column;
            gap: 7px;
            margin-bottom: 20px;
        }

        .edit-modal-body .form-group:last-child {
            margin-bottom: 0;
        }

        .edit-modal-body label {
            color: #172A46;
            font-size: 14px;
            font-weight: 600;
        }

        .edit-modal-body input:not([type="file"]),
        .edit-modal-body textarea,
        .edit-modal-body select {
            width: 100%;
            padding: 11px 13px;
            border: 1px solid #C7D4E5;
            border-radius: 8px;
            background: #F8FAFD;
            color: #172A46;
            font-family: inherit;
            font-size: 14px;
            outline: none;
        }

        .edit-modal-body input:focus,
        .edit-modal-body textarea:focus,
        .edit-modal-body select:focus {
            border-color: #426FB1;
            box-shadow: 0 0 0 3px rgba(66, 111, 177, 0.12);
        }

        .edit-modal-body textarea {
            resize: vertical;
        }

        .edit-modal-body small,
        .form-help {
            color: #858D99;
            font-size: 12px;
        }

        .readonly-field {
            background: #EAF0F8 !important;
            color: #858D99 !important;
            cursor: not-allowed;
        }

        .edit-modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 12px;
            padding: 18px 28px 24px;
            border-top: 1px solid #DCE5F1;
            background: #FFFFFF;
        }

        .cancel-edit-button,
        .save-edit-button {
            padding: 11px 22px;
            border-radius: 8px;
            font-family: inherit;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
        }

        .cancel-edit-button {
            background: #EAF0F8;
            color: #172A46;
            border: 1px solid #C7D4E5;
        }

        .save-edit-button {
            background: #426FB1;
            color: #FFFFFF;
            border: none;
        }

        .save-edit-button:hover {
            background: #263F63;
        }

        .save-edit-button:disabled {
            opacity: 0.65;
            cursor: not-allowed;
        }

        /* ======================================
           IMAGE PREVIEW
        ====================================== */

        .club-modal-image-preview {
            width: 100%;
            max-width: 360px;
            height: 210px;
            border: 1px solid #C7D4E5;
            border-radius: 10px;
            overflow: hidden;
            background: #F8FAFD;
            cursor: pointer;
            padding: 0;
        }

        .club-modal-image-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .club-modal-image-placeholder {
            width: 100%;
            max-width: 360px;
            height: 210px;
            border: 1px dashed #AABBD1;
            border-radius: 10px;
            background: #F8FAFD;
            color: #858D99;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-direction: column;
            gap: 8px;
        }

        .club-modal-image-placeholder i {
            font-size: 30px;
        }

        .club-modal-image-field input[type="file"] {
            max-width: 100%;
            color: #172A46;
            font-size: 13px;
        }

        .club-image-upload-help {
            display: block;
            margin-top: 7px;
        }

        .club-modal-image-lightbox {
            position: fixed;
            inset: 0;
            z-index: 10000;
            background: rgba(0, 0, 0, 0.88);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 30px;
        }

        .club-modal-image-lightbox[hidden] {
            display: none !important;
        }

        .club-modal-image-lightbox img {
            max-width: 90%;
            max-height: 85vh;
            object-fit: contain;
            border-radius: 8px;
        }

        .club-modal-image-lightbox button {
            position: absolute;
            top: 20px;
            right: 30px;
            border: none;
            background: transparent;
            color: #FFFFFF;
            font-size: 38px;
            cursor: pointer;
        }

        /* ======================================
           MEETING SCHEDULE FORM
        ====================================== */

        .meeting-frequency-section {
            margin-bottom: 22px;
        }

        .meeting-frequency-section .form-group {
            margin-bottom: 0;
        }

        .meeting-schedule-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 8px;
        }

        .meeting-schedule-heading label {
            margin: 0;
        }

        .add-schedule-button {
            background: #EAF0F8;
            color: #172A46;
            border: 1px solid #C7D4E5;
            border-radius: 7px;
            padding: 8px 12px;
            font-family: inherit;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }

        .add-schedule-button:hover {
            background: #DCE7F5;
        }

        .meeting-schedule-intro {
            display: block;
            margin-bottom: 15px;
            line-height: 1.5;
        }

        .meeting-schedule-row {
            border: 1px solid #DCE5F1;
            background: #F8FAFD;
            border-radius: 10px;
            padding: 16px;
            margin-bottom: 14px;
        }

        .meeting-row-title {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 14px;
        }

        .meeting-row-title strong {
            color: #172A46;
            font-size: 14px;
        }

        .meeting-schedule-row .form-group {
            margin-bottom: 13px;
        }

        .meeting-schedule-row .form-group:last-child {
            margin-bottom: 0;
        }

        /* ======================================
           TIME INPUT FIELDS
        ====================================== */

        .schedule-time-fields {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        .schedule-time-fields .form-group {
            min-width: 0;
        }

        .time-input-fields {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 8px;
        }

        .time-input-fields input {
            min-width: 0;
            min-height: 42px;
            text-align: center;
            padding: 10px 8px !important;
        }

        .time-input-fields input::placeholder {
            color: #858D99;
            opacity: 1;
        }

        .time-field-hint {
            color: #858D99;
            font-size: 11px;
            line-height: 1.4;
        }

        .schedule-time-help {
            display: block;
            margin: -3px 0 13px;
            padding: 10px 12px;
            background: #EAF0F8;
            border-radius: 7px;
            color: #52657F;
            font-size: 12px;
            line-height: 1.5;
        }

        .schedule-duration {
            display: none;
            color: #426FB1;
            font-size: 12px;
            font-weight: 600;
            margin: -3px 0 13px;
        }

        .schedule-duration.visible {
            display: block;
        }

        .remove-schedule-button {
            background: #FCECEC;
            color: #B42318;
            border: none;
            border-radius: 7px;
            padding: 9px 12px;
            cursor: pointer;
            font-family: inherit;
            font-size: 12px;
            font-weight: 600;
            margin-top: 12px;
        }

        .remove-schedule-button:hover {
            background: #F7DADA;
        }

        /* ======================================
           SOCIAL MEDIA FORM
        ====================================== */

        .social-form-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 14px;
        }

        .add-social-button {
            background: #EAF0F8;
            color: #172A46;
            border: 1px solid #C7D4E5;
            border-radius: 7px;
            padding: 8px 12px;
            font-family: inherit;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }

        .add-social-button:hover {
            background: #DCE7F5;
        }

        .social-edit-labels,
        .social-edit-row {
            display: grid;
            grid-template-columns: 1fr 1fr 1.5fr auto;
            gap: 12px;
            align-items: end;
        }

        .social-edit-labels {
            padding: 0 15px 7px;
        }

        .social-edit-labels span {
            color: #172A46;
            font-size: 13px;
            font-weight: 600;
        }

        .social-edit-row {
            border: 1px solid #DCE5F1;
            background: #F8FAFD;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 12px;
        }

        .social-edit-row .form-group {
            margin: 0;
            min-width: 0;
        }

        .social-edit-row input,
        .social-edit-row select {
            min-width: 0;
        }

        .remove-social-button {
            background: #FCECEC;
            color: #B42318;
            border: none;
            border-radius: 7px;
            padding: 9px 12px;
            cursor: pointer;
            font-family: inherit;
            font-size: 12px;
            white-space: nowrap;
        }

        .remove-social-button:hover {
            background: #F7DADA;
        }

        /* ======================================
           FORM MESSAGES
        ====================================== */

        .club-modal-error {
            background: #FCECEC;
            color: #B42318;
            border: 1px solid #F3C6C6;
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 18px;
            font-size: 14px;
        }

        .club-modal-success {
            background: #E8F5EC;
            color: #267442;
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .meeting-schedule-item {
            padding: 12px 15px;
            margin-bottom: 10px;
            background: #F8FAFD;
            border: 1px solid #DCE5F1;
            border-radius: 8px;
        }

        .meeting-schedule-item p {
            margin: 3px 0;
        }

        .meeting-schedule-item .meeting-time-display {
            color: #52657F;
            font-size: 14px;
        }

        [hidden] {
            display: none !important;
        }

        @media (max-width: 700px) {

            .social-edit-labels {
                display: none;
            }

            .social-edit-row {
                grid-template-columns: 1fr;
                gap: 10px;
            }

            .remove-social-button {
                justify-self: start;
            }

        }

        @media (max-width: 600px) {

            .edit-modal-overlay {
                padding: 10px;
            }

            .edit-modal {
                max-height: 95vh;
            }

            .edit-modal-header,
            .edit-modal-body {
                padding: 18px;
            }

            .edit-modal-footer {
                padding: 15px 18px 18px;
            }

            .edit-modal-footer button {
                flex: 1;
            }

            .club-modal-image-preview,
            .club-modal-image-placeholder {
                max-width: 100%;
            }

            .schedule-time-fields {
                grid-template-columns: 1fr;
            }

        }

    </style>

</head>

<body>

<?php
pageHeader(
    $_SESSION['name'] ?? 'Student',
    $userId,
    $adminClubs
);
?>

<div class="sheet">

    <main class="page-content">

        <?php backLink($backUrl, $backLabel); ?>

        <div class="club-layout">

            <!-- CLUB INFORMATION -->

            <section class="club-information">

                <div class="club-heading">

                    <div>

                        <h1><?= escapeHTML($club['club_name']) ?></h1>

                        <p class="club-category category <?= escapeHTML($categoryClass) ?>">
                            <?= escapeHTML($categoryName) ?>
                        </p>

                    </div>

                    <?php if ($isClubAdmin): ?>

                        <button
                            type="button"
                            class="edit-club-button"
                            id="openEditModal"
                        >
                            <i class="fa-solid fa-pen"></i>
                            Edit Club Details
                        </button>

                    <?php endif; ?>

                </div>

                <?php if (isset($_GET['updated']) && $_GET['updated'] === '1'): ?>

                    <div class="club-modal-success">
                        Club details have been updated successfully.
                    </div>

                <?php endif; ?>

                <div class="club-circles">
                    <span></span>
                    <span></span>
                    <span></span>
                    <span></span>
                </div>

                <!-- ABOUT -->

                <div class="info-section">

                    <h2>About</h2>

                    <p>
                        <?= nl2br(escapeHTML(
                            $club['description'] ?: 'No description available yet.'
                        )) ?>
                    </p>

                </div>

                <!-- ACTIVITIES -->

                <div class="info-section">

                    <h2>Activities</h2>

                    <?php if (!empty($activities)): ?>

                        <ul>
                            <?php foreach ($activities as $activity): ?>
                                <li><?= escapeHTML($activity) ?></li>
                            <?php endforeach; ?>
                        </ul>

                    <?php else: ?>

                        <p>No activities listed yet.</p>

                    <?php endif; ?>

                </div>

                <!-- MEETING SCHEDULE -->

                <div class="info-section">

                    <h2>Meeting Schedule</h2>

                    <?php if (!empty($meetingSchedules)): ?>

                        <p>
                            <strong>
                                <?= escapeHTML($meetingFrequency) ?>
                            </strong>
                        </p>

                        <?php foreach ($meetingSchedules as $schedule): ?>

                            <div class="meeting-schedule-item">

                                <?php if (!empty($schedule['meeting_day'])): ?>

                                    <p>
                                        <strong>
                                            <?= escapeHTML($schedule['meeting_day']) ?>
                                        </strong>
                                    </p>

                                <?php endif; ?>

                                <?php if (
                                    !empty($schedule['start_time']) &&
                                    !empty($schedule['end_time'])
                                ): ?>

                                    <p class="meeting-time-display">
                                        <?= escapeHTML(formatMeetingTime($schedule['start_time'])) ?>
                                        –
                                        <?= escapeHTML(formatMeetingTime($schedule['end_time'])) ?>
                                    </p>

                                <?php elseif (($schedule['meeting_day'] ?? '') === 'Flexible'): ?>

                                    <p class="meeting-time-display">
                                        Time to be arranged
                                    </p>

                                <?php endif; ?>

                                <?php if (!empty($schedule['custom_schedule'])): ?>

                                    <p>
                                        <?= nl2br(escapeHTML($schedule['custom_schedule'])) ?>
                                    </p>

                                <?php endif; ?>

                            </div>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <p>Meeting schedule has not been added yet.</p>

                    <?php endif; ?>

                </div>

                <!-- EXPERIENCE REQUIREMENT -->

                <div class="info-section">

                    <h2>Experience Requirement</h2>

                    <p>
                        <?php

                        $hasExperienceRequirement = filter_var(
                            $club['exp_requirement'] ?? false,
                            FILTER_VALIDATE_BOOLEAN
                        );

                        if (!$hasExperienceRequirement) {

                            echo 'No experience required';

                        } elseif (!empty($club['exp_level'])) {

                            echo escapeHTML($club['exp_level']) . ' experience required';

                        } else {

                            echo 'Not specified';

                        }

                        ?>
                    </p>

                </div>

                <!-- MEMBERSHIP FEE -->

                <div class="info-section">

                    <h2>Fee</h2>

                    <p><?= escapeHTML($feeDisplay) ?></p>

                </div>

                <!-- SOCIAL MEDIA -->

                <?php if (!empty($socialLinks)): ?>

                    <div class="info-section">

                        <h2>Social Media</h2>

                        <div class="social-buttons">

                            <?php foreach ($socialLinks as $social): ?>

                                <?php

                                $platform = strtolower($social['platform']);

                                $socialIcon = $socialIcons[$platform]
                                    ?? 'fa-solid fa-link';

                                ?>

                                <a
                                    class="social-button"
                                    href="<?= escapeHTML($social['account_url']) ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >

                                    <i class="<?= escapeHTML($socialIcon) ?>"></i>

                                    <span class="social-button-text">

                                        <span class="social-platform">
                                            <?= escapeHTML(ucfirst($platform)) ?>
                                        </span>

                                        <?php if (!empty($social['social_media_name'])): ?>

                                            <span class="social-username">
                                                <?= escapeHTML($social['social_media_name']) ?>
                                            </span>

                                        <?php endif; ?>

                                    </span>

                                </a>

                            <?php endforeach; ?>

                        </div>

                    </div>

                <?php endif; ?>

            </section>

            <!-- CLUB SIDEBAR -->

            <aside class="club-sidebar">

                <div class="club-image club-image-sidebar">

                    <?php if (!empty($clubImage['storage_path'])): ?>

                        <img
                            src="../<?= escapeHTML($clubImage['storage_path']) ?>"
                            alt="<?= escapeHTML($club['club_name']) ?> Image"
                        >

                    <?php else: ?>

                        <span>Club Image</span>

                    <?php endif; ?>

                </div>

                <?php if (!$isClubAdmin): ?>

                    <a
                        href="club_registration_form.php?id=<?= (int)$clubId ?>"
                        class="join-button"
                    >
                        JOIN CLUB
                    </a>

                <?php endif; ?>

                <div class="contact-card">
                    <h2>Contact Information</h2>
                    <p>Contact information has not been added yet.</p>
                </div>

            </aside>

        </div>

        <!-- EDIT CLUB MODAL -->

        <?php if ($isClubAdmin): ?>

            <div
                class="edit-modal-overlay"
                id="editClubModal"
            >

                <div
                    class="edit-modal"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="editModalTitle"
                >

                    <div class="edit-modal-header">

                        <div>
                            <h2 id="editModalTitle">Edit Club Details</h2>
                            <p>Update your club's information.</p>
                        </div>

                        <button
                            type="button"
                            class="close-modal-button"
                            id="closeEditModal"
                            aria-label="Close"
                        >
                            &times;
                        </button>

                    </div>

                    <form
                        method="POST"
                        action="edit-club.php"
                        enctype="multipart/form-data"
                        id="editClubForm"
                    >

                        <input
                            type="hidden"
                            name="club_id"
                            value="<?= (int)$clubId ?>"
                        >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= escapeHTML($_SESSION['csrf_token']) ?>"
                        >

                        <input
                            type="hidden"
                            name="from"
                            value="<?= escapeHTML($from) ?>"
                        >

                        <input
                            type="hidden"
                            name="admin_club_id"
                            value="<?= (int)($adminClubIdForBack ?: $clubId) ?>"
                        >

                        <div class="edit-modal-body">

                            <!-- CLUB IMAGE -->

                            <div class="form-group club-modal-image-field">

                                <label>Club Image</label>

                                <p class="form-help">
                                    Upload a new image to replace the current club image.
                                </p>

                                <?php if (!empty($clubImage['storage_path'])): ?>

                                    <button
                                        type="button"
                                        class="club-modal-image-preview"
                                        id="clubModalImagePreviewButton"
                                    >

                                        <img
                                            src="../<?= escapeHTML($clubImage['storage_path']) ?>"
                                            id="clubModalImagePreview"
                                            alt="Current club image"
                                        >

                                    </button>

                                <?php else: ?>

                                    <button
                                        type="button"
                                        class="club-modal-image-preview"
                                        id="clubModalImagePreviewButton"
                                        hidden
                                    >

                                        <img
                                            src=""
                                            id="clubModalImagePreview"
                                            alt="Club image preview"
                                        >

                                    </button>

                                <?php endif; ?>

                                <div
                                    class="club-modal-image-placeholder"
                                    id="clubModalImagePlaceholder"
                                    <?= !empty($clubImage['storage_path']) ? 'hidden' : '' ?>
                                >
                                    <i class="fa-regular fa-image"></i>
                                    <span>No club image uploaded</span>
                                </div>

                                <input
                                    type="file"
                                    name="club_image"
                                    id="clubModalImageInput"
                                    accept="image/jpeg,image/png,image/webp"
                                >

                                <small class="club-image-upload-help">
                                    JPG, PNG or WebP. Maximum file size: 5 MB.
                                    Leave empty to keep the current image.
                                </small>

                            </div>

                            <!-- CLUB NAME -->

                            <div class="form-group">

                                <label for="club_name">Club Name</label>

                                <input
                                    type="text"
                                    id="club_name"
                                    name="club_name"
                                    value="<?= escapeHTML($club['club_name']) ?>"
                                    required
                                >

                            </div>

                            <!-- CATEGORY -->

                            <div class="form-group">

                                <label for="club_category">Club Category</label>

                                <input
                                    type="text"
                                    id="club_category"
                                    class="readonly-field"
                                    value="<?= escapeHTML($categoryName) ?>"
                                    readonly
                                >

                                <small>
                                    Committee Admins cannot change the club category.
                                </small>

                            </div>

                            <!-- DESCRIPTION -->

                            <div class="form-group">

                                <label for="description">About</label>

                                <textarea
                                    id="description"
                                    name="description"
                                    rows="4"
                                ><?= escapeHTML($club['description'] ?? '') ?></textarea>

                            </div>

                            <!-- ACTIVITIES -->

                            <div class="form-group">

                                <label for="activities">Activities</label>

                                <textarea
                                    id="activities"
                                    name="activities"
                                    rows="4"
                                    placeholder="Enter each activity on a new line"
                                ><?= escapeHTML($club['activities'] ?? '') ?></textarea>

                                <small>
                                    Enter each activity on a separate line.
                                </small>

                            </div>

                            <!-- MEETING FREQUENCY -->

                            <div class="meeting-frequency-section">

                                <div class="form-group">

                                    <label for="meeting_frequency">
                                        Meeting Frequency
                                    </label>

                                    <select
                                        id="meeting_frequency"
                                        name="meeting_frequency"
                                    >

                                        <option value="">
                                            Select frequency
                                        </option>

                                        <?php foreach ($meetingFrequencies as $frequency): ?>

                                            <option
                                                value="<?= escapeHTML($frequency) ?>"
                                                <?= $meetingFrequency === $frequency ? 'selected' : '' ?>
                                            >
                                                <?= escapeHTML($frequency) ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                    <small>
                                        Select how often the club usually meets.
                                        This frequency applies to all the schedules below.
                                    </small>

                                </div>

                            </div>

                            <!-- MEETING DAYS AND TIMES -->

                            <div class="form-group">

                                <div class="meeting-schedule-heading">

                                    <label>Meeting Days and Times</label>

                                    <button
                                        type="button"
                                        class="add-schedule-button"
                                        id="addMeetingSchedule"
                                    >
                                        + Add Schedule
                                    </button>

                                </div>

                                <small class="meeting-schedule-intro">
                                    Add each regular meeting separately. Enter the hour,
                                    minute and AM/PM for its start and end times.
                                </small>

                                <div id="meetingSchedulesContainer">

                                    <?php if (!empty($meetingSchedules)): ?>

                                        <?php foreach ($meetingSchedules as $index => $schedule): ?>

                                            <?php

                                            $startParts = getMeetingTimeParts(
                                                $schedule['start_time'] ?? null
                                            );

                                            $endParts = getMeetingTimeParts(
                                                $schedule['end_time'] ?? null
                                            );

                                            ?>

                                            <div class="meeting-schedule-row">

                                                <div class="meeting-row-title">
                                                    <strong class="meeting-row-number">
                                                        Meeting <?= (int)$index + 1 ?>
                                                    </strong>
                                                </div>

                                                <input
                                                    type="hidden"
                                                    name="meeting_schedules[<?= (int)$index ?>][meeting_frequency]"
                                                    class="schedule-frequency-value"
                                                    value="<?= escapeHTML($meetingFrequency) ?>"
                                                >

                                                <div class="form-group">

                                                    <label>Meeting Day</label>

                                                    <select
                                                        name="meeting_schedules[<?= (int)$index ?>][meeting_day]"
                                                        class="meeting-day"
                                                    >

                                                        <option value="">
                                                            Select day
                                                        </option>

                                                        <?php foreach ($meetingDays as $day): ?>

                                                            <option
                                                                value="<?= escapeHTML($day) ?>"
                                                                <?= ($schedule['meeting_day'] ?? '') === $day ? 'selected' : '' ?>
                                                            >
                                                                <?= escapeHTML($day) ?>
                                                            </option>

                                                        <?php endforeach; ?>

                                                    </select>

                                                </div>

                                                <!-- START AND END TIME -->

                                                <div class="schedule-time-fields">

                                                    <div class="form-group">

                                                        <label>Starts at</label>

                                                        <div class="time-input-fields">

                                                            <input
                                                                type="number"
                                                                class="meeting-start-hour"
                                                                min="1"
                                                                max="12"
                                                                step="1"
                                                                placeholder="Hour"
                                                                aria-label="Start hour"
                                                                value="<?= escapeHTML($startParts['hour']) ?>"
                                                            >

                                                            <input
                                                                type="number"
                                                                class="meeting-start-minute"
                                                                min="0"
                                                                max="59"
                                                                step="1"
                                                                placeholder="Min"
                                                                aria-label="Start minute"
                                                                value="<?= escapeHTML($startParts['minute']) ?>"
                                                            >

                                                            <input
                                                                type="text"
                                                                class="meeting-start-period"
                                                                maxlength="2"
                                                                placeholder="AM/PM"
                                                                aria-label="Start AM or PM"
                                                                value="<?= escapeHTML($startParts['period']) ?>"
                                                            >

                                                        </div>

                                                        <input
                                                            type="hidden"
                                                            name="meeting_schedules[<?= (int)$index ?>][start_time]"
                                                            class="meeting-start-time"
                                                            value="<?= escapeHTML(substr($schedule['start_time'] ?? '', 0, 5)) ?>"
                                                        >

                                                        <small class="time-field-hint">
                                                            Enter hour (1–12), minute (0–59), and AM or PM.
                                                        </small>

                                                    </div>

                                                    <div class="form-group">

                                                        <label>Ends at</label>

                                                        <div class="time-input-fields">

                                                            <input
                                                                type="number"
                                                                class="meeting-end-hour"
                                                                min="1"
                                                                max="12"
                                                                step="1"
                                                                placeholder="Hour"
                                                                aria-label="End hour"
                                                                value="<?= escapeHTML($endParts['hour']) ?>"
                                                            >

                                                            <input
                                                                type="number"
                                                                class="meeting-end-minute"
                                                                min="0"
                                                                max="59"
                                                                step="1"
                                                                placeholder="Min"
                                                                aria-label="End minute"
                                                                value="<?= escapeHTML($endParts['minute']) ?>"
                                                            >

                                                            <input
                                                                type="text"
                                                                class="meeting-end-period"
                                                                maxlength="2"
                                                                placeholder="AM/PM"
                                                                aria-label="End AM or PM"
                                                                value="<?= escapeHTML($endParts['period']) ?>"
                                                            >

                                                        </div>

                                                        <input
                                                            type="hidden"
                                                            name="meeting_schedules[<?= (int)$index ?>][end_time]"
                                                            class="meeting-end-time"
                                                            value="<?= escapeHTML(substr($schedule['end_time'] ?? '', 0, 5)) ?>"
                                                        >

                                                        <small class="time-field-hint">
                                                            Enter hour (1–12), minute (0–59), and AM or PM.
                                                        </small>

                                                    </div>

                                                </div>

                                                <small class="schedule-time-help">
                                                    Enter the meeting's start and end times.
                                                </small>

                                                <p class="schedule-duration"></p>

                                                <div class="form-group">

                                                    <label>Additional Details (Optional)</label>

                                                    <textarea
                                                        name="meeting_schedules[<?= (int)$index ?>][custom_schedule]"
                                                        rows="2"
                                                        placeholder="e.g. Meetings depend on members' availability."
                                                    ><?= escapeHTML($schedule['custom_schedule'] ?? '') ?></textarea>

                                                </div>

                                                <button
                                                    type="button"
                                                    class="remove-schedule-button"
                                                >
                                                    Remove Schedule
                                                </button>

                                            </div>

                                        <?php endforeach; ?>

                                    <?php else: ?>

                                        <div class="meeting-schedule-row">

                                            <div class="meeting-row-title">
                                                <strong class="meeting-row-number">Meeting 1</strong>
                                            </div>

                                            <input
                                                type="hidden"
                                                name="meeting_schedules[0][meeting_frequency]"
                                                class="schedule-frequency-value"
                                                value=""
                                            >

                                            <div class="form-group">

                                                <label>Meeting Day</label>

                                                <select
                                                    name="meeting_schedules[0][meeting_day]"
                                                    class="meeting-day"
                                                >

                                                    <option value="">Select day</option>

                                                    <?php foreach ($meetingDays as $day): ?>

                                                        <option value="<?= escapeHTML($day) ?>">
                                                            <?= escapeHTML($day) ?>
                                                        </option>

                                                    <?php endforeach; ?>

                                                </select>

                                            </div>

                                            <div class="schedule-time-fields">

                                                <div class="form-group">

                                                    <label>Starts at</label>

                                                    <div class="time-input-fields">

                                                        <input
                                                            type="number"
                                                            class="meeting-start-hour"
                                                            min="1"
                                                            max="12"
                                                            step="1"
                                                            placeholder="Hour"
                                                            aria-label="Start hour"
                                                        >

                                                        <input
                                                            type="number"
                                                            class="meeting-start-minute"
                                                            min="0"
                                                            max="59"
                                                            step="1"
                                                            placeholder="Min"
                                                            aria-label="Start minute"
                                                        >

                                                        <input
                                                            type="text"
                                                            class="meeting-start-period"
                                                            maxlength="2"
                                                            placeholder="AM/PM"
                                                            aria-label="Start AM or PM"
                                                        >

                                                    </div>

                                                    <input
                                                        type="hidden"
                                                        name="meeting_schedules[0][start_time]"
                                                        class="meeting-start-time"
                                                    >

                                                    <small class="time-field-hint">
                                                        Enter hour (1–12), minute (0–59), and AM or PM.
                                                    </small>

                                                </div>

                                                <div class="form-group">

                                                    <label>Ends at</label>

                                                    <div class="time-input-fields">

                                                        <input
                                                            type="number"
                                                            class="meeting-end-hour"
                                                            min="1"
                                                            max="12"
                                                            step="1"
                                                            placeholder="Hour"
                                                            aria-label="End hour"
                                                        >

                                                        <input
                                                            type="number"
                                                            class="meeting-end-minute"
                                                            min="0"
                                                            max="59"
                                                            step="1"
                                                            placeholder="Min"
                                                            aria-label="End minute"
                                                        >

                                                        <input
                                                            type="text"
                                                            class="meeting-end-period"
                                                            maxlength="2"
                                                            placeholder="AM/PM"
                                                            aria-label="End AM or PM"
                                                        >

                                                    </div>

                                                    <input
                                                        type="hidden"
                                                        name="meeting_schedules[0][end_time]"
                                                        class="meeting-end-time"
                                                    >

                                                    <small class="time-field-hint">
                                                        Enter hour (1–12), minute (0–59), and AM or PM.
                                                    </small>

                                                </div>

                                            </div>

                                            <small class="schedule-time-help">
                                                Both times are required for a specific day.
                                                Select Flexible if the meeting time is not fixed.
                                            </small>

                                            <p class="schedule-duration"></p>

                                            <div class="form-group">

                                                <label>Additional Details (Optional)</label>

                                                <textarea
                                                    name="meeting_schedules[0][custom_schedule]"
                                                    rows="2"
                                                    placeholder="e.g. Meetings depend on members' availability."
                                                ></textarea>

                                            </div>

                                            <button
                                                type="button"
                                                class="remove-schedule-button"
                                            >
                                                Remove Schedule
                                            </button>

                                        </div>

                                    <?php endif; ?>

                                </div>

                            </div>

                            <!-- EXPERIENCE REQUIREMENT -->

                            <div class="form-group">

                                <label for="exp_requirement">
                                    Experience Requirement
                                </label>

                                <select
                                    id="exp_requirement"
                                    name="exp_requirement"
                                    required
                                >

                                    <option
                                        value="none"
                                        <?= (
                                            empty($club['exp_requirement']) ||
                                            empty($club['exp_level'])
                                        ) ? 'selected' : '' ?>
                                    >
                                        No experience required
                                    </option>

                                    <option
                                        value="Basic"
                                        <?= ($club['exp_level'] ?? '') === 'Basic' ? 'selected' : '' ?>
                                    >
                                        Basic experience required
                                    </option>

                                    <option
                                        value="Intermediate"
                                        <?= ($club['exp_level'] ?? '') === 'Intermediate' ? 'selected' : '' ?>
                                    >
                                        Intermediate experience required
                                    </option>

                                    <option
                                        value="Advanced"
                                        <?= ($club['exp_level'] ?? '') === 'Advanced' ? 'selected' : '' ?>
                                    >
                                        Advanced experience required
                                    </option>

                                </select>

                            </div>

                            <!-- MEMBERSHIP FEE -->

                            <div class="form-group">

                                <label>Membership Fee</label>

                                <div class="fee-fields">

                                    <input
                                        type="number"
                                        name="membership_fee"
                                        min="0"
                                        step="0.01"
                                        value="<?= escapeHTML($club['membership_fee'] ?? '') ?>"
                                        placeholder="0.00"
                                    >

                                    <input
                                        type="text"
                                        name="fee_currency"
                                        maxlength="3"
                                        value="<?= escapeHTML($club['fee_currency'] ?? 'BND') ?>"
                                        placeholder="BND"
                                    >

                                </div>

                            </div>

                            <!-- SOCIAL MEDIA -->

                            <div class="form-group">

                                <div class="social-form-heading">

                                    <label>Social Media Links</label>

                                    <button
                                        type="button"
                                        class="add-social-button"
                                        id="addSocialLink"
                                    >
                                        + Add Link
                                    </button>

                                </div>

                                <?php

                                $platforms = [
                                    'instagram',
                                    'tiktok',
                                    'facebook',
                                    'youtube',
                                    'twitter',
                                    'linkedin',
                                    'whatsapp'
                                ];

                                ?>

                                <div class="social-edit-labels">
                                    <span>Platform</span>
                                    <span>Account Name</span>
                                    <span>Account URL</span>
                                    <span></span>
                                </div>

                                <div id="socialLinksContainer">

                                    <?php foreach ($socialLinks as $index => $social): ?>

                                        <div class="social-edit-row">

                                            <div class="form-group">

                                                <select
                                                    name="social_links[<?= (int)$index ?>][platform]"
                                                    aria-label="Social media platform"
                                                >

                                                    <option value="">
                                                        Select platform
                                                    </option>

                                                    <?php foreach ($platforms as $platform): ?>

                                                        <option
                                                            value="<?= escapeHTML($platform) ?>"
                                                            <?= strtolower($social['platform']) === $platform ? 'selected' : '' ?>
                                                        >
                                                            <?= escapeHTML(ucfirst($platform)) ?>
                                                        </option>

                                                    <?php endforeach; ?>

                                                </select>

                                            </div>

                                            <div class="form-group">

                                                <input
                                                    type="text"
                                                    name="social_links[<?= (int)$index ?>][social_media_name]"
                                                    value="<?= escapeHTML($social['social_media_name'] ?? '') ?>"
                                                    placeholder="@username"
                                                    aria-label="Account name"
                                                >

                                            </div>

                                            <div class="form-group">

                                                <input
                                                    type="url"
                                                    name="social_links[<?= (int)$index ?>][account_url]"
                                                    value="<?= escapeHTML($social['account_url'] ?? '') ?>"
                                                    placeholder="https://..."
                                                    aria-label="Account URL"
                                                >

                                            </div>

                                            <button
                                                type="button"
                                                class="remove-social-button"
                                            >
                                                Remove
                                            </button>

                                        </div>

                                    <?php endforeach; ?>

                                </div>

                                <small>
                                    Add the social media accounts your club uses.
                                </small>

                            </div>

                        </div>

                        <!-- MODAL FOOTER -->

                        <div class="edit-modal-footer">

                            <button
                                type="button"
                                class="cancel-edit-button"
                                id="cancelEdit"
                            >
                                Cancel
                            </button>

                            <button
                                type="submit"
                                class="save-edit-button"
                            >
                                Save Changes
                            </button>

                        </div>

                    </form>

                </div>

            </div>

            <!-- IMAGE LIGHTBOX -->

            <div
                class="club-modal-image-lightbox"
                id="clubModalImageLightbox"
                hidden
            >

                <button
                    type="button"
                    id="closeClubModalImageLightbox"
                    aria-label="Close image"
                >
                    &times;
                </button>

                <img
                    src=""
                    id="clubModalLightboxImage"
                    alt="Enlarged club image"
                >

            </div>

        <?php endif; ?>

    </main>

</div>

<?php pageFooter(); ?>


<script>

// ======================================
// EDIT CLUB MODAL
// ======================================

const editModal = document.getElementById('editClubModal');

const openEditModalButton = document.getElementById('openEditModal');
const closeEditModalButton = document.getElementById('closeEditModal');
const cancelEditButton = document.getElementById('cancelEdit');

function openClubEditModal() {

    if (!editModal) return;

    editModal.classList.add('modal-visible');
    document.body.style.overflow = 'hidden';

}

function closeClubEditModal() {

    if (!editModal) return;

    editModal.classList.remove('modal-visible');
    document.body.style.overflow = '';

}

if (openEditModalButton) {
    openEditModalButton.addEventListener('click', openClubEditModal);
}

if (closeEditModalButton) {
    closeEditModalButton.addEventListener('click', closeClubEditModal);
}

if (cancelEditButton) {
    cancelEditButton.addEventListener('click', closeClubEditModal);
}

if (editModal) {

    editModal.addEventListener('click', function(event) {

        if (event.target === editModal) {
            closeClubEditModal();
        }

    });

}


// ======================================
// IMAGE PREVIEW
// ======================================

const clubModalImageInput = document.getElementById('clubModalImageInput');

const clubModalImagePreviewButton = document.getElementById(
    'clubModalImagePreviewButton'
);

const clubModalImagePreview = document.getElementById(
    'clubModalImagePreview'
);

const clubModalImagePlaceholder = document.getElementById(
    'clubModalImagePlaceholder'
);

if (
    clubModalImageInput &&
    clubModalImagePreviewButton &&
    clubModalImagePreview
) {

    clubModalImageInput.addEventListener('change', function() {

        const file = this.files[0];

        if (!file) return;

        const allowedTypes = [
            'image/jpeg',
            'image/png',
            'image/webp'
        ];

        if (!allowedTypes.includes(file.type)) {
            alert('Please select a JPG, PNG or WebP image.');
            this.value = '';
            return;
        }

        if (file.size > 5 * 1024 * 1024) {
            alert('The image must not exceed 5 MB.');
            this.value = '';
            return;
        }

        const reader = new FileReader();

        reader.onload = function(event) {

            clubModalImagePreview.src = event.target.result;

            clubModalImagePreviewButton.hidden = false;

            if (clubModalImagePlaceholder) {
                clubModalImagePlaceholder.hidden = true;
            }

        };

        reader.readAsDataURL(file);

    });

}


// ======================================
// IMAGE LIGHTBOX
// ======================================

const clubModalImageLightbox = document.getElementById(
    'clubModalImageLightbox'
);

const clubModalLightboxImage = document.getElementById(
    'clubModalLightboxImage'
);

const closeClubModalImageLightboxButton = document.getElementById(
    'closeClubModalImageLightbox'
);

function openClubImageLightbox(imageSource) {

    if (
        !clubModalImageLightbox ||
        !clubModalLightboxImage ||
        !imageSource
    ) {
        return;
    }

    clubModalLightboxImage.src = imageSource;
    clubModalImageLightbox.hidden = false;

    document.body.style.overflow = 'hidden';

}

function closeClubImageLightbox() {

    if (!clubModalImageLightbox) return;

    clubModalImageLightbox.hidden = true;

    if (clubModalLightboxImage) {
        clubModalLightboxImage.src = '';
    }

    if (editModal && editModal.classList.contains('modal-visible')) {
        document.body.style.overflow = 'hidden';
    } else {
        document.body.style.overflow = '';
    }

}

if (clubModalImagePreviewButton && clubModalImagePreview) {

    clubModalImagePreviewButton.addEventListener('click', function() {

        openClubImageLightbox(clubModalImagePreview.src);

    });

}

const clubSidebarImage = document.querySelector(
    '.club-image-sidebar img'
);

if (clubSidebarImage) {

    clubSidebarImage.style.cursor = 'pointer';

    clubSidebarImage.addEventListener('click', function() {

        openClubImageLightbox(this.src);

    });

}

if (closeClubModalImageLightboxButton) {

    closeClubModalImageLightboxButton.addEventListener(
        'click',
        closeClubImageLightbox
    );

}

if (clubModalImageLightbox) {

    clubModalImageLightbox.addEventListener('click', function(event) {

        if (event.target === clubModalImageLightbox) {
            closeClubImageLightbox();
        }

    });

}


// ======================================
// MEETING SCHEDULES
// ======================================

const meetingSchedulesContainer = document.getElementById(
    'meetingSchedulesContainer'
);

const addMeetingScheduleButton = document.getElementById(
    'addMeetingSchedule'
);

const meetingFrequencySelect = document.getElementById(
    'meeting_frequency'
);

let meetingScheduleIndex = 0;


// ======================================
// CONVERT 12-HOUR TIME TO 24-HOUR TIME
// ======================================

function convertTo24Hour(hour, minute, period) {

    hour = String(hour).trim();
    minute = String(minute).trim();
    period = String(period).trim().toUpperCase();

    if (hour === '' || minute === '' || period === '') {
        return '';
    }

    const numericHour = Number(hour);
    const numericMinute = Number(minute);

    if (
        !Number.isInteger(numericHour) ||
        numericHour < 1 ||
        numericHour > 12
    ) {
        return '';
    }

    if (
        !Number.isInteger(numericMinute) ||
        numericMinute < 0 ||
        numericMinute > 59
    ) {
        return '';
    }

    if (period !== 'AM' && period !== 'PM') {
        return '';
    }

    let convertedHour = numericHour;

    if (period === 'AM') {

        if (convertedHour === 12) {
            convertedHour = 0;
        }

    } else {

        if (convertedHour !== 12) {
            convertedHour += 12;
        }

    }

    return String(convertedHour).padStart(2, '0') +
        ':' +
        String(numericMinute).padStart(2, '0');

}


// ======================================
// CHECK WHETHER TIME INPUTS ARE EMPTY
// ======================================

function isTimeInputEmpty(row, type) {

    const hour = row.querySelector(
        '.meeting-' + type + '-hour'
    )?.value.trim() ?? '';

    const minute = row.querySelector(
        '.meeting-' + type + '-minute'
    )?.value.trim() ?? '';

    const period = row.querySelector(
        '.meeting-' + type + '-period'
    )?.value.trim() ?? '';

    return hour === '' && minute === '' && period === '';

}


// ======================================
// CHECK WHETHER TIME INPUTS ARE COMPLETE
// ======================================

function isTimeInputComplete(row, type) {

    const hour = row.querySelector(
        '.meeting-' + type + '-hour'
    )?.value.trim() ?? '';

    const minute = row.querySelector(
        '.meeting-' + type + '-minute'
    )?.value.trim() ?? '';

    const period = row.querySelector(
        '.meeting-' + type + '-period'
    )?.value.trim().toUpperCase() ?? '';

    return (
        hour !== '' &&
        minute !== '' &&
        period !== '' &&
        convertTo24Hour(hour, minute, period) !== ''
    );

}


// ======================================
// SYNCHRONISE TIME INPUTS
// ======================================

function syncMeetingTime(row, type) {

    const hourInput = row.querySelector(
        '.meeting-' + type + '-hour'
    );

    const minuteInput = row.querySelector(
        '.meeting-' + type + '-minute'
    );

    const periodInput = row.querySelector(
        '.meeting-' + type + '-period'
    );

    const hiddenInput = row.querySelector(
        '.meeting-' + type + '-time'
    );

    if (
        !hourInput ||
        !minuteInput ||
        !periodInput ||
        !hiddenInput
    ) {
        return '';
    }

    periodInput.value = periodInput.value.toUpperCase();

    const convertedTime = convertTo24Hour(
        hourInput.value,
        minuteInput.value,
        periodInput.value
    );

    hiddenInput.value = convertedTime;

    return convertedTime;

}


// ======================================
// FORMAT TIME FOR DURATION DISPLAY
// ======================================

function getMinutesFromTime(timeValue) {

    if (!timeValue || !timeValue.includes(':')) {
        return null;
    }

    const [hours, minutes] = timeValue.split(':').map(Number);

    return (hours * 60) + minutes;

}

function formatDuration(totalMinutes) {

    const hours = Math.floor(totalMinutes / 60);
    const minutes = totalMinutes % 60;

    const parts = [];

    if (hours > 0) {
        parts.push(hours + (hours === 1 ? ' hour' : ' hours'));
    }

    if (minutes > 0) {
        parts.push(minutes + (minutes === 1 ? ' minute' : ' minutes'));
    }

    return parts.join(' ');

}


// ======================================
// UPDATE TIME HELP AND DURATION
// ======================================

function updateMeetingTimeRow(row) {

    if (!row) return;

    const daySelect = row.querySelector('.meeting-day');

    const startTime = syncMeetingTime(row, 'start');
    const endTime = syncMeetingTime(row, 'end');

    const helpText = row.querySelector('.schedule-time-help');
    const durationText = row.querySelector('.schedule-duration');

    if (!daySelect) {
        return;
    }

    const selectedDay = daySelect.value;
    const isFlexible = selectedDay === 'Flexible';

    if (helpText) {

        if (isFlexible) {

            helpText.textContent =
                'This meeting does not have a fixed day or time. You can leave both time fields empty, or enter both if the time is known.';

        } else if (selectedDay === '') {

            helpText.textContent =
                'Select a meeting day first. Both start and end times are required for a specific day.';

        } else {

            helpText.textContent =
                'Enter when the meeting starts and when it finishes on ' +
                selectedDay +
                '. Both times are required.';

        }

    }

    // UPDATE DURATION

    if (durationText) {

        const startMinutes = getMinutesFromTime(startTime);
        const endMinutes = getMinutesFromTime(endTime);

        if (
            startMinutes !== null &&
            endMinutes !== null &&
            endMinutes > startMinutes
        ) {

            durationText.textContent =
                'Meeting duration: ' +
                formatDuration(endMinutes - startMinutes);

            durationText.classList.add('visible');

        } else {

            durationText.textContent = '';
            durationText.classList.remove('visible');

        }

    }

}


// ======================================
// UPDATE ALL MEETING ROWS
// ======================================

function updateAllMeetingRows() {

    if (!meetingSchedulesContainer) return;

    meetingSchedulesContainer.querySelectorAll(
        '.meeting-schedule-row'
    ).forEach(updateMeetingTimeRow);

}


// ======================================
// UPDATE MEETING ROW NUMBERS
// ======================================

function updateMeetingRowNumbers() {

    if (!meetingSchedulesContainer) return;

    const rows = meetingSchedulesContainer.querySelectorAll(
        '.meeting-schedule-row'
    );

    rows.forEach((row, index) => {

        const numberLabel = row.querySelector('.meeting-row-number');

        if (numberLabel) {
            numberLabel.textContent = 'Meeting ' + (index + 1);
        }

    });

}


// ======================================
// FIND NEXT AVAILABLE SCHEDULE INDEX
// ======================================

if (meetingSchedulesContainer) {

    const existingSchedules = meetingSchedulesContainer.querySelectorAll(
        '.meeting-schedule-row'
    );

    existingSchedules.forEach(row => {

        const input = row.querySelector(
            '[name*="[meeting_day]"]'
        );

        if (!input) return;

        const match = input.name.match(
            /meeting_schedules\[(\d+)\]/
        );

        if (match) {

            meetingScheduleIndex = Math.max(
                meetingScheduleIndex,
                Number(match[1]) + 1
            );

        }

    });

}


// ======================================
// UPDATE SHARED FREQUENCY
// ======================================

function updateScheduleFrequencies() {

    if (!meetingSchedulesContainer || !meetingFrequencySelect) {
        return;
    }

    const frequency = meetingFrequencySelect.value;

    const frequencyInputs = meetingSchedulesContainer.querySelectorAll(
        '.schedule-frequency-value'
    );

    frequencyInputs.forEach(input => {
        input.value = frequency;
    });

}

if (meetingFrequencySelect) {

    meetingFrequencySelect.addEventListener(
        'change',
        updateScheduleFrequencies
    );

}


// ======================================
// INITIALISE EXISTING MEETING ROWS
// ======================================

function initialiseMeetingRow(row) {

    const daySelect = row.querySelector('.meeting-day');

    const timeInputs = row.querySelectorAll(
        '.time-input-fields input'
    );

    if (daySelect) {

        daySelect.addEventListener('change', function() {
            updateMeetingTimeRow(row);
        });

    }

    timeInputs.forEach(input => {

        input.addEventListener('input', function() {
            updateMeetingTimeRow(row);
        });

        input.addEventListener('change', function() {
            updateMeetingTimeRow(row);
        });

        // Keep AM/PM uppercase while typing.
        if (input.classList.contains('meeting-start-period') ||
            input.classList.contains('meeting-end-period')) {

            input.addEventListener('input', function() {
                const cursorPosition = this.selectionStart;

                this.value = this.value.toUpperCase();

                this.setSelectionRange(cursorPosition, cursorPosition);
            });

        }

    });

    updateMeetingTimeRow(row);

}

if (meetingSchedulesContainer) {

    meetingSchedulesContainer.querySelectorAll(
        '.meeting-schedule-row'
    ).forEach(initialiseMeetingRow);

}


// ======================================
// ADD NEW MEETING SCHEDULE
// ======================================

if (addMeetingScheduleButton && meetingSchedulesContainer) {

    addMeetingScheduleButton.addEventListener('click', function() {

        const index = meetingScheduleIndex;

        const row = document.createElement('div');

        row.className = 'meeting-schedule-row';

        row.innerHTML = `

            <div class="meeting-row-title">
                <strong class="meeting-row-number">
                    Meeting
                </strong>
            </div>

            <input
                type="hidden"
                name="meeting_schedules[${index}][meeting_frequency]"
                class="schedule-frequency-value"
                value="${meetingFrequencySelect ? meetingFrequencySelect.value : ''}"
            >

            <div class="form-group">

                <label>Meeting Day</label>

                <select
                    name="meeting_schedules[${index}][meeting_day]"
                    class="meeting-day"
                >

                    <option value="">Select day</option>
                    <option value="Monday">Monday</option>
                    <option value="Tuesday">Tuesday</option>
                    <option value="Wednesday">Wednesday</option>
                    <option value="Thursday">Thursday</option>
                    <option value="Friday">Friday</option>
                    <option value="Saturday">Saturday</option>
                    <option value="Sunday">Sunday</option>
                    <option value="Flexible">Flexible</option>

                </select>

            </div>

            <div class="schedule-time-fields">

                <div class="form-group">

                    <label>Starts at</label>

                    <div class="time-input-fields">

                        <input
                            type="number"
                            class="meeting-start-hour"
                            min="1"
                            max="12"
                            step="1"
                            placeholder="Hour"
                            aria-label="Start hour"
                        >

                        <input
                            type="number"
                            class="meeting-start-minute"
                            min="0"
                            max="59"
                            step="1"
                            placeholder="Min"
                            aria-label="Start minute"
                        >

                        <input
                            type="text"
                            class="meeting-start-period"
                            maxlength="2"
                            placeholder="AM/PM"
                            aria-label="Start AM or PM"
                        >

                    </div>

                    <input
                        type="hidden"
                        name="meeting_schedules[${index}][start_time]"
                        class="meeting-start-time"
                    >

                    <small class="time-field-hint">
                        Enter hour (1–12), minute (0–59), and AM or PM.
                    </small>

                </div>

                <div class="form-group">

                    <label>Ends at</label>

                    <div class="time-input-fields">

                        <input
                            type="number"
                            class="meeting-end-hour"
                            min="1"
                            max="12"
                            step="1"
                            placeholder="Hour"
                            aria-label="End hour"
                        >

                        <input
                            type="number"
                            class="meeting-end-minute"
                            min="0"
                            max="59"
                            step="1"
                            placeholder="Min"
                            aria-label="End minute"
                        >

                        <input
                            type="text"
                            class="meeting-end-period"
                            maxlength="2"
                            placeholder="AM/PM"
                            aria-label="End AM or PM"
                        >

                    </div>

                    <input
                        type="hidden"
                        name="meeting_schedules[${index}][end_time]"
                        class="meeting-end-time"
                    >

                    <small class="time-field-hint">
                        Enter hour (1–12), minute (0–59), and AM or PM.
                    </small>

                </div>

            </div>

            <small class="schedule-time-help">
                Both times are required for a specific day.
                Select Flexible if the meeting time is not fixed.
            </small>

            <p class="schedule-duration"></p>

            <div class="form-group">

                <label>Additional Details (Optional)</label>

                <textarea
                    name="meeting_schedules[${index}][custom_schedule]"
                    rows="2"
                    placeholder="e.g. Meetings depend on members' availability."
                ></textarea>

            </div>

            <button
                type="button"
                class="remove-schedule-button"
            >
                Remove Schedule
            </button>

        `;

        meetingSchedulesContainer.appendChild(row);

        meetingScheduleIndex++;

        initialiseMeetingRow(row);

        updateScheduleFrequencies();
        updateMeetingRowNumbers();

    });

    // REMOVE SCHEDULE ROWS

    meetingSchedulesContainer.addEventListener('click', function(event) {

        const removeButton = event.target.closest(
            '.remove-schedule-button'
        );

        if (!removeButton) return;

        const row = removeButton.closest('.meeting-schedule-row');

        if (row) {
            row.remove();
        }

        updateMeetingRowNumbers();

    });

}


// ======================================
// VALIDATE MEETING TIME INPUTS
// ======================================

function validateTimeInput(row, type, label) {

    const hour = row.querySelector(
        '.meeting-' + type + '-hour'
    )?.value.trim() ?? '';

    const minute = row.querySelector(
        '.meeting-' + type + '-minute'
    )?.value.trim() ?? '';

    const period = row.querySelector(
        '.meeting-' + type + '-period'
    )?.value.trim().toUpperCase() ?? '';

    const allEmpty = (
        hour === '' &&
        minute === '' &&
        period === ''
    );

    if (allEmpty) {
        return {
            valid: true,
            empty: true,
            time: ''
        };
    }

    if (hour === '' || minute === '' || period === '') {

        alert(
            'Please complete the ' + label +
            ' time. Enter the hour, minute and AM/PM.'
        );

        row.querySelector('.meeting-' + type + '-hour').focus();

        return {
            valid: false,
            empty: false,
            time: ''
        };

    }

    const numericHour = Number(hour);
    const numericMinute = Number(minute);

    if (
        !Number.isInteger(numericHour) ||
        numericHour < 1 ||
        numericHour > 12
    ) {

        alert(
            'Please enter a valid ' + label +
            ' hour between 1 and 12.'
        );

        row.querySelector('.meeting-' + type + '-hour').focus();

        return {
            valid: false,
            empty: false,
            time: ''
        };

    }

    if (
        !Number.isInteger(numericMinute) ||
        numericMinute < 0 ||
        numericMinute > 59
    ) {

        alert(
            'Please enter a valid ' + label +
            ' minute between 00 and 59.'
        );

        row.querySelector('.meeting-' + type + '-minute').focus();

        return {
            valid: false,
            empty: false,
            time: ''
        };

    }

    if (period !== 'AM' && period !== 'PM') {

        alert(
            'Please enter either AM or PM for the ' + label + ' time.'
        );

        row.querySelector('.meeting-' + type + '-period').focus();

        return {
            valid: false,
            empty: false,
            time: ''
        };

    }

    const time = convertTo24Hour(hour, minute, period);

    if (time === '') {

        alert('Please enter a valid ' + label + ' time.');

        return {
            valid: false,
            empty: false,
            time: ''
        };

    }

    return {
        valid: true,
        empty: false,
        time: time
    };

}


// ======================================
// VALIDATE MEETING SCHEDULES
// ======================================

function validateMeetingSchedules() {

    if (!meetingSchedulesContainer) {
        return true;
    }

    const rows = meetingSchedulesContainer.querySelectorAll(
        '.meeting-schedule-row'
    );

    let hasCompletedSchedule = false;

    for (const row of rows) {

        const day = row.querySelector('.meeting-day')?.value ?? '';

        const customSchedule = row.querySelector(
            'textarea[name*="[custom_schedule]"]'
        )?.value.trim() ?? '';

        const startIsEmpty = isTimeInputEmpty(row, 'start');
        const endIsEmpty = isTimeInputEmpty(row, 'end');

        // SKIP COMPLETELY EMPTY ROWS

        if (
            day === '' &&
            startIsEmpty &&
            endIsEmpty &&
            customSchedule === ''
        ) {
            continue;
        }

        hasCompletedSchedule = true;

        if (day === '') {

            alert('Please select a meeting day for each schedule.');

            row.querySelector('.meeting-day').focus();

            return false;

        }

        // VALIDATE START AND END INPUTS

        const startResult = validateTimeInput(
            row,
            'start',
            'start'
        );

        if (!startResult.valid) {
            return false;
        }

        const endResult = validateTimeInput(
            row,
            'end',
            'end'
        );

        if (!endResult.valid) {
            return false;
        }

        const startTime = startResult.time;
        const endTime = endResult.time;

        // FLEXIBLE DAY

        if (day === 'Flexible') {

            if (startResult.empty !== endResult.empty) {

                alert(
                    'For a flexible meeting, enter both the start and end times, or leave both empty.'
                );

                return false;

            }

        } else {

            if (startResult.empty) {

                alert('Please enter the meeting start time.');

                row.querySelector('.meeting-start-hour').focus();

                return false;

            }

            if (endResult.empty) {

                alert('Please enter the meeting end time.');

                row.querySelector('.meeting-end-hour').focus();

                return false;

            }

        }

        // CHECK THAT END TIME IS LATER THAN START TIME

        if (startTime !== '' && endTime !== '') {

            const startMinutes = getMinutesFromTime(startTime);
            const endMinutes = getMinutesFromTime(endTime);

            if (endMinutes <= startMinutes) {

                alert(
                    'The meeting end time must be later than the start time.'
                );

                row.querySelector('.meeting-end-hour').focus();

                return false;

            }

        }

        // SAVE CONVERTED VALUES INTO HIDDEN INPUTS

        syncMeetingTime(row, 'start');
        syncMeetingTime(row, 'end');

    }

    // REQUIRE FREQUENCY ONLY WHEN A SCHEDULE IS ADDED

    if (
        hasCompletedSchedule &&
        meetingFrequencySelect &&
        meetingFrequencySelect.value === ''
    ) {

        alert('Please select a meeting frequency.');

        meetingFrequencySelect.focus();

        return false;

    }

    return true;

}


// ======================================
// SOCIAL MEDIA LINKS
// ======================================

const socialLinksContainer = document.getElementById(
    'socialLinksContainer'
);

const addSocialLinkButton = document.getElementById(
    'addSocialLink'
);

let socialLinkIndex = 0;

if (socialLinksContainer) {

    const existingSocialRows = socialLinksContainer.querySelectorAll(
        '.social-edit-row'
    );

    existingSocialRows.forEach(row => {

        const platformInput = row.querySelector(
            'select[name^="social_links["]'
        );

        if (!platformInput) return;

        const match = platformInput.name.match(
            /social_links\[(\d+)\]/
        );

        if (match) {

            socialLinkIndex = Math.max(
                socialLinkIndex,
                Number(match[1]) + 1
            );

        }

    });

}

const socialPlatforms = [
    'instagram',
    'tiktok',
    'facebook',
    'youtube',
    'twitter',
    'linkedin',
    'whatsapp'
];

if (addSocialLinkButton && socialLinksContainer) {

    addSocialLinkButton.addEventListener('click', function() {

        const row = document.createElement('div');

        row.className = 'social-edit-row';

        const options = socialPlatforms.map(platform => {

            return `
                <option value="${platform}">
                    ${platform.charAt(0).toUpperCase() + platform.slice(1)}
                </option>
            `;

        }).join('');

        row.innerHTML = `

            <div class="form-group">

                <select
                    name="social_links[${socialLinkIndex}][platform]"
                    aria-label="Social media platform"
                >

                    <option value="" selected>Select platform</option>
                    ${options}

                </select>

            </div>

            <div class="form-group">

                <input
                    type="text"
                    name="social_links[${socialLinkIndex}][social_media_name]"
                    placeholder="@username"
                    aria-label="Account name"
                >

            </div>

            <div class="form-group">

                <input
                    type="url"
                    name="social_links[${socialLinkIndex}][account_url]"
                    placeholder="https://..."
                    aria-label="Account URL"
                >

            </div>

            <button
                type="button"
                class="remove-social-button"
            >
                Remove
            </button>

        `;

        socialLinksContainer.appendChild(row);

        socialLinkIndex++;

    });

    socialLinksContainer.addEventListener('click', function(event) {

        const removeButton = event.target.closest(
            '.remove-social-button'
        );

        if (!removeButton) return;

        const row = removeButton.closest('.social-edit-row');

        if (row) {
            row.remove();
        }

    });

}


// ======================================
// AJAX FORM SUBMISSION
// ======================================

const editClubForm = document.getElementById('editClubForm');

if (editClubForm) {

    editClubForm.addEventListener('submit', async function(event) {

        event.preventDefault();

        updateScheduleFrequencies();

        // UPDATE ALL TIME VALUES

        updateAllMeetingRows();

        // VALIDATE BEFORE SUBMISSION

        if (!validateMeetingSchedules()) {
            return;
        }

        const saveButton = editClubForm.querySelector(
            '.save-edit-button'
        );

        const originalButtonText = saveButton.textContent;

        saveButton.disabled = true;
        saveButton.textContent = 'Saving...';

        const previousError = editClubForm.querySelector(
            '.club-modal-error'
        );

        if (previousError) {
            previousError.remove();
        }

        try {

            const response = await fetch(editClubForm.action, {
                method: 'POST',
                body: new FormData(editClubForm),
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            let result;

            try {

                result = await response.json();

            } catch (jsonError) {

                throw new Error(
                    'The server returned an invalid response. Please check the PHP error log.'
                );

            }

            if (!response.ok || !result.success) {

                throw new Error(
                    result.message || 'Unable to save club details.'
                );

            }

            window.location.reload();

        } catch (error) {

            const errorMessage = document.createElement('div');

            errorMessage.className = 'club-modal-error';
            errorMessage.textContent = error.message;

            const modalBody = editClubForm.querySelector(
                '.edit-modal-body'
            );

            modalBody.prepend(errorMessage);

            saveButton.disabled = false;
            saveButton.textContent = originalButtonText;

        }

    });

}


// ======================================
// ESCAPE KEY
// ======================================

document.addEventListener('keydown', function(event) {

    if (event.key === 'Escape') {

        closeClubEditModal();
        closeClubImageLightbox();

    }

});

</script>

</body>
</html>
