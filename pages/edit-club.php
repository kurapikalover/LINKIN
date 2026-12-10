
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/functions.php';
require_once __DIR__ . '/../php/com_admin_funct.php';

// ======================================
// HELPER: GET SAFE STRING INPUT
// ======================================

function getPostString(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;

    return is_string($value) ? trim($value) : $default;
}

// ======================================
// HELPER: VALIDATE TIME
// ======================================

function isValidMeetingTime(string $time): bool
{
    if ($time === '') {
        return true;
    }

    $dateTime = DateTime::createFromFormat('!H:i', $time);

    return $dateTime !== false
        && $dateTime->format('H:i') === $time;
}

// ======================================
// JSON RESPONSE
// ======================================

function sendJsonResponse(
    bool $success,
    string $message,
    int $statusCode = 200
): void {

    http_response_code($statusCode);

    header('Content-Type: application/json; charset=utf-8');

    echo json_encode([
        'success' => $success,
        'message' => $message
    ]);

    exit;
}

// ======================================
// REQUEST METHOD
// ======================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJsonResponse(false, 'Invalid request method.', 405);
}

// ======================================
// LOGIN CHECK
// ======================================

if (!isset($_SESSION['user_id'])) {
    sendJsonResponse(
        false,
        'Your session has expired. Please log in again.',
        401
    );
}

$userId = $_SESSION['user_id'];

// ======================================
// CLUB ID
// ======================================

$clubIdInput = $_POST['club_id'] ?? '';

$clubId = is_string($clubIdInput)
    ? filter_var($clubIdInput, FILTER_VALIDATE_INT)
    : false;

if (!$clubId || $clubId <= 0) {
    sendJsonResponse(false, 'Invalid club ID.', 400);
}

// ======================================
// CHECK COMMITTEE ADMIN PERMISSION
// ======================================

try {

    $adminClubs = getAdminClubs($pdo, $userId);

    $allowedClubIds = array_map(
        'intval',
        array_column($adminClubs, 'club_id')
    );

    if (!in_array((int)$clubId, $allowedClubIds, true)) {

        sendJsonResponse(
            false,
            'You are not authorised to edit this club.',
            403
        );

    }

} catch (Throwable $e) {

    error_log($e->getMessage());

    sendJsonResponse(
        false,
        'Unable to verify your club permissions.',
        500
    );

}

// ======================================
// CHECK CLUB EXISTS
// ======================================

try {

    $clubCheck = $pdo->prepare("
        SELECT club_id
        FROM public.club
        WHERE club_id = :club_id
    ");

    $clubCheck->execute([
        'club_id' => $clubId
    ]);

    if (!$clubCheck->fetch(PDO::FETCH_ASSOC)) {
        sendJsonResponse(false, 'Club not found.', 404);
    }

} catch (Throwable $e) {

    error_log($e->getMessage());

    sendJsonResponse(
        false,
        'Unable to verify the club.',
        500
    );

}

// ======================================
// CHECK CSRF TOKEN
// ======================================

$submittedToken = getPostString('csrf_token');

if (
    empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $submittedToken)
) {

    sendJsonResponse(
        false,
        'Invalid request. Please refresh the page and try again.',
        403
    );

}

// ======================================
// GET FORM VALUES
// ======================================

$errorMessage = '';

$clubName = getPostString('club_name');
$description = getPostString('description');
$activities = getPostString('activities');

$expRequirementInput = getPostString('exp_requirement');

$membershipFeeInput = getPostString('membership_fee');
$feeCurrency = strtoupper(getPostString('fee_currency'));

// One shared frequency for the entire club.
$meetingFrequency = getPostString('meeting_frequency');

$submittedSocialLinks = $_POST['social_links'] ?? [];
$submittedMeetingSchedules = $_POST['meeting_schedules'] ?? [];

$newImagePath = null;
$oldImagePath = null;

// ======================================
// VALIDATE EXPERIENCE REQUIREMENT
// ======================================

$allowedExperienceLevels = [
    'none',
    'Basic',
    'Intermediate',
    'Advanced'
];

$expRequirement = null;
$expLevel = null;

if (!in_array(
    $expRequirementInput,
    $allowedExperienceLevels,
    true
)) {

    $errorMessage = 'Please select a valid experience requirement.';

} else {

    if ($expRequirementInput === 'none') {

        $expRequirement = false;
        $expLevel = null;

    } else {

        $expRequirement = true;
        $expLevel = $expRequirementInput;

    }

}

// ======================================
// VALIDATE CLUB NAME
// ======================================

if ($errorMessage === '' && $clubName === '') {
    $errorMessage = 'Please enter a club name.';
}

// ======================================
// VALIDATE MEMBERSHIP FEE
// ======================================

$membershipFee = null;

if ($errorMessage === '' && $membershipFeeInput !== '') {

    if (
        !is_numeric($membershipFeeInput) ||
        (float)$membershipFeeInput < 0
    ) {

        $errorMessage = 'Please enter a valid membership fee.';

    } else {

        $membershipFee = (float)$membershipFeeInput;

    }

}

// ======================================
// VALIDATE CURRENCY
// ======================================

if (
    $errorMessage === '' &&
    !preg_match('/^[A-Z]{3}$/', $feeCurrency)
) {

    $errorMessage = 'Please enter a valid three-letter currency code.';

}

// ======================================
// VALIDATE MEETING SCHEDULES
// ======================================

$allowedMeetingFrequencies = [
    'Once a week',
    'Twice a week',
    'Once every two weeks',
    'Once a month',
    'Once per semester',
    'Flexible'
];

$allowedMeetingDays = [
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday',
    'Sunday',
    'Flexible'
];

$cleanMeetingSchedules = [];

if (!is_array($submittedMeetingSchedules)) {

    $errorMessage = 'Invalid meeting schedule information.';

} elseif ($errorMessage === '') {

    // ----------------------------------
    // CHECK WHETHER ANY SCHEDULE EXISTS
    // ----------------------------------

    $hasMeetingSchedule = false;

    foreach ($submittedMeetingSchedules as $schedule) {

        if (!is_array($schedule)) {
            continue;
        }

        $day = trim(
            is_string($schedule['meeting_day'] ?? null)
                ? $schedule['meeting_day']
                : ''
        );

        $startTime = trim(
            is_string($schedule['start_time'] ?? null)
                ? $schedule['start_time']
                : ''
        );

        $endTime = trim(
            is_string($schedule['end_time'] ?? null)
                ? $schedule['end_time']
                : ''
        );

        $customSchedule = trim(
            is_string($schedule['custom_schedule'] ?? null)
                ? $schedule['custom_schedule']
                : ''
        );

        if (
            $day !== '' ||
            $startTime !== '' ||
            $endTime !== '' ||
            $customSchedule !== ''
        ) {

            $hasMeetingSchedule = true;
            break;

        }

    }

    // ----------------------------------
    // VALIDATE SHARED FREQUENCY
    // ----------------------------------

    if ($hasMeetingSchedule) {

        if (!in_array(
            $meetingFrequency,
            $allowedMeetingFrequencies,
            true
        )) {

            $errorMessage = 'Please select a valid meeting frequency.';

        }

    }

    // ----------------------------------
    // VALIDATE INDIVIDUAL MEETINGS
    // ----------------------------------

    if ($errorMessage === '') {

        foreach ($submittedMeetingSchedules as $schedule) {

            if (!is_array($schedule)) {

                $errorMessage = 'Invalid meeting schedule information.';
                break;

            }

            $day = trim(
                is_string($schedule['meeting_day'] ?? null)
                    ? $schedule['meeting_day']
                    : ''
            );

            $startTime = trim(
                is_string($schedule['start_time'] ?? null)
                    ? $schedule['start_time']
                    : ''
            );

            $endTime = trim(
                is_string($schedule['end_time'] ?? null)
                    ? $schedule['end_time']
                    : ''
            );

            $customSchedule = trim(
                is_string($schedule['custom_schedule'] ?? null)
                    ? $schedule['custom_schedule']
                    : ''
            );

            // ----------------------------------
            // SKIP COMPLETELY EMPTY ROWS
            // ----------------------------------

            if (
                $day === '' &&
                $startTime === '' &&
                $endTime === '' &&
                $customSchedule === ''
            ) {

                continue;

            }

            // ----------------------------------
            // VALIDATE MEETING DAY
            // ----------------------------------

            if (
                $day === '' ||
                !in_array(
                    $day,
                    $allowedMeetingDays,
                    true
                )
            ) {

                $errorMessage = 'Please select a day for each meeting.';
                break;

            }

            // ----------------------------------
            // VALIDATE TIME FORMAT
            // ----------------------------------

            if (
                !isValidMeetingTime($startTime) ||
                !isValidMeetingTime($endTime)
            ) {

                $errorMessage = 'Please enter valid meeting times.';
                break;

            }

            // ----------------------------------
            // VALIDATE START AND END TIMES
            // ----------------------------------

            if ($day === 'Flexible') {

                // Flexible day:
                // Both times may be empty.
                // If one is provided, both are required.

                if (
                    ($startTime === '' && $endTime !== '') ||
                    ($startTime !== '' && $endTime === '')
                ) {

                    $errorMessage = 'Please provide both the start and end times, or leave both empty for a flexible meeting time.';
                    break;

                }

            } else {

                // Specific day:
                // Both times are required.

                if ($startTime === '' || $endTime === '') {

                    $errorMessage = 'Please enter both the start and end times for ' . $day . '.';
                    break;

                }

            }

            // ----------------------------------
            // CHECK TIME ORDER
            // ----------------------------------

            if ($startTime !== '' && $endTime !== '') {

                $startDateTime = DateTime::createFromFormat(
                    '!H:i',
                    $startTime
                );

                $endDateTime = DateTime::createFromFormat(
                    '!H:i',
                    $endTime
                );

                if (
                    $startDateTime === false ||
                    $endDateTime === false
                ) {

                    $errorMessage = 'Please enter valid meeting times.';
                    break;

                }

                if ($endDateTime <= $startDateTime) {

                    $errorMessage = 'The end time must be later than the start time.';
                    break;

                }

            }

            // ----------------------------------
            // SAVE CLEAN SCHEDULE ROW
            // ----------------------------------

            $cleanMeetingSchedules[] = [
                'meeting_day' => $day,
                'start_time' => $startTime !== ''
                    ? $startTime
                    : null,
                'end_time' => $endTime !== ''
                    ? $endTime
                    : null,
                'custom_schedule' => $customSchedule !== ''
                    ? $customSchedule
                    : null
            ];

        }

    }

}

// ======================================
// VALIDATE SOCIAL MEDIA
// ======================================

$allowedPlatforms = [
    'instagram',
    'tiktok',
    'facebook',
    'youtube',
    'twitter',
    'linkedin',
    'whatsapp'
];

$cleanSocialLinks = [];

if (!is_array($submittedSocialLinks)) {

    $errorMessage = 'Invalid social media information.';

} elseif ($errorMessage === '') {

    foreach ($submittedSocialLinks as $social) {

        if (!is_array($social)) {

            $errorMessage = 'Invalid social media information.';
            break;

        }

        $platform = strtolower(trim(
            is_string($social['platform'] ?? null)
                ? $social['platform']
                : ''
        ));

        $socialName = trim(
            is_string($social['social_media_name'] ?? null)
                ? $social['social_media_name']
                : ''
        );

        $accountUrl = trim(
            is_string($social['account_url'] ?? null)
                ? $social['account_url']
                : ''
        );

        // Skip completely empty rows.

        if (
            $platform === '' &&
            $socialName === '' &&
            $accountUrl === ''
        ) {

            continue;

        }

        if (!in_array($platform, $allowedPlatforms, true)) {

            $errorMessage = 'Please select a valid social media platform.';
            break;

        }

        if (
            $accountUrl === '' ||
            !filter_var($accountUrl, FILTER_VALIDATE_URL)
        ) {

            $errorMessage = 'Please enter a valid social media URL.';
            break;

        }

        $urlScheme = strtolower(
            parse_url($accountUrl, PHP_URL_SCHEME) ?? ''
        );

        if (!in_array($urlScheme, ['http', 'https'], true)) {

            $errorMessage = 'Social media links must use HTTP or HTTPS.';
            break;

        }

        $cleanSocialLinks[] = [
            'platform' => $platform,
            'social_media_name' => $socialName,
            'account_url' => $accountUrl
        ];

    }

}

// ======================================
// GET CURRENT CLUB IMAGE
// ======================================

if ($errorMessage === '') {

    try {

        $imageStmt = $pdo->prepare("
            SELECT image_id, storage_path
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

        $currentImage = $imageStmt->fetch(PDO::FETCH_ASSOC);

        $oldImagePath = $currentImage['storage_path'] ?? null;

    } catch (Throwable $e) {

        error_log($e->getMessage());

        sendJsonResponse(
            false,
            'Unable to retrieve the current club image.',
            500
        );

    }

}

// ======================================
// HANDLE IMAGE UPLOAD
// ======================================

if (
    $errorMessage === '' &&
    isset($_FILES['club_image']) &&
    $_FILES['club_image']['error'] !== UPLOAD_ERR_NO_FILE
) {

    $file = $_FILES['club_image'];

    if ($file['error'] !== UPLOAD_ERR_OK) {

        $errorMessage = 'There was a problem uploading the image.';

    } elseif ($file['size'] > 5 * 1024 * 1024) {

        $errorMessage = 'The image must not exceed 5 MB.';

    } elseif (
        !isset($file['tmp_name']) ||
        !is_uploaded_file($file['tmp_name'])
    ) {

        $errorMessage = 'Invalid image upload.';

    } else {

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($file['tmp_name']);

        $allowedMimeTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp'
        ];

        if (!isset($allowedMimeTypes[$mimeType])) {

            $errorMessage = 'Only JPG, PNG and WebP images are allowed.';

        } elseif (@getimagesize($file['tmp_name']) === false) {

            $errorMessage = 'The uploaded file is not a valid image.';

        } else {

            $uploadDirectory = __DIR__ . '/../uploads/clubs/';

            if (
                !is_dir($uploadDirectory) &&
                !mkdir($uploadDirectory, 0755, true) &&
                !is_dir($uploadDirectory)
            ) {

                $errorMessage = 'Unable to create the club image folder.';

            } else {

                $fileName = bin2hex(random_bytes(16))
                    . '.'
                    . $allowedMimeTypes[$mimeType];

                $destination = $uploadDirectory . $fileName;

                if (move_uploaded_file($file['tmp_name'], $destination)) {

                    $newImagePath = 'uploads/clubs/' . $fileName;

                } else {

                    $errorMessage = 'Unable to save the uploaded image.';

                }

            }

        }

    }

}

// ======================================
// RETURN VALIDATION ERRORS
// ======================================

if ($errorMessage !== '') {

    if (
        $newImagePath !== null &&
        is_file(__DIR__ . '/../' . $newImagePath)
    ) {

        unlink(__DIR__ . '/../' . $newImagePath);

    }

    sendJsonResponse(
        false,
        $errorMessage,
        422
    );

}

// ======================================
// UPDATE DATABASE
// ======================================

try {

    $pdo->beginTransaction();

    // ----------------------------------
    // UPDATE CLUB DETAILS
    // ----------------------------------

    $updateClub = $pdo->prepare("
        UPDATE public.club
        SET
            club_name = :club_name,
            description = :description,
            activities = :activities,
            exp_requirement = :exp_requirement,
            exp_level = :exp_level,
            membership_fee = :membership_fee,
            fee_currency = :fee_currency
        WHERE club_id = :club_id
    ");

    $updateClub->execute([
        'club_name' => $clubName,
        'description' => $description,
        'activities' => $activities,
        'exp_requirement' => $expRequirement ? 'true' : 'false',
        'exp_level' => $expLevel,
        'membership_fee' => $membershipFee,
        'fee_currency' => $feeCurrency,
        'club_id' => $clubId
    ]);

    // ----------------------------------
    // UPDATE MEETING SCHEDULES
    // ----------------------------------

    $deleteSchedules = $pdo->prepare("
        DELETE FROM public.club_meeting_schedule
        WHERE club_id = :club_id
    ");

    $deleteSchedules->execute([
        'club_id' => $clubId
    ]);

    if (!empty($cleanMeetingSchedules)) {

        $insertSchedule = $pdo->prepare("
            INSERT INTO public.club_meeting_schedule
            (
                club_id,
                meeting_frequency,
                meeting_day,
                start_time,
                end_time,
                custom_schedule
            )
            VALUES
            (
                :club_id,
                :meeting_frequency,
                :meeting_day,
                :start_time,
                :end_time,
                :custom_schedule
            )
        ");

        foreach ($cleanMeetingSchedules as $schedule) {

            $insertSchedule->execute([
                'club_id' => $clubId,
                'meeting_frequency' => $meetingFrequency,
                'meeting_day' => $schedule['meeting_day'],
                'start_time' => $schedule['start_time'],
                'end_time' => $schedule['end_time'],
                'custom_schedule' => $schedule['custom_schedule']
            ]);

        }

    }

    // ----------------------------------
    // UPDATE SOCIAL MEDIA LINKS
    // ----------------------------------

    $deleteSocial = $pdo->prepare("
        DELETE FROM public.club_social_media
        WHERE club_id = :club_id
    ");

    $deleteSocial->execute([
        'club_id' => $clubId
    ]);

    if (!empty($cleanSocialLinks)) {

        $insertSocial = $pdo->prepare("
            INSERT INTO public.club_social_media
            (
                club_id,
                platform,
                social_media_name,
                account_url
            )
            VALUES
            (
                :club_id,
                :platform,
                :social_media_name,
                :account_url
            )
        ");

        foreach ($cleanSocialLinks as $social) {

            $insertSocial->execute([
                'club_id' => $clubId,
                'platform' => $social['platform'],
                'social_media_name' => $social['social_media_name'],
                'account_url' => $social['account_url']
            ]);

        }

    }

    // ----------------------------------
    // UPDATE CLUB IMAGE
    // ----------------------------------

    if ($newImagePath !== null) {

        $resetImages = $pdo->prepare("
            UPDATE public.club_image
            SET is_primary = FALSE
            WHERE club_id = :club_id
        ");

        $resetImages->execute([
            'club_id' => $clubId
        ]);

        $existingImageStmt = $pdo->prepare("
            SELECT image_id
            FROM public.club_image
            WHERE club_id = :club_id
            ORDER BY
                uploaded_at DESC,
                image_id DESC
            LIMIT 1
        ");

        $existingImageStmt->execute([
            'club_id' => $clubId
        ]);

        $existingImage = $existingImageStmt->fetch(PDO::FETCH_ASSOC);

        if ($existingImage) {

            $updateImage = $pdo->prepare("
                UPDATE public.club_image
                SET
                    storage_path = :storage_path,
                    caption = '',
                    is_primary = TRUE,
                    uploaded_at = CURRENT_TIMESTAMP
                WHERE image_id = :image_id
            ");

            $updateImage->execute([
                'storage_path' => $newImagePath,
                'image_id' => $existingImage['image_id']
            ]);

        } else {

            $insertImage = $pdo->prepare("
                INSERT INTO public.club_image
                (
                    club_id,
                    storage_path,
                    caption,
                    is_primary
                )
                VALUES
                (
                    :club_id,
                    :storage_path,
                    '',
                    TRUE
                )
            ");

            $insertImage->execute([
                'club_id' => $clubId,
                'storage_path' => $newImagePath
            ]);

        }

    }

    // ----------------------------------
    // COMMIT TRANSACTION
    // ----------------------------------

    $pdo->commit();

    // ----------------------------------
    // DELETE OLD IMAGE FILE
    // ----------------------------------

    if (
        $newImagePath !== null &&
        !empty($oldImagePath) &&
        strpos($oldImagePath, 'uploads/clubs/') === 0
    ) {

        $oldFile = __DIR__ . '/../' . $oldImagePath;

        if (is_file($oldFile)) {
            unlink($oldFile);
        }

    }

    // ----------------------------------
    // SUCCESS RESPONSE
    // ----------------------------------

    sendJsonResponse(
        true,
        'Club details updated successfully.'
    );

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if (
        $newImagePath !== null &&
        is_file(__DIR__ . '/../' . $newImagePath)
    ) {

        unlink(__DIR__ . '/../' . $newImagePath);

    }

    error_log($e->getMessage());

    sendJsonResponse(
        false,
        'Something went wrong while saving the club details. Please try again.',
        500
    );

}
