
<?php
// All database access for the HEP Admin pages.
// Use prepared statements for values received from users.

/* =========================
   ACHIEVEMENTS
========================= */

// Achievements waiting for review.
function getPendingAchievements(PDO $pdo): array
{
    $sql = "
        SELECT
            a.achievement_id,
            a.achievement_title,
            a.achievement_description,
            a.achievement_type,
            a.achievement_date,
            a.evidence_url,
            a.user_id,
            u.name AS student_name,
            c.club_name
        FROM public.achievement AS a
        JOIN public.users AS u
            ON u.user_id = a.user_id
        LEFT JOIN public.club AS c
            ON c.club_id = a.club_id
        WHERE a.achievement_status = 'Pending'
        ORDER BY a.achievement_date DESC
    ";

    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

// One pending achievement.
function getPendingAchievementById(PDO $pdo, int $id)
{
    $sql = "
        SELECT
            a.achievement_id,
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
        JOIN public.users AS u
            ON u.user_id = a.user_id
        LEFT JOIN public.club AS c
            ON c.club_id = a.club_id
        WHERE a.achievement_id = :id
          AND a.achievement_status = 'Pending'
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(['id' => $id]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Approve or reject an achievement.
function reviewAchievement(
    PDO $pdo,
    int $id,
    string $decision,
    string $reviewerId,
    string $note
) {
    $sql = "
        UPDATE public.achievement
        SET
            achievement_status = :decision,
            reviewed_by = :reviewer,
            reviewed_at = NOW(),
            review_feedback = :note
        WHERE achievement_id = :id
          AND achievement_status = 'Pending'
        RETURNING user_id, achievement_title
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'decision' => $decision,
        'reviewer' => $reviewerId,
        'note' => $note !== '' ? $note : null,
        'id' => $id,
    ]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}


/* =========================
   CHANGE REQUESTS
========================= */

// New Event, Club Detail Change, Event Detail Change.
function getPendingChangeRequests(PDO $pdo): array
{
    $sql = "
        SELECT
            r.request_id,
            r.request_type,
            r.club_id,
            r.event_id,
            r.payload,
            r.created_at,
            r.requested_by,
            u.name AS requester_name,
            c.club_name,
            e.event_name
        FROM public.change_request AS r
        JOIN public.users AS u
            ON u.user_id = r.requested_by
        LEFT JOIN public.club AS c
            ON c.club_id = r.club_id
        LEFT JOIN public.event AS e
            ON e.event_id = r.event_id
        WHERE r.status = 'Pending'
        ORDER BY r.created_at DESC
    ";

    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}


/* =========================
   FEEDBACK
========================= */

// HEP sees only Club Complaints & Concerns.
// user_id is deliberately not selected.
function getActiveFeedback(PDO $pdo): array
{
    $sql = "
        SELECT
            f.feedback_id,
            f.feedback_title,
            f.feedback_text,
            f.feedback_date,
            c.club_name
        FROM public.feedback AS f
        LEFT JOIN public.club AS c
            ON c.club_id = f.recipient_club_id
        WHERE f.feedback_status <> 'Archived'
          AND f.recipient_type = :type
        ORDER BY f.feedback_date DESC
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'type' => FEEDBACK_FOR_HEP
    ]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Archive feedback without deleting it.
function archiveFeedback(PDO $pdo, int $feedbackId): bool
{
    $stmt = $pdo->prepare("
        UPDATE public.feedback
        SET feedback_status = 'Archived'
        WHERE feedback_id = :id
    ");

    return $stmt->execute([
        'id' => $feedbackId
    ]);
}


/* =========================
   LOOKUPS
========================= */

// Returns [category_id => category_name].
function getCategoryNames(PDO $pdo): array
{
    $rows = $pdo->query("
        SELECT category_id, category_name
        FROM public.category
    ")->fetchAll(PDO::FETCH_ASSOC);

    return array_column(
        $rows,
        'category_name',
        'category_id'
    );
}

// Get all clubs for dropdown menus.
function getClubOptions(PDO $pdo): array
{
    return $pdo->query("
        SELECT club_id, club_name
        FROM public.club
        ORDER BY club_name
    ")->fetchAll(PDO::FETCH_ASSOC);
}


/* =========================
   CLUB AND EVENT DETAILS
========================= */

// Current club values for comparison with a Club Detail Change.
//
// meeting_frequency is retrieved from club_meeting_schedule,
// not from the club table.
function getClubRow(PDO $pdo, int $clubId)
{
    $sql = "
        SELECT
            c.club_id,
            c.category_id,
            c.club_name,
            c.description,
            c.activities,
            c.exp_requirement,
            c.membership_fee,
            c.fee_currency,
            c.exp_level,

            (
                SELECT cms.meeting_frequency
                FROM public.club_meeting_schedule AS cms
                WHERE cms.club_id = c.club_id
                ORDER BY cms.schedule_id
                LIMIT 1
            ) AS meeting_frequency

        FROM public.club AS c
        WHERE c.club_id = :id
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'id' => $clubId
    ]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Get all meeting schedule rows for a club.
function getClubMeetingScheduleRows(PDO $pdo, int $clubId): array
{
    $stmt = $pdo->prepare("
        SELECT
            schedule_id,
            club_id,
            meeting_frequency,
            meeting_day,
            start_time,
            end_time,
            custom_schedule
        FROM public.club_meeting_schedule
        WHERE club_id = :id
        ORDER BY schedule_id
    ");

    $stmt->execute([
        'id' => $clubId
    ]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Current event values for comparison with an Event Detail Change.
function getEventRow(PDO $pdo, int $eventId)
{
    $sql = "
        SELECT
            event_id,
            event_name,
            description,
            start_date,
            end_date,
            location
        FROM public.event
        WHERE event_id = :id
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'id' => $eventId
    ]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}


/* =========================
   EXISTENCE CHECKS
========================= */

// Check whether a student exists.
function studentExists(PDO $pdo, string $userId): bool
{
    $stmt = $pdo->prepare("
        SELECT 1
        FROM public.users
        WHERE user_id = :id
          AND user_type = 'Student'
    ");

    $stmt->execute([
        'id' => $userId
    ]);

    return (bool)$stmt->fetchColumn();
}

// Check whether a club exists.
function clubExists(PDO $pdo, int $clubId): bool
{
    $stmt = $pdo->prepare("
        SELECT 1
        FROM public.club
        WHERE club_id = :id
    ");

    $stmt->execute([
        'id' => $clubId
    ]);

    return (bool)$stmt->fetchColumn();
}

// Return the first column of the first row.
function queryValue(PDO $pdo, string $sql, array $params)
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchColumn();
}


/* =========================
   ADD ACHIEVEMENT
========================= */

// HEP adds an achievement for a student.
// It is saved as already Approved.
function createApprovedAchievement(
    PDO $pdo,
    array $a,
    string $reviewerId
): void {

    $sql = "
        INSERT INTO public.achievement (
            user_id,
            club_id,
            achievement_title,
            achievement_description,
            achievement_date,
            achievement_type,
            achievement_status,
            reviewed_by,
            reviewed_at,
            evidence_url
        )
        VALUES (
            :user_id,
            :club_id,
            :title,
            :description,
            :adate,
            :atype,
            'Approved',
            :reviewer,
            NOW(),
            :evidence
        )
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'user_id' => $a['user_id'],
        'club_id' => $a['club_id'],
        'title' => $a['title'],
        'description' => $a['description'],
        'adate' => $a['date'],
        'atype' => $a['type'],
        'reviewer' => $reviewerId,
        'evidence' => $a['evidence'] !== ''
            ? $a['evidence']
            : null,
    ]);
}


/* =========================
   ADD EVENT
========================= */

// Inserts an event.
// $clubId = null for HEP's own events.
function createEvent(
    PDO $pdo,
    array $e,
    ?int $clubId
): void {

    $sql = "
        INSERT INTO public.event (
            event_name,
            description,
            start_date,
            end_date,
            location,
            event_status,
            club_id
        )
        VALUES (
            :name,
            :description,
            :start,
            :end,
            :location,
            'upcoming',
            :club_id
        )
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'name' => $e['event_name'],
        'description' => $e['description'] ?? '',
        'start' => $e['start_date'],
        'end' => $e['end_date'],
        'location' => $e['location'],
        'club_id' => $clubId,
    ]);
}


/* =========================
   MEETING SCHEDULE UPDATE
========================= */

// Update the meeting frequency in club_meeting_schedule.
//
// If the club already has schedule rows, update their frequency.
// If it has no schedule row, create one.
//
// Other schedule information is preserved.
function updateClubMeetingFrequency(
    PDO $pdo,
    int $clubId,
    string $meetingFrequency
): void {

    $meetingFrequency = trim($meetingFrequency);

    if ($meetingFrequency === '') {
        throw new RuntimeException(
            'Meeting frequency cannot be empty.'
        );
    }

    if (mb_strlen($meetingFrequency) > 100) {
        throw new RuntimeException(
            'Meeting frequency is too long.'
        );
    }

    // Check whether the club already has a meeting schedule.
    $stmt = $pdo->prepare("
        SELECT schedule_id
        FROM public.club_meeting_schedule
        WHERE club_id = :club_id
        ORDER BY schedule_id
        FOR UPDATE
    ");

    $stmt->execute([
        'club_id' => $clubId
    ]);

    $scheduleIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if ($scheduleIds) {

        // Update the existing schedule rows.
        $update = $pdo->prepare("
            UPDATE public.club_meeting_schedule
            SET meeting_frequency = :frequency
            WHERE club_id = :club_id
        ");

        $update->execute([
            'frequency' => $meetingFrequency,
            'club_id' => $clubId
        ]);

    } else {

        // Create a schedule row if one does not exist.
        $insert = $pdo->prepare("
            INSERT INTO public.club_meeting_schedule (
                club_id,
                meeting_frequency
            )
            VALUES (
                :club_id,
                :frequency
            )
        ");

        $insert->execute([
            'club_id' => $clubId,
            'frequency' => $meetingFrequency
        ]);
    }
}


/* =========================
   APPROVE / REJECT CHANGE REQUEST
========================= */

// Saves the decision and applies the change if approved.
// The caller should wrap this function in a transaction.
//
// Returns false if already reviewed.
// Otherwise returns information for the notification.
function reviewChangeRequest(
    PDO $pdo,
    int $id,
    string $decision,
    string $reviewerId,
    string $note
) {

    if (!in_array($decision, ['Approved', 'Rejected'], true)) {
        throw new RuntimeException(
            'Invalid review decision.'
        );
    }

    // Claim the request.
    $sql = "
        UPDATE public.change_request
        SET
            status = :status,
            reviewed_by = :reviewer,
            reviewed_at = NOW(),
            review_feedback = :note
        WHERE request_id = :id
          AND status = 'Pending'
        RETURNING
            request_type,
            club_id,
            event_id,
            requested_by,
            payload
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'status' => $decision,
        'reviewer' => $reviewerId,
        'note' => $note !== '' ? $note : null,
        'id' => $id,
    ]);

    $req = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$req) {
        return false;
    }

    $type = $req['request_type'];

    // PostgreSQL JSONB may be returned as a string.
    $payload = is_array($req['payload'])
        ? $req['payload']
        : json_decode($req['payload'] ?? '[]', true);

    if (!is_array($payload)) {
        throw new RuntimeException(
            'The request data is damaged.'
        );
    }

    // Get the subject name for the notification.
    if ($type === 'Club Detail Change') {

        $subject = (string)queryValue(
            $pdo,
            "SELECT club_name
             FROM public.club
             WHERE club_id = :id",
            ['id' => (int)$req['club_id']]
        );

    } elseif ($type === 'Event Detail Change') {

        $subject = (string)queryValue(
            $pdo,
            "SELECT event_name
             FROM public.event
             WHERE event_id = :id",
            ['id' => (int)$req['event_id']]
        );

    } else {

        $subject = (string)($payload['event_name'] ?? '');
    }

    // Apply the requested change only when approved.
    if ($decision === 'Approved') {

        /* ---------- CLUB DETAIL CHANGE ---------- */

        if ($type === 'Club Detail Change') {

            $clubId = (int)$req['club_id'];

            if ($clubId < 1 || !clubExists($pdo, $clubId)) {
                throw new RuntimeException(
                    'The requested club no longer exists.'
                );
            }

            // Meeting frequency belongs to club_meeting_schedule,
            // so remove it before cleaning the normal club fields.
            $hasMeetingFrequency = array_key_exists(
                'meeting_frequency',
                $payload
            );

            $meetingFrequency = $hasMeetingFrequency
                ? trim((string)$payload['meeting_frequency'])
                : null;

            unset($payload['meeting_frequency']);

            // Clean the remaining club table fields.
            [$clean, $errors] = cleanRequestFields(
                $payload,
                CLUB_CHANGE_FIELDS
            );

            if ($errors) {
                throw new RuntimeException(
                    implode(' ', $errors)
                );
            }

            // Validate category if it is being changed.
            if (isset($clean['category_id'])) {

                $categoryExists = queryValue(
                    $pdo,
                    "SELECT 1
                     FROM public.category
                     WHERE category_id = :id",
                    ['id' => (int)$clean['category_id']]
                );

                if (!$categoryExists) {
                    throw new RuntimeException(
                        'The requested category no longer exists.'
                    );
                }
            }

            // Update normal club fields if any were requested.
            if ($clean) {

                $sets = [];
                $params = [
                    'id' => $clubId
                ];

                foreach ($clean as $field => $value) {
                    $sets[] = "$field = :$field";
                    $params[$field] = $value;
                }

                $updateSql = "
                    UPDATE public.club
                    SET " . implode(', ', $sets) . "
                    WHERE club_id = :id
                ";

                $pdo->prepare($updateSql)->execute($params);
            }

            // Update meeting frequency separately.
            if ($hasMeetingFrequency) {

                updateClubMeetingFrequency(
                    $pdo,
                    $clubId,
                    $meetingFrequency
                );
            }

            // There must be at least one recognised change.
            if (!$clean && !$hasMeetingFrequency) {
                throw new RuntimeException(
                    'There is nothing to change.'
                );
            }


        /* ---------- EVENT DETAIL CHANGE ---------- */

        } elseif ($type === 'Event Detail Change') {

            $eventId = (int)$req['event_id'];

            $current = getEventRow(
                $pdo,
                $eventId
            );

            if (!$current) {
                throw new RuntimeException(
                    'That event no longer exists.'
                );
            }

            [$clean, $errors] = cleanRequestFields(
                $payload,
                EVENT_CHANGE_FIELDS
            );

            if ($errors || !$clean) {
                throw new RuntimeException(
                    implode(' ', $errors)
                    ?: 'There is nothing to change.'
                );
            }

            // Check the final dates.
            $start = $clean['start_date']
                ?? $current['start_date'];

            $end = $clean['end_date']
                ?? $current['end_date'];

            if (!dateOrderOk($start, $end)) {
                throw new RuntimeException(
                    'The end date is before the start date.'
                );
            }

            $sets = [];
            $params = [
                'id' => $eventId
            ];

            foreach ($clean as $field => $value) {
                $sets[] = "$field = :$field";
                $params[$field] = $value;
            }

            $updateSql = "
                UPDATE public.event
                SET " . implode(', ', $sets) . "
                WHERE event_id = :id
            ";

            $pdo->prepare($updateSql)->execute($params);


        /* ---------- NEW EVENT ---------- */

        } elseif ($type === 'New Event') {

            [$clean, $errors] = cleanRequestFields(
                $payload,
                EVENT_CHANGE_FIELDS
            );

            // Required fields.
            foreach (
                ['event_name', 'start_date', 'end_date', 'location']
                as $required
            ) {
                if (empty($clean[$required])) {
                    $errors[] = fieldLabel($required)
                        . ' is missing.';
                }
            }

            if (
                !$errors
                && !dateOrderOk(
                    $clean['start_date'],
                    $clean['end_date']
                )
            ) {
                $errors[] = 'The end date is before the start date.';
            }

            if ($errors) {
                throw new RuntimeException(
                    implode(' ', $errors)
                );
            }

            createEvent(
                $pdo,
                $clean,
                $req['club_id'] !== null
                    ? (int)$req['club_id']
                    : null
            );

        } else {

            throw new RuntimeException(
                'Unknown request type.'
            );
        }
    }

    return [
        'request_type' => $type,
        'requested_by' => $req['requested_by'],
        'subject' => $subject
    ];
}


/* =========================
   FEEDBACK ATTACHMENTS
========================= */

// Returns:
// [feedback_id => [attachment rows]]
function getFeedbackAttachments(
    PDO $pdo,
    array $feedbackIds
): array {

    if (!$feedbackIds) {
        return [];
    }

    $ids = array_map('intval', $feedbackIds);

    $placeholders = implode(
        ',',
        array_fill(0, count($ids), '?')
    );

    $sql = "
        SELECT
            feedback_id,
            file_name,
            file_path,
            file_type
        FROM public.feedback_attachment
        WHERE feedback_id IN ($placeholders)
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($ids);

    $grouped = [];

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $grouped[$row['feedback_id']][] = $row;
    }

    return $grouped;
}


/* =========================
   CLUB HELPERS
========================= */

// Check whether a club name already exists.
function clubNameExists(PDO $pdo, string $name): bool
{
    $stmt = $pdo->prepare("
        SELECT 1
        FROM public.club
        WHERE LOWER(club_name) = LOWER(:name)
    ");

    $stmt->execute([
        'name' => $name
    ]);

    return (bool)$stmt->fetchColumn();
}

// Creates a club and returns its new ID.
//
// Uses the actual club table columns:
// category_id, club_name, description, activities,
// exp_requirement, membership_fee, fee_currency, exp_level.
function createClub(PDO $pdo, array $c): int
{
    // Convert experience requirement into a PostgreSQL boolean value.
    $experienceRequired = $c['exp_requirement'] ?? false;

    if (is_bool($experienceRequired)) {
        $experienceRequired = $experienceRequired ? 'true' : 'false';
    } else {
        $experienceRequired = strtolower(trim((string)$experienceRequired));

        if (in_array($experienceRequired, ['true', '1', 'yes', 'required'], true)) {
            $experienceRequired = 'true';
        } elseif (in_array($experienceRequired, ['false', '0', 'no', 'not required'], true)) {
            $experienceRequired = 'false';
        } else {
            throw new RuntimeException(
                'Invalid experience requirement.'
            );
        }
    }

    $sql = "
        INSERT INTO public.club (
            category_id,
            club_name,
            description,
            activities,
            exp_requirement,
            membership_fee,
            fee_currency,
            exp_level
        )
        VALUES (
            :category_id,
            :club_name,
            :description,
            :activities,
            :exp_requirement,
            :membership_fee,
            :fee_currency,
            :exp_level
        )
        RETURNING club_id
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'category_id' => (int)$c['category_id'],

        'club_name' => $c['club_name'],

        'description' => !empty($c['description'])
            ? $c['description']
            : null,

        'activities' => !empty($c['activities'])
            ? $c['activities']
            : null,

        'exp_requirement' => $experienceRequired,

        // NULL = not specified, 0 = Free.
        'membership_fee' => (
            isset($c['membership_fee'])
            && $c['membership_fee'] !== ''
        )
            ? $c['membership_fee']
            : null,

        'fee_currency' => !empty($c['fee_currency'])
            ? $c['fee_currency']
            : 'BND',

        // Only meaningful when experience is required.
        'exp_level' => (
            $experienceRequired === 'true'
            && !empty($c['exp_level'])
        )
            ? $c['exp_level']
            : null,
    ]);

    return (int)$stmt->fetchColumn();
}
