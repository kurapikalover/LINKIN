
<?php

/* =========================
   GET ADMIN CLUBS
========================= */

function getAdminClubs($pdo, $userId)
{
    $sql = "
        SELECT
            c.club_id,
            c.club_name
        FROM membership m
        JOIN club c ON m.club_id = c.club_id
        WHERE m.user_id = :user_id
          AND m.membership_status = 'Enrolled'
          AND m.is_admin = TRUE
        ORDER BY c.club_name
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(['user_id' => $userId]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


/* =========================
   CHECK COMMITTEE ADMIN ACCESS
========================= */

function isCommitteeAdminForClub(
    PDO $pdo,
    string $userId,
    int $clubId
): bool {

    $sql = "
        SELECT EXISTS (
            SELECT 1
            FROM membership
            WHERE user_id = :user_id
              AND club_id = :club_id
              AND membership_status = 'Enrolled'
              AND is_admin = TRUE
        )
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'user_id' => $userId,
        'club_id' => $clubId
    ]);

    $result = $stmt->fetchColumn();

    return in_array(
        $result,
        [true, 1, '1', 't', 'true'],
        true
    );
}


/* =========================
   CHECK PRESIDENT ACCESS
========================= */

function isClubPresident(
    PDO $pdo,
    string $userId,
    int $clubId
): bool {

    $sql = "
        SELECT EXISTS (
            SELECT 1
            FROM membership m
            JOIN position p
                ON m.position_id = p.position_id
            WHERE m.user_id = :user_id
              AND m.club_id = :club_id
              AND m.membership_status = 'Enrolled'
              AND m.is_admin = TRUE
              AND LOWER(TRIM(p.position_name)) = 'president'
        )
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'user_id' => $userId,
        'club_id' => $clubId
    ]);

    $result = $stmt->fetchColumn();

    return in_array(
        $result,
        [true, 1, '1', 't', 'true'],
        true
    );
}


/* =========================
   GET ADMIN DETAILS
========================= */

function getAdminDetails($pdo, $userId, $clubId)
{
    $sql = "
        SELECT
            u.name,
            u.user_id,
            u.faculty,
            p.position_name
        FROM membership m
        JOIN users u ON m.user_id = u.user_id
        LEFT JOIN position p ON m.position_id = p.position_id
        WHERE m.user_id = :user_id
          AND m.club_id = :club_id
          AND m.membership_status = 'Enrolled'
          AND m.is_admin = TRUE
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'user_id' => $userId,
        'club_id' => $clubId
    ]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}


/* =========================
   GET CLUB MEMBERS
========================= */

function getClubMembers($pdo, $clubId)
{
    $sql = "
        SELECT
            u.name,
            u.user_id,
            u.faculty,
            u.email,
            m.mobile_number,
            m.is_admin,
            m.position_id,
            m.membership_type,
            p.position_name
        FROM membership m
        JOIN users u ON m.user_id = u.user_id
        LEFT JOIN position p ON m.position_id = p.position_id
        WHERE m.club_id = :club_id
          AND m.membership_status = 'Enrolled'
        ORDER BY u.name ASC
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'club_id' => $clubId
    ]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


/* =========================
   GET AVAILABLE CLUB POSITIONS
   (REMOVE DUPLICATES)
========================= */

function getClubPositions(PDO $pdo): array
{
    $sql = "
        SELECT DISTINCT ON (LOWER(TRIM(position_name)))
            position_id,
            position_name
        FROM position
        WHERE LOWER(TRIM(position_name)) <> 'president'
        ORDER BY
            LOWER(TRIM(position_name)),
            position_id ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


/* =========================
   GET INDIVIDUAL CLUB MEMBER
========================= */

function getClubMemberDetails($pdo, $clubId, $memberUserId)
{
    $sql = "
        SELECT
            u.name,
            u.user_id,
            u.email,
            u.faculty,
            m.mobile_number,
            m.is_admin,
            m.position_id,
            m.membership_type,
            p.position_name
        FROM membership m
        JOIN users u ON m.user_id = u.user_id
        LEFT JOIN position p ON m.position_id = p.position_id
        WHERE m.club_id = :club_id
          AND m.user_id = :member_user_id
          AND m.membership_status = 'Enrolled'
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'club_id' => $clubId,
        'member_user_id' => $memberUserId
    ]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}


/* =====================================================
   PRESIDENT-ONLY MEMBER MANAGEMENT
===================================================== */


/* =========================
   UPDATE MEMBER POSITION
   SUPPORTS REGULAR MEMBER
========================= */

function updateClubMemberPosition(
    PDO $pdo,
    string $presidentUserId,
    string $memberUserId,
    int $clubId,
    ?int $positionId
): bool {

    // REGULAR MEMBER
    if ($positionId === null || $positionId <= 0) {

        $sql = "
            UPDATE membership AS target

            SET membership_type = 'member',
                position_id = NULL

            WHERE target.user_id = :member_user_id
              AND target.club_id = :club_id
              AND target.membership_status = 'Enrolled'
              AND target.user_id <> :president_user_id

              AND EXISTS (
                  SELECT 1
                  FROM membership AS president_membership
                  JOIN position AS president_position
                      ON president_membership.position_id =
                         president_position.position_id
                  WHERE president_membership.user_id = :president_check_id
                    AND president_membership.club_id = target.club_id
                    AND president_membership.membership_status = 'Enrolled'
                    AND president_membership.is_admin = TRUE
                    AND LOWER(TRIM(president_position.position_name)) = 'president'
              )

              AND NOT EXISTS (
                  SELECT 1
                  FROM position AS current_position
                  WHERE current_position.position_id = target.position_id
                    AND LOWER(TRIM(current_position.position_name)) = 'president'
              )

            RETURNING target.user_id
        ";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            'member_user_id' => $memberUserId,
            'club_id' => $clubId,
            'president_user_id' => $presidentUserId,
            'president_check_id' => $presidentUserId
        ]);

        return $stmt->fetchColumn() !== false;
    }


    // COMMITTEE POSITION
    $sql = "
        UPDATE membership AS target

        SET membership_type = 'committee',
            position_id = :position_id

        WHERE target.user_id = :member_user_id
          AND target.club_id = :club_id
          AND target.membership_status = 'Enrolled'
          AND target.user_id <> :president_user_id

          AND EXISTS (
              SELECT 1
              FROM membership AS president_membership
              JOIN position AS president_position
                  ON president_membership.position_id =
                     president_position.position_id
              WHERE president_membership.user_id = :president_check_id
                AND president_membership.club_id = target.club_id
                AND president_membership.membership_status = 'Enrolled'
                AND president_membership.is_admin = TRUE
                AND LOWER(TRIM(president_position.position_name)) = 'president'
          )

          AND EXISTS (
              SELECT 1
              FROM position p
              WHERE p.position_id = :position_id_check
                AND LOWER(TRIM(p.position_name)) <> 'president'
          )

          AND NOT EXISTS (
              SELECT 1
              FROM position AS current_position
              WHERE current_position.position_id = target.position_id
                AND LOWER(TRIM(current_position.position_name)) = 'president'
          )

        RETURNING target.user_id
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'position_id' => $positionId,
        'member_user_id' => $memberUserId,
        'club_id' => $clubId,
        'president_user_id' => $presidentUserId,
        'president_check_id' => $presidentUserId,
        'position_id_check' => $positionId
    ]);

    return $stmt->fetchColumn() !== false;
}


/* =========================
   UPDATE MEMBER ADMIN STATUS
========================= */

function updateClubMemberAdminStatus(
    PDO $pdo,
    string $presidentUserId,
    string $memberUserId,
    int $clubId,
    bool $isAdmin
): bool {

    $sql = "
        UPDATE membership AS target

        SET is_admin = :is_admin

        WHERE target.user_id = :member_user_id
          AND target.club_id = :club_id
          AND target.membership_status = 'Enrolled'

          -- President cannot manage themselves.
          AND target.user_id <> :president_user_id

          -- Only the President of this club can perform this action.
          AND EXISTS (
              SELECT 1
              FROM membership AS president_membership

              JOIN position AS president_position
                ON president_membership.position_id =
                   president_position.position_id

              WHERE president_membership.user_id =
                    :president_check_id

                AND president_membership.club_id =
                    target.club_id

                AND president_membership.membership_status =
                    'Enrolled'

                AND president_membership.is_admin = TRUE

                AND LOWER(TRIM(president_position.position_name)) =
                    'president'
          )

          -- Another President cannot be modified.
          AND NOT EXISTS (
              SELECT 1
              FROM position AS current_position

              WHERE current_position.position_id =
                    target.position_id

                AND LOWER(TRIM(current_position.position_name)) =
                    'president'
          )

        RETURNING target.user_id
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->bindValue(
        ':is_admin',
        $isAdmin,
        PDO::PARAM_BOOL
    );

    $stmt->bindValue(
        ':member_user_id',
        $memberUserId,
        PDO::PARAM_STR
    );

    $stmt->bindValue(
        ':club_id',
        $clubId,
        PDO::PARAM_INT
    );

    $stmt->bindValue(
        ':president_user_id',
        $presidentUserId,
        PDO::PARAM_STR
    );

    $stmt->bindValue(
        ':president_check_id',
        $presidentUserId,
        PDO::PARAM_STR
    );

    $stmt->execute();

    return $stmt->fetchColumn() !== false;
}


/* =========================
   REMOVE CLUB MEMBER
   (SET STATUS TO DISENROLLED)
========================= */

function removeClubMember(
    PDO $pdo,
    string $presidentUserId,
    string $memberUserId,
    int $clubId
): bool {

    $sql = "
        UPDATE membership AS target

        SET membership_status = 'Disenrolled',
            is_admin = FALSE

        WHERE target.user_id = :member_user_id
          AND target.club_id = :club_id
          AND target.membership_status = 'Enrolled'

          AND target.user_id <> :president_user_id

          AND EXISTS (
              SELECT 1
              FROM membership AS president_membership
              JOIN position AS president_position
                  ON president_membership.position_id =
                     president_position.position_id
              WHERE president_membership.user_id = :president_check_id
                AND president_membership.club_id = target.club_id
                AND president_membership.membership_status = 'Enrolled'
                AND president_membership.is_admin = TRUE
                AND LOWER(TRIM(president_position.position_name)) = 'president'
          )

          AND NOT EXISTS (
              SELECT 1
              FROM position AS target_position
              WHERE target_position.position_id = target.position_id
                AND LOWER(TRIM(target_position.position_name)) = 'president'
          )

        RETURNING target.user_id
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'member_user_id' => $memberUserId,
        'club_id' => $clubId,
        'president_user_id' => $presidentUserId,
        'president_check_id' => $presidentUserId
    ]);

    return $stmt->fetchColumn() !== false;
}


/* =========================
   UPDATE MEMBER MOBILE NUMBER
========================= */

function updateClubMemberMobileNumber(
    PDO $pdo,
    string $adminUserId,
    string $memberUserId,
    int $clubId,
    ?string $mobileNumber
): bool {

    if ($mobileNumber !== null) {
        $mobileNumber = trim($mobileNumber);

        if ($mobileNumber === '') {
            $mobileNumber = null;
        }
    }

    $sql = "
        UPDATE membership AS target
        SET mobile_number = :mobile_number
        WHERE target.user_id = :member_user_id
          AND target.club_id = :club_id
          AND target.membership_status = 'Enrolled'

          AND EXISTS (
              SELECT 1
              FROM membership AS admin_membership
              WHERE admin_membership.user_id = :admin_user_id
                AND admin_membership.club_id = target.club_id
                AND admin_membership.membership_status = 'Enrolled'
                AND admin_membership.is_admin = TRUE
          )
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'mobile_number' => $mobileNumber,
        'member_user_id' => $memberUserId,
        'club_id' => $clubId,
        'admin_user_id' => $adminUserId
    ]);

    return $stmt->rowCount() > 0;
}


/* =========================
   GET CLUB EVENTS
========================= */

function getClubEvents($pdo, $clubId)
{
    $sql = "
        SELECT
            event_id,
            event_name,
            description,
            start_date,
            end_date,
            location,
            CASE
                WHEN event_status = 'cancelled' THEN 'cancelled'
                WHEN CURRENT_DATE < start_date THEN 'upcoming'
                WHEN CURRENT_DATE BETWEEN start_date AND end_date THEN 'ongoing'
                WHEN CURRENT_DATE > end_date THEN 'completed'
            END AS event_status
        FROM public.event
        WHERE club_id = :club_id
          AND archived_at IS NULL
          AND event_status <> 'archived'
        ORDER BY
            CASE
                WHEN event_status = 'cancelled' THEN 4
                WHEN CURRENT_DATE < start_date THEN 1
                WHEN CURRENT_DATE BETWEEN start_date AND end_date THEN 2
                WHEN CURRENT_DATE > end_date THEN 3
            END,
            start_date ASC
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'club_id' => $clubId
    ]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


/* =========================
   GET CLUB NAME
========================= */

function getClubName($pdo, $clubId)
{
    $sql = "
        SELECT club_name
        FROM club
        WHERE club_id = :club_id
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'club_id' => $clubId
    ]);

    return $stmt->fetchColumn();
}


/* =========================
   GET CLUB IMAGE
========================= */

function getClubImage($pdo, $clubId)
{
    $sql = "
        SELECT
            image_id,
            storage_path,
            caption
        FROM club_image
        WHERE club_id = :club_id
          AND is_primary = TRUE
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'club_id' => $clubId
    ]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}


/* =========================
   GET EVENT IMAGES
========================= */

function getEventImages($pdo, $eventId)
{
    $sql = "
        SELECT
            event_image_id,
            image_url,
            is_primary,
            created_at
        FROM event_image
        WHERE event_id = :event_id
        ORDER BY
            is_primary DESC,
            created_at ASC
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'event_id' => $eventId
    ]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


/* =====================================================
   COMMITTEE ADMIN FEEDBACK
===================================================== */


/* =========================
   GET CLUB FEEDBACK
========================= */

function getClubFeedback(
    PDO $pdo,
    int $clubId,
    string $search = '',
    string $status = 'Pending'
): array {

    $allowedStatuses = [
        'Pending',
        'Reviewed',
        'Archived'
    ];

    if (!in_array($status, $allowedStatuses, true)) {
        $status = 'Pending';
    }

    $sql = "
        SELECT
            f.feedback_id,
            f.user_id,
            f.feedback_title,
            f.feedback_text,
            f.feedback_date,
            f.feedback_status,
            u.name AS student_name,
            (
                SELECT COUNT(*)
                FROM public.feedback_attachment fa
                WHERE fa.feedback_id = f.feedback_id
            ) AS attachment_count
        FROM public.feedback f
        LEFT JOIN public.users u
            ON u.user_id = f.user_id
        WHERE f.recipient_type = 'Club Feedback'
          AND f.recipient_club_id = :club_id
          AND f.feedback_status = :status
    ";

    $params = [
        'club_id' => $clubId,
        'status' => $status
    ];

    if ($search !== '') {

        $sql .= "
            AND (
                COALESCE(f.feedback_title, '') ILIKE :search
                OR COALESCE(f.feedback_text, '') ILIKE :search
                OR COALESCE(u.name, '') ILIKE :search
                OR CAST(f.user_id AS TEXT) ILIKE :search
            )
        ";

        $params['search'] = '%' . $search . '%';
    }

    $sql .= "
        ORDER BY f.feedback_date DESC, f.feedback_id DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


/* =========================
   GET CLUB FEEDBACK COUNTS
========================= */

function getClubFeedbackCounts(
    PDO $pdo,
    int $clubId
): array {

    $sql = "
        SELECT
            COUNT(*) FILTER (
                WHERE feedback_status = 'Pending'
            ) AS pending_count,

            COUNT(*) FILTER (
                WHERE feedback_status = 'Reviewed'
            ) AS reviewed_count,

            COUNT(*) FILTER (
                WHERE feedback_status = 'Archived'
            ) AS archived_count

        FROM public.feedback
        WHERE recipient_type = 'Club Feedback'
          AND recipient_club_id = :club_id
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'club_id' => $clubId
    ]);

    $counts = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    return [
        'Pending' => (int) ($counts['pending_count'] ?? 0),
        'Reviewed' => (int) ($counts['reviewed_count'] ?? 0),
        'Archived' => (int) ($counts['archived_count'] ?? 0)
    ];
}


/* =========================
   GET ATTACHMENTS FOR ONE
   CLUB FEEDBACK ITEM
========================= */

function getClubFeedbackAttachments(
    PDO $pdo,
    int $feedbackId,
    int $clubId
): array {

    $sql = "
        SELECT
            fa.attachment_id,
            fa.feedback_id,
            fa.file_name,
            fa.file_path,
            fa.file_type
        FROM public.feedback_attachment fa
        JOIN public.feedback f
            ON f.feedback_id = fa.feedback_id
        WHERE fa.feedback_id = :feedback_id
          AND f.recipient_type = 'Club Feedback'
          AND f.recipient_club_id = :club_id
        ORDER BY fa.attachment_id ASC
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'feedback_id' => $feedbackId,
        'club_id' => $clubId
    ]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


/* =========================
   MARK CLUB FEEDBACK REVIEWED
========================= */

function markClubFeedbackReviewed(
    PDO $pdo,
    int $feedbackId,
    int $clubId,
    string $adminUserId
): string|false {

    $sql = "
        UPDATE public.feedback AS f
        SET feedback_status = 'Reviewed'
        WHERE f.feedback_id = :feedback_id
          AND f.recipient_type = 'Club Feedback'
          AND f.recipient_club_id = :club_id
          AND f.feedback_status = 'Pending'

          AND EXISTS (
              SELECT 1
              FROM public.membership m
              WHERE m.user_id = :admin_user_id
                AND m.club_id = f.recipient_club_id
                AND m.membership_status = 'Enrolled'
                AND m.is_admin = TRUE
          )

        RETURNING f.user_id
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'feedback_id' => $feedbackId,
        'club_id' => $clubId,
        'admin_user_id' => $adminUserId
    ]);

    $studentId = $stmt->fetchColumn();

    return $studentId !== false
        ? (string) $studentId
        : false;
}


/* =========================
   ARCHIVE CLUB FEEDBACK
========================= */

function archiveClubFeedback(
    PDO $pdo,
    int $feedbackId,
    int $clubId,
    string $adminUserId
): bool {

    $sql = "
        UPDATE public.feedback AS f
        SET feedback_status = 'Archived'
        WHERE f.feedback_id = :feedback_id
          AND f.recipient_type = 'Club Feedback'
          AND f.recipient_club_id = :club_id
          AND f.feedback_status IN ('Pending', 'Reviewed')

          AND EXISTS (
              SELECT 1
              FROM public.membership m
              WHERE m.user_id = :admin_user_id
                AND m.club_id = f.recipient_club_id
                AND m.membership_status = 'Enrolled'
                AND m.is_admin = TRUE
          )

        RETURNING f.feedback_id
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'feedback_id' => $feedbackId,
        'club_id' => $clubId,
        'admin_user_id' => $adminUserId
    ]);

    return $stmt->fetchColumn() !== false;
}

?>
