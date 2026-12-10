<?php
//all database access for the HEP admin pages 
// :placeholders are used for every value that comes from a user

/* =========================
   ACHIEVEMENTS
========================= */

// Achievements waiting for review.
function getPendingAchievements(PDO $pdo): array
{
    $sql = "
        SELECT a.achievement_id,
               a.achievement_title,
               a.achievement_description,
               a.achievement_type,
               a.achievement_date,
               a.evidence_url, -- used for view evidence
               a.user_id,
               u.name AS student_name,
               c.club_name
        FROM public.achievement AS a
        JOIN public.users AS u ON u.user_id = a.user_id
        LEFT JOIN public.club AS c ON c.club_id = a.club_id   -- club_id can be NULL
        WHERE a.achievement_status = 'Pending'
        ORDER BY a.achievement_date DESC
    ";
    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

// One pending achievement (for the View Details page).
function getPendingAchievementById(PDO $pdo, int $id)
{
    $sql = "
        SELECT a.achievement_id,
               a.achievement_title,
               a.achievement_description,
               a.achievement_type,
               a.achievement_date,
               a.evidence_url,
               a.user_id,
               u.name AS student_name,
               u.faculty,
               c.club_name
        FROM public.achievement AS a
        JOIN public.users AS u ON u.user_id = a.user_id
        LEFT JOIN public.club AS c ON c.club_id = a.club_id
        WHERE a.achievement_id = :id
          AND a.achievement_status = 'Pending'
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['id' => $id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);   // false if missing or already reviewed
}

// Approve or reject. Returns ['user_id' => ..., 'achievement_title' => ...]
// when the decision was saved, or false if it was already reviewed.
// "AND achievement_status = 'Pending'" stops a second click (or a second admin)
// from overwriting a decision.
function reviewAchievement(PDO $pdo, int $id, string $decision, string $reviewerId, string $note)
{
    $sql = "
        UPDATE public.achievement
           SET achievement_status = :decision,
               reviewed_by        = :reviewer,
               reviewed_at        = NOW(),
               review_feedback    = :note
         WHERE achievement_id = :id
           AND achievement_status = 'Pending'
        RETURNING user_id, achievement_title
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        'decision' => $decision,
        'reviewer' => $reviewerId,
        'note'     => $note !== '' ? $note : null,
        'id'       => $id,
    ]);

    return $stmt->fetch(PDO::FETCH_ASSOC);   // false = nothing was updated
}

/* =========================
   CHANGE REQUESTS
   (New Event, Club Detail Change, Event Detail Change)
========================= */
function getPendingChangeRequests(PDO $pdo): array
{
    $sql = "
        SELECT r.request_id, r.request_type, r.club_id, r.event_id, r.payload, r.created_at,
               r.requested_by, u.name AS requester_name,
               c.club_name, e.event_name
        FROM public.change_request AS r
        JOIN public.users AS u ON u.user_id = r.requested_by
        LEFT JOIN public.club  AS c ON c.club_id  = r.club_id
        LEFT JOIN public.event AS e ON e.event_id = r.event_id
        WHERE r.status = 'Pending'
        ORDER BY r.created_at DESC
    ";
    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

/* =========================
   FEEDBACK
========================= */
// HEP sees ONLY "Club Complaints & Concerns". The filter is in SQL, not hidden with CSS,
// so website feedback (System Admin) and club feedback (committee) never reach this page.
// user_id is deliberately not selected.
function getActiveFeedback(PDO $pdo): array
{
    $sql = "
        SELECT f.feedback_id, f.feedback_title, f.feedback_text, f.feedback_date,
               c.club_name
        FROM public.feedback AS f
        LEFT JOIN public.club AS c ON c.club_id = f.recipient_club_id
        WHERE f.feedback_status <> 'Archived'
          AND f.recipient_type = :type
        ORDER BY f.feedback_date DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['type' => FEEDBACK_FOR_HEP]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Archive = hide, not delete. The row stays in the table.
function archiveFeedback(PDO $pdo, int $feedbackId): bool
{
    $stmt = $pdo->prepare(
        "UPDATE public.feedback SET feedback_status = 'Archived' WHERE feedback_id = :id"
    );
    return $stmt->execute(['id' => $feedbackId]);
}

/* ---------- lookups ---------- */

// [category_id => category_name], for showing category changes as names
function getCategoryNames(PDO $pdo): array
{
    $rows = $pdo->query('SELECT category_id, category_name FROM public.category')->fetchAll(PDO::FETCH_ASSOC);
    return array_column($rows, 'category_name', 'category_id');
}

function getClubOptions(PDO $pdo): array
{
    return $pdo->query('SELECT club_id, club_name FROM public.club ORDER BY club_name')
               ->fetchAll(PDO::FETCH_ASSOC);
}

// Current club values, to compare against a Club Detail Change
function getClubRow(PDO $pdo, int $clubId)
{
    $stmt = $pdo->prepare(
        'SELECT club_id, club_name, category_id, description, activities,
                meeting_frequency, exp_requirement, membership_fee
           FROM public.club WHERE club_id = :id'
    );
    $stmt->execute(['id' => $clubId]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Current event values, to compare against an Event Detail Change
function getEventRow(PDO $pdo, int $eventId)
{
    $stmt = $pdo->prepare(
        'SELECT event_id, event_name, description, start_date, end_date, location
           FROM public.event WHERE event_id = :id'
    );
    $stmt->execute(['id' => $eventId]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function studentExists(PDO $pdo, string $userId): bool
{
    $stmt = $pdo->prepare("SELECT 1 FROM public.users WHERE user_id = :id AND user_type = 'Student'");
    $stmt->execute(['id' => $userId]);
    return (bool)$stmt->fetchColumn();
}

function clubExists(PDO $pdo, int $clubId): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM public.club WHERE club_id = :id');
    $stmt->execute(['id' => $clubId]);
    return (bool)$stmt->fetchColumn();
}

// small helper: first column of the first row
function queryValue(PDO $pdo, string $sql, array $params)
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}

/* ---------- Add Achievement / Add Event (HEP creates them directly) ---------- */

// HEP adds an achievement for a student. It is saved as already Approved.
function createApprovedAchievement(PDO $pdo, array $a, string $reviewerId): void
{
    $stmt = $pdo->prepare("
        INSERT INTO public.achievement
            (user_id, club_id, achievement_title, achievement_description, achievement_date,
             achievement_type, achievement_status, reviewed_by, reviewed_at, evidence_url)
        VALUES
            (:user_id, :club_id, :title, :description, :adate,
             :atype, 'Approved', :reviewer, NOW(), :evidence)
    ");
    $stmt->execute([
        'user_id'     => $a['user_id'],
        'club_id'     => $a['club_id'],          // null = not tied to a club
        'title'       => $a['title'],
        'description' => $a['description'],
        'adate'       => $a['date'],
        'atype'       => $a['type'],
        'reviewer'    => $reviewerId,
        'evidence'    => $a['evidence'] !== '' ? $a['evidence'] : null,
    ]);
}

// Inserts an event. $clubId = null for HEP's own events (registration opening, etc.).
function createEvent(PDO $pdo, array $e, ?int $clubId): void
{
    $stmt = $pdo->prepare("
        INSERT INTO public.event (event_name, description, start_date, end_date, location, event_status, club_id)
        VALUES (:name, :description, :start, :end, :location, 'upcoming', :club_id)
    ");
    $stmt->execute([
        'name'        => $e['event_name'],
        'description' => $e['description'] ?? '',
        'start'       => $e['start_date'],
        'end'         => $e['end_date'],
        'location'    => $e['location'],
        'club_id'     => $clubId,
    ]);
}

/* ---------- Approve / reject a change request ---------- */

// Saves the decision and, if approved, applies the change. The CALLER wraps this in a
// transaction, so a failure rolls everything back. Throws RuntimeException with a
// readable message if the stored request data is invalid.
// Returns false if the request was already reviewed, otherwise info for the notification.
function reviewChangeRequest(PDO $pdo, int $id, string $decision, string $reviewerId, string $note)
{
    // Claim the request. If it is no longer Pending, nothing is returned and we stop.
    $stmt = $pdo->prepare("
        UPDATE public.change_request
           SET status = :status, reviewed_by = :reviewer, reviewed_at = NOW(), review_feedback = :note
         WHERE request_id = :id AND status = 'Pending'
        RETURNING request_type, club_id, event_id, requested_by, payload
    ");
    $stmt->execute([
        'status'   => $decision,                 // 'Approved' or 'Rejected'
        'reviewer' => $reviewerId,
        'note'     => $note !== '' ? $note : null,
        'id'       => $id,
    ]);
    $req = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$req) {
        return false;
    }

    $type    = $req['request_type'];
    $payload = json_decode($req['payload'], true);

    // Name used in the notification message
    if ($type === 'Club Detail Change') {
        $subject = (string)queryValue($pdo, 'SELECT club_name FROM public.club WHERE club_id = :id',
                                      ['id' => (int)$req['club_id']]);
    } elseif ($type === 'Event Detail Change') {
        $subject = (string)queryValue($pdo, 'SELECT event_name FROM public.event WHERE event_id = :id',
                                      ['id' => (int)$req['event_id']]);
    } else {
        $subject = is_array($payload) ? (string)($payload['event_name'] ?? '') : '';
    }

    if ($decision === 'Approved') {
        if (!is_array($payload)) {
            throw new RuntimeException('The request data is damaged.');
        }

        if ($type === 'Club Detail Change') {
            [$clean, $errors] = cleanRequestFields($payload, CLUB_CHANGE_FIELDS);
            if ($errors || !$clean) {
                throw new RuntimeException(implode(' ', $errors) ?: 'There is nothing to change.');
            }
            if (isset($clean['category_id'])
                && !queryValue($pdo, 'SELECT 1 FROM public.category WHERE category_id = :id',
                               ['id' => (int)$clean['category_id']])) {
                throw new RuntimeException('The requested category no longer exists.');
            }
            $sets = [];
            $params = ['id' => (int)$req['club_id']];
            foreach ($clean as $field => $value) {      // $field comes from our whitelist only
                $sets[] = "$field = :$field";
                $params[$field] = $value;
            }
            $pdo->prepare('UPDATE public.club SET ' . implode(', ', $sets) . ' WHERE club_id = :id')
                ->execute($params);

        } elseif ($type === 'Event Detail Change') {
            [$clean, $errors] = cleanRequestFields($payload, EVENT_CHANGE_FIELDS);
            if ($errors || !$clean) {
                throw new RuntimeException(implode(' ', $errors) ?: 'There is nothing to change.');
            }
            $current = getEventRow($pdo, (int)$req['event_id']);
            if (!$current) {
                throw new RuntimeException('That event no longer exists.');
            }
            // The final dates (new value, or the current one if unchanged) must be in order
            $start = $clean['start_date'] ?? $current['start_date'];
            $end   = $clean['end_date']   ?? $current['end_date'];
            if (!dateOrderOk($start, $end)) {
                throw new RuntimeException('The end date is before the start date.');
            }
            $sets = [];
            $params = ['id' => (int)$req['event_id']];
            foreach ($clean as $field => $value) {
                $sets[] = "$field = :$field";
                $params[$field] = $value;
            }
            $pdo->prepare('UPDATE public.event SET ' . implode(', ', $sets) . ' WHERE event_id = :id')
                ->execute($params);

        } elseif ($type === 'New Event') {
            [$clean, $errors] = cleanRequestFields($payload, EVENT_CHANGE_FIELDS);
            foreach (['event_name', 'start_date', 'end_date', 'location'] as $required) {
                if (empty($clean[$required])) {
                    $errors[] = fieldLabel($required) . ' is missing.';
                }
            }
            if (!$errors && !dateOrderOk($clean['start_date'], $clean['end_date'])) {
                $errors[] = 'The end date is before the start date.';
            }
            if ($errors) {
                throw new RuntimeException(implode(' ', $errors));
            }
            createEvent($pdo, $clean, $req['club_id'] !== null ? (int)$req['club_id'] : null);
        }
    }

    return ['request_type' => $type, 'requested_by' => $req['requested_by'], 'subject' => $subject];
}

// Attachments for a list of feedback ids, grouped as [feedback_id => [rows]]
function getFeedbackAttachments(PDO $pdo, array $feedbackIds): array
{
    if (!$feedbackIds) {
        return [];
    }
    $ids = array_map('intval', $feedbackIds);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));   // ?,?,? (one per id)

    $stmt = $pdo->prepare(
        "SELECT feedback_id, file_name, file_path, file_type
           FROM public.feedback_attachment
          WHERE feedback_id IN ($placeholders)"
    );
    $stmt->execute($ids);

    $grouped = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $grouped[$row['feedback_id']][] = $row;
    }
    return $grouped;
}

function clubNameExists(PDO $pdo, string $name): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM public.club WHERE LOWER(club_name) = LOWER(:name)');
    $stmt->execute(['name' => $name]);
    return (bool)$stmt->fetchColumn();
}

// Creates a club and returns its new id. Empty optional fields are stored as NULL,
// because club.php prints "Not specified" for NULL but a blank for an empty string.
function createClub(PDO $pdo, array $c): int
{
    $stmt = $pdo->prepare("
        INSERT INTO public.club
            (category_id, club_name, description, activities,
             meeting_frequency, exp_requirement, membership_fee, fee_currency)
        VALUES
            (:category_id, :club_name, :description, :activities,
             :meeting_frequency, :exp_requirement, :membership_fee, 'BND')
        RETURNING club_id
    ");
    $stmt->execute([
        'category_id'       => (int)$c['category_id'],
        'club_name'         => $c['club_name'],
        'description'       => $c['description']       ?? '' ?: null,
        'activities'        => $c['activities']        ?? '' ?: null,
        'meeting_frequency' => $c['meeting_frequency'] ?? '' ?: null,
        'exp_requirement'   => $c['exp_requirement']   ?? '' ?: null,
        'membership_fee'    => $c['membership_fee'] ?? null,   // NULL = not specified, 0 = Free
    ]);
    return (int)$stmt->fetchColumn();
}
