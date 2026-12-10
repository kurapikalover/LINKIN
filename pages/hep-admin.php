
<?php

// =========================
// SESSION AND FILES
// =========================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/shared_functions.php';
require_once __DIR__ . '/../php/functions.php';
require_once __DIR__ . '/../php/hep_admin_functions.php';
require_once __DIR__ . '/../php/hep_admin_queries.php';


// =========================
// CHECK LOGIN AND ROLE
// =========================

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

requireStudentAffairs();

$userId = $_SESSION['user_id'];


// =========================
// GET PAGE DATA
// =========================

$achievements   = getPendingAchievements($pdo);
$changeRequests = getPendingChangeRequests($pdo);
$feedbackList   = getActiveFeedback($pdo);

$feedbackFiles = getFeedbackAttachments(
    $pdo,
    array_column($feedbackList, 'feedback_id')
);

$categoryNames = getCategoryNames($pdo);
$clubOptions   = getClubOptions($pdo);

$flash = popFlash();


// =========================
// MERGE PENDING REQUESTS
// =========================

$requests = [];

foreach ($achievements as $a) {
    $requests[] = [
        'kind' => 'achievement',
        'date' => $a['achievement_date'],
        'row'  => $a
    ];
}

foreach ($changeRequests as $r) {
    $requests[] = [
        'kind' => 'change',
        'date' => $r['created_at'],
        'row'  => $r
    ];
}

usort(
    $requests,
    fn($x, $y) => strtotime($y['date']) <=> strtotime($x['date'])
);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>ÜBuddy - HEP Admin</title>

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

    <?php pageIcons(); ?>

    <link rel="stylesheet" href="../css/base.css">
    <link rel="stylesheet" href="../css/shared.css">
    <link rel="stylesheet" href="../css/hep-admin.css">
    <link rel="stylesheet" href="../css/event-form.css">

</head>

<body>

    <?php
    pageHeader(
        $_SESSION['name'] ?? 'Student Affairs',
        $userId,
        []
    );
    ?>


    <main class="page-content">

        <div class="hep-admin-page">

            <?php backLink('homepage.php', 'Home'); ?>

            <h1 class="hep-admin-title">HEP Admin</h1>


            <!-- ================= FLASH MESSAGE ================= -->

            <?php if ($flash): ?>

                <p
                    class="flash flash-<?= $flash['kind'] === 'ok' ? 'ok' : 'error' ?>"
                    role="status"
                >
                    <?= escapeHTML($flash['text']) ?>
                </p>

            <?php endif; ?>


            <!-- ================= ADMIN PROFILE ================= -->

            <section class="admin-card">

                <span class="material-symbols-outlined hep-admin-icon">
                    id_card
                </span>

                <div class="admin-details">

                    <h3>
                        <?= escapeHTML($_SESSION['name'] ?? '') ?>
                    </h3>

                    <small>
                        <?= escapeHTML($userId) ?>
                    </small>

                </div>

            </section>


            <div class="hep-admin-layout">


                <!-- ====================================== -->
                <!-- PENDING REQUESTS -->
                <!-- ====================================== -->

                <section class="pending-request">

                    <h1>Pending Request</h1>


                    <!-- Search -->

                    <div class="search-bar">

                        <div class="search-input">

                            <span class="material-symbols-outlined search-icon">
                                search
                            </span>

                            <input
                                type="text"
                                id="requestSearch"
                                placeholder="Search"
                                aria-label="Search pending requests"
                            >

                        </div>

                        <button
                            type="button"
                            class="filter-btn material-symbols-outlined"
                            id="requestFilterBtn"
                            aria-label="Show filters"
                            aria-expanded="false"
                        >
                            filter_alt
                        </button>

                    </div>


                    <!-- Request Filters -->

                    <div class="filter-panel" id="requestFilterPanel" hidden>

                        <label for="requestTypeFilter">
                            Request type
                        </label>

                        <select id="requestTypeFilter">

                            <option value="all">All types</option>
                            <option value="Add Achievement">Add Achievement</option>
                            <option value="New Event">New Event</option>
                            <option value="Club Detail Change">Club Detail Change</option>
                            <option value="Event Detail Change">Event Detail Change</option>

                        </select>

                        <button
                            type="button"
                            id="requestFilterReset"
                            class="btn-small"
                        >
                            Reset
                        </button>

                    </div>


                    <?php if (!$requests): ?>

                        <p class="empty-note">
                            No pending requests.
                        </p>

                    <?php endif; ?>


                    <p class="empty-note" id="requestNoMatch" hidden>
                        No requests match your filter.
                    </p>


                    <!-- Request List -->

                    <?php foreach ($requests as $item): ?>

                        <?php $r = $item['row']; ?>


                        <?php if ($item['kind'] === 'achievement'): ?>

                            <!-- ====================================== -->
                            <!-- ADD ACHIEVEMENT REQUEST -->
                            <!-- ====================================== -->

                            <section
                                class="request-content <?= escapeHTML(getRequestTypeClass('Add Achievement')) ?>"
                                data-type="Add Achievement"
                            >

                                <small>Add Achievement</small>

                                <h3>
                                    <?= escapeHTML($r['achievement_title']) ?>
                                </h3>

                                <h5>
                                    <?= escapeHTML($r['user_id'] . ' ' . $r['student_name']) ?>
                                </h5>

                                <p>
                                    <?= nl2br(escapeHTML($r['achievement_description'])) ?>
                                </p>

                                <p class="p1">
                                    <?= escapeHTML(formatShortDate($r['achievement_date'])) ?>
                                </p>


                                <details class="request-more">

                                    <summary class="view-details-btn">
                                        View Details
                                    </summary>


                                    <p>
                                        <strong>Type:</strong>
                                        <?= escapeHTML($r['achievement_type'] ?? '') ?>
                                    </p>

                                    <p>
                                        <strong>Club:</strong>
                                        <?= escapeHTML($r['club_name'] ?? 'None') ?>
                                    </p>


                                    <?php $evidence = safeUrl($r['evidence_url'] ?? ''); ?>

                                    <?php if ($evidence): ?>

                                        <p>
                                            <a
                                                href="<?= escapeHTML($evidence) ?>"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                            >
                                                View evidence
                                            </a>
                                        </p>

                                    <?php else: ?>

                                        <p>No evidence attached.</p>

                                    <?php endif; ?>


                                    <!-- Review Achievement -->

                                    <form
                                        method="POST"
                                        action="review_achievement.php"
                                        class="review-form"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf"
                                            value="<?= escapeHTML(csrfToken()) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="achievement_id"
                                            value="<?= (int)$r['achievement_id'] ?>"
                                        >

                                        <textarea
                                            name="note"
                                            rows="2"
                                            maxlength="1000"
                                            placeholder="Feedback to the student (optional)"
                                        ></textarea>


                                        <div class="review-buttons">

                                            <button
                                                type="submit"
                                                name="decision"
                                                value="Approved"
                                                class="accept-btn"
                                                data-confirm="Approve this achievement? The student will be notified."
                                            >
                                                Approve
                                            </button>

                                            <button
                                                type="submit"
                                                name="decision"
                                                value="Rejected"
                                                class="reject-btn"
                                                data-confirm="Reject this achievement? The student will be notified."
                                            >
                                                Reject
                                            </button>

                                        </div>

                                    </form>

                                </details>

                            </section>


                        <?php else: ?>

                            <!-- ====================================== -->
                            <!-- CHANGE REQUESTS -->
                            <!-- ====================================== -->

                            <?php

                            $type = $r['request_type'];
                            $rid = (int)$r['request_id'];

                            $payload = is_array($r['payload'] ?? null)
                                ? $r['payload']
                                : (json_decode($r['payload'] ?? '[]', true) ?: []);

                            $isNew = ($type === 'New Event');


                            // Get current database details

                            if ($type === 'Club Detail Change') {

                                $current = getClubRow(
                                    $pdo,
                                    (int)$r['club_id']
                                ) ?: [];

                                $fields = CLUB_CHANGE_FIELDS;

                            } elseif ($type === 'Event Detail Change') {

                                $current = getEventRow(
                                    $pdo,
                                    (int)$r['event_id']
                                ) ?: [];

                                $fields = EVENT_CHANGE_FIELDS;

                            } else {

                                $current = [];
                                $fields = EVENT_CHANGE_FIELDS;

                            }


                            // Build comparison rows

                            $rows = [];
                            $changedCount = 0;

                            foreach ($fields as $f) {

                                $hasNew = array_key_exists($f, $payload);

                                if ($isNew && !$hasNew) {
                                    continue;
                                }

                                $oldText = displayFieldValue(
                                    $f,
                                    $current[$f] ?? null,
                                    $categoryNames
                                );

                                $newText = displayFieldValue(
                                    $f,
                                    $hasNew
                                        ? $payload[$f]
                                        : ($current[$f] ?? null),
                                    $categoryNames
                                );

                                $changed = (
                                    !$isNew &&
                                    $hasNew &&
                                    $newText !== $oldText
                                );

                                if ($changed) {
                                    $changedCount++;
                                }

                                $rows[] = [
                                    'label' => fieldLabel($f),
                                    'new' => $newText,
                                    'old' => $oldText,
                                    'changed' => $changed
                                ];

                            }


                            $title = $r['event_name']
                                ?? (
                                    $payload['event_name']
                                    ?? (
                                        $r['club_name']
                                        ?? 'Request'
                                    )
                                );

                            ?>


                            <section
                                class="request-content <?= escapeHTML(getRequestTypeClass($type)) ?>"
                                data-type="<?= escapeHTML($type) ?>"
                            >

                                <small>
                                    <?= escapeHTML($type) ?>
                                </small>

                                <h3>
                                    <?= escapeHTML($title) ?>
                                </h3>


                                <?php if (!empty($r['club_name']) && $title !== $r['club_name']): ?>

                                    <h5>
                                        <?= escapeHTML($r['club_name']) ?>
                                    </h5>

                                <?php endif; ?>


                                <p>
                                    <?= escapeHTML(summariseChanges($payload)) ?>
                                </p>

                                <p class="p1">
                                    <?= escapeHTML(formatShortDate($r['created_at'])) ?>
                                </p>


                                <button
                                    type="button"
                                    class="view-details-btn"
                                    data-open="req-<?= $rid ?>"
                                >
                                    View Details
                                </button>

                            </section>


                            <!-- Change Request Details Popup -->

                            <dialog
                                class="modal request-modal"
                                id="req-<?= $rid ?>"
                            >

                                <h2>
                                    <?= escapeHTML($type) ?>
                                </h2>


                                <p class="modal-sub">

                                    <?= escapeHTML($title) ?>

                                    <?php if (!empty($r['club_name']) && $title !== $r['club_name']): ?>

                                        (<?= escapeHTML($r['club_name']) ?>)

                                    <?php endif; ?>

                                    <br>

                                    Requested by
                                    <?= escapeHTML($r['requester_name']) ?>

                                    (<?= escapeHTML($r['requested_by']) ?>)

                                    on
                                    <?= escapeHTML(formatShortDate($r['created_at'])) ?>

                                </p>


                                <?php if (!$isNew && $changedCount === 0): ?>

                                    <p class="modal-note">
                                        This request matches the current details,
                                        so nothing would change.
                                    </p>

                                <?php endif; ?>


                                <dl class="change-list">

                                    <?php foreach ($rows as $row): ?>

                                        <div class="change-row">

                                            <dt>

                                                <?= escapeHTML($row['label']) ?>

                                                <?php if ($row['changed']): ?>

                                                    <span
                                                        class="change-dot"
                                                        title="Changed"
                                                    ></span>

                                                <?php endif; ?>

                                            </dt>


                                            <dd>

                                                <?= nl2br(escapeHTML($row['new'])) ?>

                                                <?php if ($row['changed']): ?>

                                                    <span class="was">
                                                        Was: <?= escapeHTML($row['old']) ?>
                                                    </span>

                                                <?php endif; ?>

                                            </dd>

                                        </div>

                                    <?php endforeach; ?>

                                </dl>


                                <!-- Review Change Request -->

                                <form
                                    method="POST"
                                    action="review_request.php"
                                    class="review-form"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf"
                                        value="<?= escapeHTML(csrfToken()) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="request_id"
                                        value="<?= $rid ?>"
                                    >

                                    <textarea
                                        name="note"
                                        rows="2"
                                        maxlength="1000"
                                        placeholder="Feedback to the committee (optional)"
                                    ></textarea>


                                    <div class="review-buttons">

                                        <button
                                            type="button"
                                            class="btn-small"
                                            data-close
                                        >
                                            Close
                                        </button>

                                        <button
                                            type="submit"
                                            name="decision"
                                            value="Approved"
                                            class="accept-btn"
                                            data-confirm="Approve this request? The changes will be applied and the committee notified."
                                        >
                                            Approve
                                        </button>

                                        <button
                                            type="submit"
                                            name="decision"
                                            value="Rejected"
                                            class="reject-btn"
                                            data-confirm="Reject this request? Nothing will change and the committee will be notified."
                                        >
                                            Reject
                                        </button>

                                    </div>

                                </form>

                            </dialog>

                        <?php endif; ?>

                    <?php endforeach; ?>

                </section>



                <!-- ====================================== -->
                <!-- ADMIN ACTIONS -->
                <!-- ====================================== -->

                <div class="admin-actions">

                    <button
                        type="button"
                        class="add-club-btn"
                        onclick="document.getElementById('clubDialog').showModal();"
                    >
                        Add Club
                    </button>


                    <button
                        type="button"
                        class="add-events-btn"
                        onclick="document.getElementById('eventDialog').showModal();"
                    >
                        Add Events
                    </button>


                    <button
                        type="button"
                        class="add-achievement-btn"
                        onclick="document.getElementById('achievementDialog').showModal();"
                    >
                        Add Achievement
                    </button>

                </div>



                <!-- ====================================== -->
                <!-- FEEDBACK -->
                <!-- ====================================== -->

                <section class="view-feedback">

                    <h1>Feedbacks</h1>


                    <!-- Feedback Search -->

                    <div class="search-bar">

                        <div class="search-input">

                            <span class="material-symbols-outlined search-icon">
                                search
                            </span>

                            <input
                                type="text"
                                id="feedbackSearch"
                                placeholder="Search"
                                aria-label="Search feedback"
                            >

                        </div>

                        <button
                            type="button"
                            class="filter-btn material-symbols-outlined"
                            id="feedbackFilterBtn"
                            aria-label="Show filters"
                        >
                            filter_alt
                        </button>

                    </div>


                    <?php if (!$feedbackList): ?>

                        <p class="empty-note">
                            No club complaints or concerns.
                        </p>

                    <?php endif; ?>


                    <!-- Feedback List -->

                    <?php foreach ($feedbackList as $fb): ?>

                        <section class="feedback-content">

                            <h3>
                                <?= escapeHTML(
                                    $fb['feedback_title']
                                    ?: 'Feedback #' . $fb['feedback_id']
                                ) ?>
                            </h3>

                            <p class="p1">
                                <?= escapeHTML(formatShortDate($fb['feedback_date'])) ?>
                            </p>


                            <p class="p2">

                                <?php if (!empty($fb['club_name'])): ?>

                                    <strong>About:</strong>
                                    <?= escapeHTML($fb['club_name']) ?>

                                    <br>

                                <?php endif; ?>

                                <?= nl2br(escapeHTML($fb['feedback_text'])) ?>

                            </p>


                            <!-- Feedback Attachments -->

                            <?php $files = $feedbackFiles[$fb['feedback_id']] ?? []; ?>


                            <?php if ($files): ?>

                                <details class="fb-files">

                                    <summary>
                                        View Files (<?= count($files) ?>)
                                    </summary>


                                    <div class="fb-files-list">

                                        <?php foreach ($files as $f): ?>

                                            <?php

                                            if (
                                                strpos($f['file_path'], 'uploads/feedback/') !== 0 ||
                                                strpos($f['file_path'], '..') !== false
                                            ) {
                                                continue;
                                            }

                                            $url = '../' . $f['file_path'];

                                            ?>


                                            <?php if (strpos($f['file_type'], 'image/') === 0): ?>

                                                <a
                                                    href="<?= escapeHTML($url) ?>"
                                                    target="_blank"
                                                    rel="noopener"
                                                >

                                                    <img
                                                        src="<?= escapeHTML($url) ?>"
                                                        alt="Attached image"
                                                        loading="lazy"
                                                    >

                                                </a>


                                            <?php elseif (strpos($f['file_type'], 'video/') === 0): ?>

                                                <video
                                                    src="<?= escapeHTML($url) ?>"
                                                    controls
                                                    preload="none"
                                                ></video>

                                            <?php endif; ?>

                                        <?php endforeach; ?>

                                    </div>

                                </details>

                            <?php endif; ?>


                            <!-- Archive Feedback -->

                            <form
                                method="POST"
                                action="archive_feedback.php"
                                class="archive-form"
                                data-confirm="Archive this feedback? It will be hidden from this list."
                            >

                                <input
                                    type="hidden"
                                    name="csrf"
                                    value="<?= escapeHTML(csrfToken()) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="feedback_id"
                                    value="<?= (int)$fb['feedback_id'] ?>"
                                >

                                <button
                                    type="submit"
                                    class="archive-btn"
                                >
                                    Archive
                                </button>

                            </form>

                        </section>

                    <?php endforeach; ?>

                </section>

            </div>

        </div>

    </main>



    <!-- ====================================== -->
    <!-- POPUP: ADD CLUB -->
    <!-- ====================================== -->

    <dialog class="modal" id="clubDialog">

        <form method="POST" action="hep-add_club.php">

            <input
                type="hidden"
                name="csrf"
                value="<?= escapeHTML(csrfToken()) ?>"
            >

            <h2>Add Club</h2>

            <p class="modal-sub">
                Create a new club. Images and social links can be added later.
            </p>


            <!-- CLUB NAME -->

            <label for="club_name">Club Name *</label>

            <input
                type="text"
                id="club_name"
                name="club_name"
                maxlength="150"
                required
            >


            <!-- CATEGORY -->

            <label for="category_id">Category *</label>

            <select id="category_id" name="category_id" required>

                <option value="">-- Select a category --</option>

                <?php foreach ($categoryNames as $id => $name): ?>

                    <option value="<?= (int)$id ?>">
                        <?= escapeHTML($name) ?>
                    </option>

                <?php endforeach; ?>

            </select>


            <!-- DESCRIPTION -->

            <label for="club_description">Description</label>

            <textarea
                id="club_description"
                name="description"
                rows="4"
            ></textarea>


            <!-- ACTIVITIES -->

            <label for="club_activities">Activities (one per line)</label>

            <textarea
                id="club_activities"
                name="activities"
                rows="3"
            ></textarea>


            <!-- EXPERIENCE REQUIREMENT -->

            <label for="exp_requirement">Experience Requirement *</label>

            <select
                id="exp_requirement"
                name="exp_requirement"
                required
                onchange="updateClubExperienceLevel()"
            >

                <option value="false" selected>
                    No experience required
                </option>

                <option value="true">
                    Experience required
                </option>

            </select>


            <!-- EXPERIENCE LEVEL -->

            <div id="clubExperienceLevelGroup" style="display: none;">

                <label for="exp_level">Required Experience Level</label>

                <input
                    type="text"
                    id="exp_level"
                    name="exp_level"
                    maxlength="200"
                    placeholder="e.g. Basic, Intermediate, Advanced"
                    disabled
                >

                <small>
                    Only applicable if experience is required.
                </small>

            </div>


            <!-- MEMBERSHIP FEE -->

            <label for="membership_fee">Membership Fee (BND)</label>

            <input
                type="number"
                id="membership_fee"
                name="membership_fee"
                min="0"
                step="0.01"
                placeholder="Leave empty if not specified, 0 = Free"
            >

            <input
                type="hidden"
                name="fee_currency"
                value="BND"
            >


            <!-- BUTTONS -->

            <div class="review-buttons">

                <button
                    type="button"
                    class="btn-small"
                    onclick="document.getElementById('clubDialog').close();"
                >
                    Cancel
                </button>

                <button
                    type="submit"
                    class="accept-btn"
                >
                    Create Club
                </button>

            </div>

        </form>

    </dialog>



    <!-- ====================================== -->
    <!-- POPUP: ADD EVENT -->
    <!-- ====================================== -->

    <dialog class="modal" id="eventDialog">

        <form method="POST" action="hep-add_event.php">

            <input
                type="hidden"
                name="csrf"
                value="<?= escapeHTML(csrfToken()) ?>"
            >

            <h2>Add Event</h2>

            <p class="modal-sub">
                Create a new university event or announcement.
            </p>


            <!-- EVENT NAME -->

            <label for="event_name">Event Name *</label>

            <input
                type="text"
                id="event_name"
                name="event_name"
                maxlength="150"
                required
            >


            <!-- DESCRIPTION -->

            <label for="event_description">Description</label>

            <textarea
                id="event_description"
                name="description"
                rows="4"
            ></textarea>


            <!-- START AND END DATES -->

            <div class="two-cols">

                <div>

                    <label for="event_start_date">Start Date *</label>

                    <input
                        type="date"
                        id="event_start_date"
                        name="start_date"
                        required
                    >

                </div>


                <div>

                    <label for="event_end_date">End Date *</label>

                    <input
                        type="date"
                        id="event_end_date"
                        name="end_date"
                        required
                    >

                </div>

            </div>


            <!-- LOCATION -->

            <label for="event_location">Location *</label>

            <input
                type="text"
                id="event_location"
                name="location"
                maxlength="200"
                required
            >


            <!-- EVENT STATUS NOTE -->

            <div class="event-status-note">

                <span class="material-symbols-outlined">info</span>

                <p>
                    The event will automatically be assigned an upcoming
                    status when created.
                </p>

            </div>


            <!-- BUTTONS -->

            <div class="review-buttons">

                <button
                    type="button"
                    class="btn-small"
                    onclick="document.getElementById('eventDialog').close();"
                >
                    Cancel
                </button>

                <button
                    type="submit"
                    class="accept-btn"
                >
                    Add Event
                </button>

            </div>

        </form>

    </dialog>



    <!-- ====================================== -->
    <!-- POPUP: ADD ACHIEVEMENT -->
    <!-- ====================================== -->

    <dialog class="modal" id="achievementDialog">

        <form method="POST" action="add_achievement.php">

            <input
                type="hidden"
                name="csrf"
                value="<?= escapeHTML(csrfToken()) ?>"
            >


            <h2>Add Achievement</h2>

            <p class="modal-sub">
                Saved as approved. The student is notified.
            </p>


            <!-- STUDENT ID -->

            <label for="ac_user">
                Student ID
            </label>

            <input
                id="ac_user"
                name="user_id"
                required
                maxlength="20"
                placeholder="e.g. 21B0001"
            >


            <!-- ACHIEVEMENT TITLE -->

            <label for="ac_title">
                Title
            </label>

            <input
                id="ac_title"
                name="title"
                required
                maxlength="120"
            >


            <!-- ACHIEVEMENT TYPE AND DATE -->

            <div class="two-cols">

                <div>

                    <label for="ac_type">
                        Type
                    </label>

                    <select
                        id="ac_type"
                        name="type"
                        required
                    >

                        <option value="" disabled selected>
                            Select type
                        </option>

                        <?php foreach (ACHIEVEMENT_TYPES as $t): ?>

                            <option value="<?= escapeHTML($t) ?>">
                                <?= escapeHTML($t) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <div>

                    <label for="ac_date">
                        Date
                    </label>

                    <input
                        type="date"
                        id="ac_date"
                        name="date"
                        required
                        max="<?= date('Y-m-d') ?>"
                    >

                </div>

            </div>


            <!-- CLUB -->

            <label for="ac_club">
                Club (optional)
            </label>

            <select
                id="ac_club"
                name="club_id"
            >

                <option value="">
                    None
                </option>

                <?php foreach ($clubOptions as $c): ?>

                    <option value="<?= (int)$c['club_id'] ?>">
                        <?= escapeHTML($c['club_name']) ?>
                    </option>

                <?php endforeach; ?>

            </select>


            <!-- EVIDENCE LINK -->

            <label for="ac_evidence">
                Evidence link (optional)
            </label>

            <input
                id="ac_evidence"
                name="evidence"
                type="url"
                maxlength="500"
                placeholder="https://"
            >


            <!-- DESCRIPTION -->

            <label for="ac_desc">
                Description
            </label>

            <textarea
                id="ac_desc"
                name="description"
                rows="3"
                maxlength="1000"
                required
            ></textarea>


            <!-- BUTTONS -->

            <div class="review-buttons">

                <button
                    type="button"
                    class="btn-small"
                    onclick="document.getElementById('achievementDialog').close();"
                >
                    Cancel
                </button>

                <button
                    type="submit"
                    class="accept-btn"
                >
                    Add Achievement
                </button>

            </div>

        </form>

    </dialog>



    <!-- ====================================== -->
    <!-- SHARED CONFIRMATION POPUP -->
    <!-- ====================================== -->

    <dialog class="modal confirm-modal" id="confirmDialog">

        <h2>Are you sure?</h2>

        <p id="confirmText"></p>


        <div class="review-buttons">

            <button
                type="button"
                class="btn-small"
                id="confirmNo"
            >
                Cancel
            </button>

            <button
                type="button"
                class="accept-btn"
                id="confirmYes"
            >
                Yes, continue
            </button>

        </div>

    </dialog>


    <?php pageFooter(); ?>


    <!-- ====================================== -->
    <!-- EXPERIENCE LEVEL TOGGLE -->
    <!-- ====================================== -->

    <script>
    function updateClubExperienceLevel() {

        const requirement = document.getElementById('exp_requirement');
        const group = document.getElementById('clubExperienceLevelGroup');
        const level = document.getElementById('exp_level');

        if (!requirement || !group || !level) {
            return;
        }

        const required = requirement.value === 'true';

        group.style.display = required ? '' : 'none';

        level.disabled = !required;

        if (!required) {
            level.value = '';
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        updateClubExperienceLevel();
    });
    </script>


    <script src="../js/hep-admin.js" defer></script>

</body>
</html>
