
<?php

// Retrieve one club using its ID.
function getClubById(PDO $pdo, int $clubId)
{
    $sql = "
        SELECT
            c.club_id,
            c.club_name,
            c.description,
            c.activities,
            c.exp_requirement,
            c.exp_level,
            c.membership_fee,
            c.fee_currency,
            cat.category_name
        FROM public.club AS c
        LEFT JOIN public.category AS cat
            ON c.category_id = cat.category_id
        WHERE c.club_id = :club_id
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(['club_id' => $clubId]);

    $club = $stmt->fetch(PDO::FETCH_ASSOC);

    return $club ?: false;
}


// Retrieve all meeting schedules belonging to a club.
function getClubMeetingSchedules(PDO $pdo, int $clubId): array
{
    $sql = "
        SELECT
            schedule_id,
            meeting_frequency,
            meeting_day,
            start_time,
            end_time,
            custom_schedule
        FROM public.club_meeting_schedule
        WHERE club_id = :club_id
        ORDER BY
            CASE meeting_day
                WHEN 'Monday' THEN 1
                WHEN 'Tuesday' THEN 2
                WHEN 'Wednesday' THEN 3
                WHEN 'Thursday' THEN 4
                WHEN 'Friday' THEN 5
                WHEN 'Saturday' THEN 6
                WHEN 'Sunday' THEN 7
                ELSE 8
            END,
            start_time NULLS LAST;
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(['club_id' => $clubId]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


// Retrieve all social media links belonging to a club.
function getClubSocialLinks(PDO $pdo, int $clubId)
{
    $sql = "
        SELECT
            platform,
            social_media_name,
            account_url
        FROM public.club_social_media
        WHERE club_id = :club_id
        ORDER BY platform
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(['club_id' => $clubId]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


// Retrieve all clubs.
function getAllClubs(PDO $pdo): array
{
    $sql = "
        SELECT
            c.club_id,
            c.club_name,
            c.description,
            cat.category_name,
            ci.storage_path AS image_url
        FROM public.club AS c
        LEFT JOIN public.category AS cat
            ON c.category_id = cat.category_id
        LEFT JOIN LATERAL (
            SELECT storage_path
            FROM public.club_image
            WHERE club_id = c.club_id
            ORDER BY is_primary DESC NULLS LAST,
                     uploaded_at DESC,
                     image_id ASC
            LIMIT 1
        ) AS ci ON TRUE
        ORDER BY c.club_name;
    ";

    $stmt = $pdo->query($sql);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

?>
