<?php
require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/shared_functions.php';     // escapeHTML()
require_once __DIR__ . '/../php/functions.php';            // pageHeader(), pageFooter(), pageIcons(), backLink()
require_once __DIR__ . '/../php/hep_admin_functions.php';
require_once __DIR__ . '/../php/hep_admin_queries.php';

requireStudentAffairs();            // must run before any HTML is printed

$achievements   = getPendingAchievements($pdo);
$changeRequests = getPendingChangeRequests($pdo);
$feedbackList   = getActiveFeedback($pdo);
$feedbackFiles = getFeedbackAttachments($pdo, array_column($feedbackList, 'feedback_id'));
$categoryNames  = getCategoryNames($pdo);
$clubOptions    = getClubOptions($pdo);
$flash          = popFlash();

// Merge both kinds of pending request into one list, newest first.
$requests = [];
foreach ($achievements as $a) {
    $requests[] = ['kind' => 'achievement', 'date' => $a['achievement_date'], 'row' => $a];
}
foreach ($changeRequests as $r) {
    $requests[] = ['kind' => 'change', 'date' => $r['created_at'], 'row' => $r];
}
usort($requests, fn($x, $y) => strtotime($y['date']) <=> strtotime($x['date']));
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
</head>
<body>

<?php pageHeader(); ?>

<main class="page-content">
  <div class="hep-admin-page">

    <?php backLink('homepage.php', 'Home'); ?>
    <h1 class="hep-admin-title">HEP Admin</h1>

    <?php if ($flash): ?>
        <p class="flash flash-<?= $flash['kind'] === 'ok' ? 'ok' : 'error' ?>" role="status">
            <?= escapeHTML($flash['text']) ?>
        </p>
    <?php endif; ?>

    <section class="admin-card">
        <span class="material-symbols-outlined hep-admin-icon">id_card</span>
        <div class="admin-details">
            <h3><?= escapeHTML($_SESSION['name'] ?? '') ?></h3>
            <small><?= escapeHTML($_SESSION['user_id'] ?? '') ?></small>
        </div>
    </section>

    <div class="hep-admin-layout">

      <!-- ================= PENDING REQUESTS ================= -->
      <section class="pending-request">
        <h1>Pending Request</h1>

        <div class="search-bar">
          <div class="search-input">
            <span class="material-symbols-outlined search-icon">search</span>
            <input type="text" id="requestSearch" placeholder="Search" aria-label="Search pending requests">
          </div>
          <button type="button" class="filter-btn material-symbols-outlined"
                  id="requestFilterBtn" aria-label="Show filters" aria-expanded="false">filter_alt</button>
        </div>

        <div class="filter-panel" id="requestFilterPanel" hidden>
            <label for="requestTypeFilter">Request type</label>
            <select id="requestTypeFilter">
                <option value="all">All types</option>
                <option value="Add Achievement">Add Achievement</option>
                <option value="New Event">New Event</option>
                <option value="Club Detail Change">Club Detail Change</option>
                <option value="Event Detail Change">Event Detail Change</option>
            </select>
            <button type="button" id="requestFilterReset" class="btn-small">Reset</button>
        </div>

        <?php if (!$requests): ?>
            <p class="empty-note">No pending requests.</p>
        <?php endif; ?>
        <p class="empty-note" id="requestNoMatch" hidden>No requests match your filter.</p>

        <?php foreach ($requests as $item): ?>
            <?php $r = $item['row']; ?>

            <?php if ($item['kind'] === 'achievement'): ?>
                <!-- ===== Add Achievement: expands in place ===== -->
                <section class="request-content <?= escapeHTML(getRequestTypeClass('Add Achievement')) ?>"
                         data-type="Add Achievement">
                    <small>Add Achievement</small>
                    <h3><?= escapeHTML($r['achievement_title']) ?></h3>
                    <h5><?= escapeHTML($r['user_id'] . ' ' . $r['student_name']) ?></h5>
                    <p><?= nl2br(escapeHTML($r['achievement_description'])) ?></p>
                    <p class="p1"><?= escapeHTML(formatShortDate($r['achievement_date'])) ?></p>

                    <details class="request-more">
                        <summary class="view-details-btn">View Details</summary>

                        <p><strong>Type:</strong> <?= escapeHTML($r['achievement_type'] ?? '') ?></p>
                        <p><strong>Club:</strong> <?= escapeHTML($r['club_name'] ?? 'None') ?></p>

                        <?php $evidence = safeUrl($r['evidence_url'] ?? ''); ?>
                        <?php if ($evidence): ?>
                            <p><a href="<?= escapeHTML($evidence) ?>" target="_blank"
                                  rel="noopener noreferrer">View evidence</a></p>
                        <?php else: ?>
                            <p>No evidence attached.</p>
                        <?php endif; ?>

                        <form method="POST" action="review_achievement.php" class="review-form">
                            <input type="hidden" name="csrf" value="<?= escapeHTML(csrfToken()) ?>">
                            <input type="hidden" name="achievement_id" value="<?= (int)$r['achievement_id'] ?>">
                            <textarea name="note" rows="2" maxlength="1000"
                                      placeholder="Feedback to the student (optional)"></textarea>
                            <div class="review-buttons">
                                <!-- data-confirm opens the confirmation window before submitting -->
                                <button type="submit" name="decision" value="Approved" class="accept-btn"
                                        data-confirm="Approve this achievement? The student will be notified.">Approve</button>
                                <button type="submit" name="decision" value="Rejected" class="reject-btn"
                                        data-confirm="Reject this achievement? The student will be notified.">Reject</button>
                            </div>
                        </form>
                    </details>
                </section>

            <?php else: ?>
                <!-- ===== New Event / Club Detail Change / Event Detail Change: popup window ===== -->
                <?php
                $type    = $r['request_type'];
                $rid     = (int)$r['request_id'];
                $payload = json_decode($r['payload'] ?? '[]', true) ?: [];
                $isNew   = ($type === 'New Event');

                if ($type === 'Club Detail Change') {
                    $current = getClubRow($pdo, (int)$r['club_id']) ?: [];
                    $fields  = CLUB_CHANGE_FIELDS;
                } elseif ($type === 'Event Detail Change') {
                    $current = getEventRow($pdo, (int)$r['event_id']) ?: [];
                    $fields  = EVENT_CHANGE_FIELDS;
                } else {
                    $current = [];
                    $fields  = EVENT_CHANGE_FIELDS;
                }

                // Build the rows once, so we know how many fields really changed.
                $rows = [];
                $changedCount = 0;
                foreach ($fields as $f) {
                    $hasNew = array_key_exists($f, $payload);
                    if ($isNew && !$hasNew) { continue; }      // a new event shows only what was filled in

                    $oldText = displayFieldValue($f, $current[$f] ?? null, $categoryNames);
                    $newText = displayFieldValue($f, $hasNew ? $payload[$f] : ($current[$f] ?? null), $categoryNames);
                    $changed = !$isNew && $hasNew && $newText !== $oldText;   // no dots on a new event

                    if ($changed) { $changedCount++; }
                    $rows[] = ['label' => fieldLabel($f), 'new' => $newText, 'old' => $oldText, 'changed' => $changed];
                }

                $title = $r['event_name'] ?? ($payload['event_name'] ?? $r['club_name'] ?? 'Request');
                ?>
                <section class="request-content <?= escapeHTML(getRequestTypeClass($type)) ?>"
                         data-type="<?= escapeHTML($type) ?>">
                    <small><?= escapeHTML($type) ?></small>
                    <h3><?= escapeHTML($title) ?></h3>
                    <?php if (!empty($r['club_name']) && $title !== $r['club_name']): ?>
                        <h5><?= escapeHTML($r['club_name']) ?></h5>
                    <?php endif; ?>
                    <p><?= escapeHTML(summariseChanges($payload)) ?></p>
                    <p class="p1"><?= escapeHTML(formatShortDate($r['created_at'])) ?></p>

                    <button type="button" class="view-details-btn" data-open="req-<?= $rid ?>">View Details</button>
                </section>

                <!-- The popup sits OUTSIDE the card, so the card's grid CSS doesn't affect it -->
                <dialog class="modal request-modal" id="req-<?= $rid ?>">
                    <h2><?= escapeHTML($type) ?></h2>
                    <p class="modal-sub">
                        <?= escapeHTML($title) ?>
                        <?php if (!empty($r['club_name']) && $title !== $r['club_name']): ?>
                            (<?= escapeHTML($r['club_name']) ?>)
                        <?php endif; ?>
                        <br>Requested by <?= escapeHTML($r['requester_name']) ?>
                        (<?= escapeHTML($r['requested_by']) ?>) on <?= escapeHTML(formatShortDate($r['created_at'])) ?>
                    </p>

                    <?php if (!$isNew && $changedCount === 0): ?>
                        <p class="modal-note">This request matches the current details, so nothing would change.</p>
                    <?php endif; ?>

                    <dl class="change-list">
                        <?php foreach ($rows as $row): ?>
                            <div class="change-row">
                                <dt>
                                    <?= escapeHTML($row['label']) ?>
                                    <?php if ($row['changed']): ?>
                                        <span class="change-dot" title="Changed"></span>
                                    <?php endif; ?>
                                </dt>
                                <dd>
                                    <?= nl2br(escapeHTML($row['new'])) ?>
                                    <?php if ($row['changed']): ?>
                                        <span class="was">Was: <?= escapeHTML($row['old']) ?></span>
                                    <?php endif; ?>
                                </dd>
                            </div>
                        <?php endforeach; ?>
                    </dl>

                    <form method="POST" action="review_request.php" class="review-form">
                        <input type="hidden" name="csrf" value="<?= escapeHTML(csrfToken()) ?>">
                        <input type="hidden" name="request_id" value="<?= $rid ?>">
                        <textarea name="note" rows="2" maxlength="1000"
                                  placeholder="Feedback to the committee (optional)"></textarea>
                        <div class="review-buttons">
                            <button type="button" class="btn-small" data-close>Close</button>
                            <button type="submit" name="decision" value="Approved" class="accept-btn"
                                    data-confirm="Approve this request? The changes will be applied and the committee notified.">Approve</button>
                            <button type="submit" name="decision" value="Rejected" class="reject-btn"
                                    data-confirm="Reject this request? Nothing will change and the committee will be notified.">Reject</button>
                        </div>
                    </form>
                </dialog>
            <?php endif; ?>

        <?php endforeach; ?>
      </section>

      <!-- Bottom buttons -->
      <div class="admin-actions">
          <a href="hep-add_club.php" class="add-club-btn">Add Club</a> 
          <button type="button" class="add-events-btn" data-open="eventDialog">Add Events</button>
          <button type="button" class="add-achievement-btn" data-open="achievementDialog">Add Achievement</button>
      </div>

      <!-- ================= FEEDBACK (club complaints & concerns only) ================= -->
      <section class="view-feedback">
        <h1>Feedbacks</h1>

        <div class="search-bar">
          <div class="search-input">
            <span class="material-symbols-outlined search-icon">search</span>
            <input type="text" id="feedbackSearch" placeholder="Search" aria-label="Search feedback">
          </div>
          <button type="button" class="filter-btn material-symbols-outlined"
                  id="feedbackFilterBtn" aria-label="Show filters">filter_alt</button>
        </div>

        <?php if (!$feedbackList): ?>
            <p class="empty-note">No club complaints or concerns.</p>
        <?php endif; ?>

        <?php foreach ($feedbackList as $fb): ?>
            <section class="feedback-content">
                <h3><?= escapeHTML($fb['feedback_title'] ?: 'Feedback #' . $fb['feedback_id']) ?></h3>
                <p class="p1"><?= escapeHTML(formatShortDate($fb['feedback_date'])) ?></p>
                <p class="p2">
                    <?php if (!empty($fb['club_name'])): ?>
                        <strong>About:</strong> <?= escapeHTML($fb['club_name']) ?><br>
                    <?php endif; ?>
                    <?= nl2br(escapeHTML($fb['feedback_text'])) ?>
                </p>

                <?php $files = $feedbackFiles[$fb['feedback_id']] ?? []; ?>

<?php if ($files): ?>
    <details class="fb-files">
        <summary>View Files (<?= count($files) ?>)</summary>
        <div class="fb-files-list">
            <?php foreach ($files as $f): ?>
                <?php
                // Only link files inside the feedback upload folder
                if (strpos($f['file_path'], 'uploads/feedback/') !== 0
                    || strpos($f['file_path'], '..') !== false) {
                    continue;
                }
                $url = '../' . $f['file_path'];      // pages/ is one level below the project root
                ?>
                <?php if (strpos($f['file_type'], 'image/') === 0): ?>
                    <a href="<?= escapeHTML($url) ?>" target="_blank" rel="noopener">
                        <img src="<?= escapeHTML($url) ?>" alt="Attached image" loading="lazy">
                    </a>
                <?php elseif (strpos($f['file_type'], 'video/') === 0): ?>
                    <video src="<?= escapeHTML($url) ?>" controls preload="none"></video>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </details>
<?php endif; ?>

                <form method="POST" action="archive_feedback.php" class="archive-form"
                      data-confirm="Archive this feedback? It will be hidden from this list.">
                    <input type="hidden" name="csrf" value="<?= escapeHTML(csrfToken()) ?>">
                    <input type="hidden" name="feedback_id" value="<?= (int)$fb['feedback_id'] ?>">
                    <button type="submit" class="archive-btn">Archive</button>
                </form>
            </section>
        <?php endforeach; ?>
      </section>

    </div>
  </div>
</main>

<!-- ================= POPUP: Add Event ================= -->
<dialog class="modal" id="eventDialog">
  <form method="POST" action="add_event.php">
    <input type="hidden" name="csrf" value="<?= escapeHTML(csrfToken()) ?>">
    <h2>Add Event</h2>
    <p class="modal-sub">For Student Affairs events such as club registration opening. Not tied to a club.</p>

    <label for="ev_name">Event name</label>
    <input id="ev_name" name="event_name" required maxlength="150">

    <label for="ev_desc">Description</label>
    <textarea id="ev_desc" name="description" rows="3" maxlength="2000"></textarea>

    <div class="two-cols">
      <div><label for="ev_start">Start date</label>
           <input type="date" id="ev_start" name="start_date" required></div>
      <div><label for="ev_end">End date</label>
           <input type="date" id="ev_end" name="end_date" required></div>
    </div>

    <label for="ev_loc">Location</label>
    <input id="ev_loc" name="location" required maxlength="200">

    <div class="review-buttons">
      <button type="button" class="btn-small" data-close>Cancel</button>
      <button type="submit" class="accept-btn">Add Event</button>
    </div>
  </form>
</dialog>

<!-- ================= POPUP: Add Achievement ================= -->
<dialog class="modal" id="achievementDialog">
  <form method="POST" action="add_achievement.php">
    <input type="hidden" name="csrf" value="<?= escapeHTML(csrfToken()) ?>">
    <h2>Add Achievement</h2>
    <p class="modal-sub">Saved as approved. The student is notified.</p>

    <label for="ac_user">Student ID</label>
    <input id="ac_user" name="user_id" required maxlength="20" placeholder="e.g. 21B0001">

    <label for="ac_title">Title</label>
    <input id="ac_title" name="title" required maxlength="120">

    <div class="two-cols">
      <div>
        <label for="ac_type">Type</label>
        <select id="ac_type" name="type" required>
          <option value="" disabled selected>Select type</option>
          <?php foreach (ACHIEVEMENT_TYPES as $t): ?>
              <option value="<?= escapeHTML($t) ?>"><?= escapeHTML($t) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="ac_date">Date</label>
        <input type="date" id="ac_date" name="date" required max="<?= date('Y-m-d') ?>">
      </div>
    </div>

    <label for="ac_club">Club (optional)</label>
    <select id="ac_club" name="club_id">
      <option value="">None</option>
      <?php foreach ($clubOptions as $c): ?>
          <option value="<?= (int)$c['club_id'] ?>"><?= escapeHTML($c['club_name']) ?></option>
      <?php endforeach; ?>
    </select>

    <label for="ac_evidence">Evidence link (optional)</label>
    <input id="ac_evidence" name="evidence" type="url" maxlength="500" placeholder="https://">

    <label for="ac_desc">Description</label>
    <textarea id="ac_desc" name="description" rows="3" maxlength="1000" required></textarea>

    <div class="review-buttons">
      <button type="button" class="btn-small" data-close>Cancel</button>
      <button type="submit" class="accept-btn">Add Achievement</button>
    </div>
  </form>
</dialog>

<!-- ================= POPUP: shared confirmation ================= -->
<dialog class="modal confirm-modal" id="confirmDialog">
  <h2>Are you sure?</h2>
  <p id="confirmText"></p>
  <div class="review-buttons">
    <button type="button" class="btn-small" id="confirmNo">Cancel</button>
    <button type="button" class="accept-btn" id="confirmYes">Yes, continue</button>
  </div>
</dialog>

<?php pageFooter(); ?>
<script src="../js/hep-admin.js" defer></script>
</body>
</html>