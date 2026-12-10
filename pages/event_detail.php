
<?php
session_start();

require_once __DIR__ . '/../php/functions.php';
require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/shared_functions.php';
require_once __DIR__ . '/../php/event_queries.php';
require_once __DIR__ . '/../php/event_functions.php';
require_once __DIR__ . '/../php/com_admin_funct.php';

// ========================================
// GET LOGGED-IN USER
// ========================================

$userId = $_SESSION['user_id'] ?? null;

$adminClubs = [];

if ($userId !== null) {
    $adminClubs = getAdminClubs($pdo, $userId);
}

$allowedClubIds = array_map(
    'intval',
    array_column($adminClubs, 'club_id')
);

// ========================================
// GET EVENT
// ========================================

$eventId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

$event = false;
$errors = [];
$successMessage = null;
$isClubAdmin = false;

if ($eventId !== false && $eventId !== null && $eventId > 0) {
    $event = getEventById($pdo, $eventId);
}

// Check whether user administers this event's club.
if ($event && $userId !== null) {
    $isClubAdmin = in_array(
        (int) $event['club_id'],
        $allowedClubIds,
        true
    );
}

// ========================================
// GET EXISTING EVENT IMAGES
// ========================================

$mainImage = null;
$galleryImages = [];

if ($event) {
    $stmt = $pdo->prepare("
        SELECT event_image_id, image_url, is_primary
        FROM public.event_image
        WHERE event_id = :event_id
        ORDER BY is_primary DESC, created_at ASC
    ");

    $stmt->execute(['event_id' => $eventId]);

    $eventImages = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($eventImages as $image) {
        if ($image['is_primary']) {
            $mainImage = $image;
        } else {
            $galleryImages[] = $image;
        }
    }
}

// ========================================
// SUCCESS MESSAGE
// ========================================

$successMessage = $_SESSION['success_message'] ?? null;
unset($_SESSION['success_message']);

// ========================================
// DEFAULT FORM VALUES
// ========================================

$formEventName = $event['event_name'] ?? '';
$formDescription = $event['description'] ?? '';
$formStartDate = $event['start_date'] ?? '';
$formEndDate = $event['end_date'] ?? '';
$formLocation = $event['location'] ?? '';

$cancelEvent = ($event['event_status'] ?? '') === 'cancelled';

// ========================================
// CSRF TOKEN
// ========================================

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ========================================
// IMAGE VALIDATION FUNCTION
// ========================================

$validateEventImage = function ($file) {

    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['error' => 'There was a problem uploading an image.'];
    }

    if ($file['size'] > 5 * 1024 * 1024) {
        return ['error' => 'Each image must be 5 MB or smaller.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file['tmp_name']);

    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($allowedTypes[$mimeType])) {
        return [
            'error' => 'Only JPG, PNG and WebP images are allowed.'
        ];
    }

    return [
        'tmp_name' => $file['tmp_name'],
        'extension' => $allowedTypes[$mimeType]
    ];
};

// ========================================
// HANDLE EVENT UPDATE
// ========================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    $event &&
    $isClubAdmin
) {

    $formEventName = trim($_POST['event_name'] ?? '');
    $formDescription = trim($_POST['description'] ?? '');
    $formStartDate = trim($_POST['start_date'] ?? '');
    $formEndDate = trim($_POST['end_date'] ?? '');
    $formLocation = trim($_POST['location'] ?? '');

    $cancelEvent = isset($_POST['cancel_event'])
        && $_POST['cancel_event'] === '1';

    // ------------------------------------
    // CHECK CSRF TOKEN
    // ------------------------------------

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = 'Invalid form submission. Please try again.';
    }

    // ------------------------------------
    // VALIDATE EVENT NAME
    // ------------------------------------

    if ($formEventName === '') {
        $errors[] = 'Please enter an event name.';
    }

    // ------------------------------------
    // VALIDATE DATES
    // ------------------------------------

    $startDateObject = DateTime::createFromFormat(
        '!Y-m-d',
        $formStartDate
    );

    $endDateObject = DateTime::createFromFormat(
        '!Y-m-d',
        $formEndDate
    );

    if (
        !$startDateObject ||
        $startDateObject->format('Y-m-d') !== $formStartDate
    ) {
        $errors[] = 'Please enter a valid start date.';
    }

    if (
        !$endDateObject ||
        $endDateObject->format('Y-m-d') !== $formEndDate
    ) {
        $errors[] = 'Please enter a valid end date.';
    }

    if (
        $startDateObject &&
        $endDateObject &&
        $endDateObject < $startDateObject
    ) {
        $errors[] = 'The end date cannot be earlier than the start date.';
    }

    // ------------------------------------
    // VALIDATE MAIN IMAGE
    // ------------------------------------

    $mainUpload = null;

    if (isset($_FILES['main_image'])) {
        $result = $validateEventImage($_FILES['main_image']);

        if (isset($result['error'])) {
            $errors[] = $result['error'];
        } else {
            $mainUpload = $result;
        }
    }

    // ------------------------------------
    // VALIDATE GALLERY IMAGES
    // ------------------------------------

    $galleryUploads = [];

    if (isset($_FILES['gallery_images'])) {

        $galleryFiles = $_FILES['gallery_images'];

        foreach ($galleryFiles['name'] as $index => $name) {

            if ($galleryFiles['error'][$index] === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $file = [
                'name' => $galleryFiles['name'][$index],
                'type' => $galleryFiles['type'][$index],
                'tmp_name' => $galleryFiles['tmp_name'][$index],
                'error' => $galleryFiles['error'][$index],
                'size' => $galleryFiles['size'][$index]
            ];

            $result = $validateEventImage($file);

            if (isset($result['error'])) {
                $errors[] = $result['error'];
            } else {
                $galleryUploads[] = $result;
            }
        }
    }

    if (count($galleryUploads) > 10) {
        $errors[] = 'You can upload a maximum of 10 gallery images at a time.';
    }

    // ------------------------------------
    // SAVE CHANGES
    // ------------------------------------

    if (empty($errors)) {

        $uploadDir = __DIR__ . '/../uploads/events/';

        $movedFiles = [];
        $oldFiles = [];

        try {

            if (!is_dir($uploadDir)) {
                throw new Exception('The event upload directory does not exist.');
            }

            $pdo->beginTransaction();

            $clubId = (int) $event['club_id'];

            // --------------------------------
            // UPDATE EVENT DETAILS
            // --------------------------------

            $newStatus = $cancelEvent ? 'cancelled' : 'upcoming';

            $stmt = $pdo->prepare("
                UPDATE public.event
                SET
                    event_name = :event_name,
                    description = :description,
                    start_date = :start_date,
                    end_date = :end_date,
                    location = :location,
                    event_status = :event_status
                WHERE event_id = :event_id
                AND club_id = :club_id
            ");

            $stmt->execute([
                'event_name' => $formEventName,
                'description' => $formDescription !== ''
                    ? $formDescription
                    : null,
                'start_date' => $formStartDate,
                'end_date' => $formEndDate,
                'location' => $formLocation !== ''
                    ? $formLocation
                    : null,
                'event_status' => $newStatus,
                'event_id' => $eventId,
                'club_id' => $clubId
            ]);

            // --------------------------------
            // REMOVE SELECTED GALLERY IMAGES
            // --------------------------------

            $removeIds = $_POST['remove_images'] ?? [];

            if (!is_array($removeIds)) {
                throw new Exception('Invalid image selection.');
            }

            foreach ($removeIds as $removeId) {

                $removeId = filter_var(
                    $removeId,
                    FILTER_VALIDATE_INT
                );

                if (!$removeId) {
                    continue;
                }

                $stmt = $pdo->prepare("
                    SELECT image_url
                    FROM public.event_image
                    WHERE event_image_id = :image_id
                    AND event_id = :event_id
                    AND is_primary = FALSE
                ");

                $stmt->execute([
                    'image_id' => $removeId,
                    'event_id' => $eventId
                ]);

                $image = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($image) {

                    $oldFiles[] = $image['image_url'];

                    $deleteStmt = $pdo->prepare("
                        DELETE FROM public.event_image
                        WHERE event_image_id = :image_id
                        AND event_id = :event_id
                        AND is_primary = FALSE
                    ");

                    $deleteStmt->execute([
                        'image_id' => $removeId,
                        'event_id' => $eventId
                    ]);
                }
            }

            // --------------------------------
            // REPLACE MAIN EVENT IMAGE
            // --------------------------------

            if ($mainUpload !== null) {

                // Get existing main image.
                $stmt = $pdo->prepare("
                    SELECT image_url
                    FROM public.event_image
                    WHERE event_id = :event_id
                    AND is_primary = TRUE
                ");

                $stmt->execute(['event_id' => $eventId]);

                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $image) {
                    $oldFiles[] = $image['image_url'];
                }

                // Delete existing main image records.
                $stmt = $pdo->prepare("
                    DELETE FROM public.event_image
                    WHERE event_id = :event_id
                    AND is_primary = TRUE
                ");

                $stmt->execute(['event_id' => $eventId]);

                // Generate new filename.
                $filename = bin2hex(random_bytes(16))
                    . '.' . $mainUpload['extension'];

                $destination = $uploadDir . $filename;

                if (!move_uploaded_file(
                    $mainUpload['tmp_name'],
                    $destination
                )) {
                    throw new Exception('Unable to save the main event image.');
                }

                $movedFiles[] = $destination;

                $imagePath = 'uploads/events/' . $filename;

                // Insert new main image.
                $stmt = $pdo->prepare("
                    INSERT INTO public.event_image (
                        event_id,
                        image_url,
                        is_primary
                    )
                    VALUES (
                        :event_id,
                        :image_url,
                        TRUE
                    )
                ");

                $stmt->execute([
                    'event_id' => $eventId,
                    'image_url' => $imagePath
                ]);
            }

            // --------------------------------
            // ADD NEW GALLERY IMAGES
            // --------------------------------

            foreach ($galleryUploads as $upload) {

                $filename = bin2hex(random_bytes(16))
                    . '.' . $upload['extension'];

                $destination = $uploadDir . $filename;

                if (!move_uploaded_file(
                    $upload['tmp_name'],
                    $destination
                )) {
                    throw new Exception('Unable to save a gallery image.');
                }

                $movedFiles[] = $destination;

                $imagePath = 'uploads/events/' . $filename;

                $stmt = $pdo->prepare("
                    INSERT INTO public.event_image (
                        event_id,
                        image_url,
                        is_primary
                    )
                    VALUES (
                        :event_id,
                        :image_url,
                        FALSE
                    )
                ");

                $stmt->execute([
                    'event_id' => $eventId,
                    'image_url' => $imagePath
                ]);
            }

            // --------------------------------
            // COMMIT TRANSACTION
            // --------------------------------

            $pdo->commit();

            // Delete old physical image files.
            foreach ($oldFiles as $oldFile) {

                $oldPath = __DIR__ . '/../' . $oldFile;

                if (is_file($oldPath)) {
                    unlink($oldPath);
                }
            }

            $_SESSION['success_message'] = 'Event updated successfully!';

            // Preserve the previous navigation context.
            $redirectUrl = 'event_detail.php?id=' . (int) $eventId;

            $from = $_GET['from'] ?? '';

            if ($from === 'com-admin') {
                $adminClubId = (int) ($_GET['admin_club_id'] ?? 0);

                $redirectUrl .= '&from=com-admin&admin_club_id=' . $adminClubId;
            }

            header('Location: ' . $redirectUrl);
            exit;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            // Remove newly uploaded files if saving failed.
            foreach ($movedFiles as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }

            error_log('Event update error: ' . $e->getMessage());

            $errors[] = 'Unable to update the event or its images. Please try again.';
        }
    }
}

// ========================================
// DISPLAY EVENT INFORMATION
// ========================================

if ($event) {

    $eventName = $event['event_name'] ?? 'Untitled Event';
    $eventStatus = $event['event_status'] ?? 'Unknown';
    $statusClass = eventStatusClass($eventStatus);

    $description = $event['description']
        ?: 'No description available yet.';

    $startDate = $event['start_date'] ?? null;
    $endDate = $event['end_date'] ?? null;

    $location = $event['location']
        ?: 'Location not specified';

    $clubName = $event['club_name']
        ?? 'Unknown club';
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>
        <?= $event
            ? escapeHTML($event['event_name']) . ' | ÜBuddy'
            : 'Event Details | ÜBuddy'
        ?>
    </title>

    <?php pageIcons(); ?>

    <link rel="stylesheet" href="../css/base.css">
    <link rel="stylesheet" href="../css/shared.css">
    <link rel="stylesheet" href="../css/event_detail.css">

    <script src="../js/event_detail.js" defer></script>
</head>

<body>

<?php
pageHeader(
    $_SESSION['name'] ?? 'Student',
    $userId,
    $adminClubs
);
?>

<main class="page-content">

    <?php
    $from = $_GET['from'] ?? '';

    $backUrl = 'event_page.php';
    $backLabel = 'Back to Events';

    if ($from === 'com-admin') {

        $adminClubId = (int) ($_GET['admin_club_id'] ?? 0);

        $backUrl = 'com-admin.php?id=' . $adminClubId;
        $backLabel = 'Back to Committee Admin';
    }

    backLink($backUrl, $backLabel);
    ?>

    <?php if (!$event): ?>

        <section class="event-not-found">

            <h1>Event not found</h1>

            <p>
                This event does not exist or the link is invalid.
            </p>

            <a href="event_page.php">Browse all events</a>

        </section>

    <?php else: ?>

        <?php if ($successMessage): ?>

            <div class="event-success" id="eventSuccess">

                <span><?= escapeHTML($successMessage) ?></span>

                <button
                    type="button"
                    class="close-success"
                    aria-label="Close notification"
                    onclick="document.getElementById('eventSuccess').remove()"
                >
                    &times;
                </button>

            </div>

        <?php endif; ?>

        <?php if (!empty($errors)): ?>

            <div class="event-form-errors" style="margin: 20px 15px;">
                <?php foreach ($errors as $error): ?>
                    <p><?= escapeHTML($error) ?></p>
                <?php endforeach; ?>
            </div>

        <?php endif; ?>

        <div class="event-layout">

            <section class="event-information">

                <div class="event-title-row">

                    <h1><?= escapeHTML($eventName) ?></h1>

                    <?php if ($isClubAdmin): ?>

                        <button
                            type="button"
                            class="edit-event-btn"
                            id="openEditEvent"
                        >
                            <span class="material-symbols-outlined">
                                edit
                            </span>

                            Edit Event
                        </button>

                    <?php endif; ?>

                </div>

                <p class="event-status <?= escapeHTML($statusClass) ?>">
                    <?= escapeHTML(ucfirst($eventStatus)) ?>
                </p>

                <div class="event-circles" aria-hidden="true">
                    <span></span>
                    <span></span>
                    <span></span>
                    <span></span>
                </div>

                <div class="event-info-section">

                    <h2>Description</h2>

                    <p>
                        <?= nl2br(escapeHTML($description)) ?>
                    </p>

                </div>

                <div class="event-info-section">

                    <h2>Date</h2>

                    <p>
                        <?= escapeHTML(
                            eventDateLabel($startDate, $endDate)
                        ) ?>
                    </p>

                </div>

                <div class="event-info-section">

                    <h2>Location</h2>

                    <p><?= escapeHTML($location) ?></p>

                </div>

                <div class="event-info-section">

                    <h2>Hosted by</h2>

                    <?php if (!empty($event['club_id'])): ?>

                        <a
                            class="event-host-link"
                            href="club.php?id=<?= urlencode((string) $event['club_id']) ?>"
                        >
                            <?= escapeHTML($clubName) ?>
                        </a>

                    <?php else: ?>

                        <p><?= escapeHTML($clubName) ?></p>

                    <?php endif; ?>

                </div>

            </section>

            <!-- MAIN EVENT IMAGE -->

            <aside class="event-sidebar">

                <div class="event-main-image">

                    <?php if ($mainImage): ?>

                        <?php
                        $mainImagePath = '../' . ltrim($mainImage['image_url'], '/');
                        ?>

                        <img
                            src="<?= escapeHTML($mainImagePath) ?>"
                            alt="<?= escapeHTML($eventName) ?>"
                            class="lightbox-trigger"
                            data-image="<?= escapeHTML($mainImagePath) ?>"
                            tabindex="0"
                            role="button"
                            aria-label="Enlarge event image"
                            style="width: 100%; height: 100%; object-fit: cover;"
                        >

                    <?php else: ?>

                        <div class="event-image-placeholder">

                            <span class="material-symbols-outlined" aria-hidden="true">
                                event
                            </span>

                            <span>Event image coming soon</span>

                        </div>

                    <?php endif; ?>

                </div>

            </aside>

        </div>

        <!-- ADDITIONAL EVENT PHOTOS -->
        <!-- The gallery section is hidden when there are no additional photos. -->

        <?php if (!empty($galleryImages)): ?>

            <?php require __DIR__ . '/event_gallery.php'; ?>

        <?php endif; ?>


        <!-- ========================================
             IMAGE LIGHTBOX
        ======================================== -->

        <div
            class="image-lightbox"
            id="imageLightbox"
            aria-hidden="true"
        >

            <button
                type="button"
                class="lightbox-close"
                id="closeLightbox"
                aria-label="Close enlarged image"
            >
                &times;
            </button>

            <img
                src=""
                alt="Enlarged event image"
                id="lightboxImage"
            >

        </div>


        <?php if ($isClubAdmin): ?>

            <!-- ========================================
                 EDIT EVENT MODAL
            ======================================== -->

            <div
                class="event-modal <?= !empty($errors) ? 'is-open' : '' ?>"
                id="editEventModal"
                aria-hidden="<?= !empty($errors) ? 'false' : 'true' ?>"
            >

                <div class="event-modal-content">

                    <div class="event-modal-header">

                        <div>
                            <h2>Edit Event</h2>
                            <p>Update your event information.</p>
                        </div>

                        <button
                            type="button"
                            class="event-modal-close"
                            id="closeEditEvent"
                            aria-label="Close modal"
                        >
                            &times;
                        </button>

                    </div>

                    <?php if (!empty($errors)): ?>

                        <div class="event-form-errors">

                            <?php foreach ($errors as $error): ?>
                                <p><?= escapeHTML($error) ?></p>
                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                    <form
                        method="POST"
                        action=""
                        enctype="multipart/form-data"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= escapeHTML($_SESSION['csrf_token']) ?>"
                        >

                        <!-- EVENT NAME -->

                        <div class="event-form-group">

                            <label for="event_name">Event Name</label>

                            <input
                                type="text"
                                id="event_name"
                                name="event_name"
                                maxlength="150"
                                value="<?= escapeHTML($formEventName) ?>"
                                required
                            >

                        </div>

                        <!-- DESCRIPTION -->

                        <div class="event-form-group">

                            <label for="description">Description</label>

                            <textarea
                                id="description"
                                name="description"
                                rows="4"
                            ><?= escapeHTML($formDescription) ?></textarea>

                        </div>

                        <!-- START AND END DATES -->

                        <div class="event-form-row">

                            <div class="event-form-group">

                                <label for="start_date">Start Date</label>

                                <input
                                    type="date"
                                    id="start_date"
                                    name="start_date"
                                    value="<?= escapeHTML($formStartDate) ?>"
                                    required
                                >

                            </div>

                            <div class="event-form-group">

                                <label for="end_date">End Date</label>

                                <input
                                    type="date"
                                    id="end_date"
                                    name="end_date"
                                    value="<?= escapeHTML($formEndDate) ?>"
                                    required
                                >

                            </div>

                        </div>

                        <!-- LOCATION -->

                        <div class="event-form-group">

                            <label for="location">Location</label>

                            <input
                                type="text"
                                id="location"
                                name="location"
                                maxlength="255"
                                value="<?= escapeHTML($formLocation) ?>"
                            >

                        </div>

                        <!-- MAIN EVENT IMAGE -->

                        <div class="event-form-group">

                            <label>Current Main Image</label>

                            <?php if ($mainImage): ?>

                                <div class="current-image">

                                    <img
                                        src="../<?= escapeHTML($mainImage['image_url']) ?>"
                                        alt="Current event image"
                                        style="max-width: 200px; max-height: 150px; object-fit: cover; border-radius: 8px;"
                                    >

                                </div>

                            <?php else: ?>

                                <p>No main image uploaded.</p>

                            <?php endif; ?>

                            <label for="main_image">
                                Replace Main Image
                            </label>

                            <input
                                type="file"
                                id="main_image"
                                name="main_image"
                                accept="image/jpeg,image/png,image/webp"
                            >

                            <small>
                                Leave empty to keep the current image.
                                JPG, PNG or WebP, maximum 5 MB.
                            </small>

                        </div>

                        <!-- EXISTING GALLERY IMAGES -->

                        <div class="event-form-group">

                            <label>Current Additional Pictures</label>

                            <?php if (!empty($galleryImages)): ?>

                                <div class="current-gallery">

                                    <?php foreach ($galleryImages as $image): ?>

                                        <?php
                                        $galleryImagePath = '../' . ltrim($image['image_url'], '/');
                                        ?>

                                        <div class="gallery-image">

                                            <img
                                                src="<?= escapeHTML($galleryImagePath) ?>"
                                                alt="Event gallery image"
                                                style="width: 120px; height: 100px; object-fit: cover; border-radius: 8px;"
                                            >

                                            <label>

                                                <input
                                                    type="checkbox"
                                                    name="remove_images[]"
                                                    value="<?= (int) $image['event_image_id'] ?>"
                                                >

                                                Remove image

                                            </label>

                                        </div>

                                    <?php endforeach; ?>

                                </div>

                            <?php else: ?>

                                <p>No additional pictures uploaded.</p>

                            <?php endif; ?>

                        </div>

                        <!-- ADD GALLERY IMAGES -->

                        <div class="event-form-group">

                            <label for="gallery_images">
                                Add Additional Pictures
                            </label>

                            <input
                                type="file"
                                id="gallery_images"
                                name="gallery_images[]"
                                accept="image/jpeg,image/png,image/webp"
                                multiple
                            >

                            <small>
                                Upload more pictures.
                                JPG, PNG or WebP, maximum 5 MB per image.
                                Maximum 10 new images per submission.
                            </small>

                        </div>

                        <!-- CANCEL EVENT OPTION -->

                        <div class="event-cancel-option">

                            <label>

                                <input
                                    type="checkbox"
                                    name="cancel_event"
                                    value="1"
                                    <?= $cancelEvent ? 'checked' : '' ?>
                                >

                                <span>Mark this event as cancelled</span>

                            </label>

                            <p>
                                Uncheck this option to restore the event.
                                Its status will then be set to upcoming.
                            </p>

                        </div>

                        <!-- MODAL BUTTONS -->

                        <div class="event-modal-actions">

                            <button
                                type="button"
                                class="event-cancel-btn"
                                id="cancelEditEvent"
                            >
                                Cancel
                            </button>

                            <button
                                type="submit"
                                class="event-save-btn"
                            >
                                Save Changes
                            </button>

                        </div>

                    </form>

                </div>

            </div>

        <?php endif; ?>

    <?php endif; ?>

</main>

<?php pageFooter(); ?>

<!-- ========================================
     IMAGE LIGHTBOX JAVASCRIPT
======================================== -->

<script>
document.addEventListener("DOMContentLoaded", function () {

    const lightbox = document.getElementById("imageLightbox");
    const lightboxImage = document.getElementById("lightboxImage");
    const closeButton = document.getElementById("closeLightbox");

    if (!lightbox || !lightboxImage || !closeButton) {
        return;
    }

    let previousActiveElement = null;

    // Open enlarged image.
    function openLightbox(imagePath, altText) {

        previousActiveElement = document.activeElement;

        lightboxImage.src = imagePath;
        lightboxImage.alt = altText || "Enlarged event image";

        lightbox.classList.add("is-open");
        lightbox.setAttribute("aria-hidden", "false");

        document.body.style.overflow = "hidden";

        closeButton.focus();
    }

    // Close enlarged image.
    function closeLightbox() {

        lightbox.classList.remove("is-open");
        lightbox.setAttribute("aria-hidden", "true");

        lightboxImage.src = "";

        document.body.style.overflow = "";

        if (previousActiveElement) {
            previousActiveElement.focus();
        }
    }

    // Open when clicking the main image or a gallery image.
    document.querySelectorAll(".lightbox-trigger").forEach(function (image) {

        image.addEventListener("click", function () {

            const imagePath = this.dataset.image || this.src;

            openLightbox(imagePath, this.alt);

        });

        // Allow keyboard users to open the main image.
        if (image.tagName === "IMG") {

            image.addEventListener("keydown", function (event) {

                if (event.key === "Enter" || event.key === " ") {

                    event.preventDefault();

                    const imagePath = this.dataset.image || this.src;

                    openLightbox(imagePath, this.alt);
                }

            });

        }

    });

    // Close using the X button.
    closeButton.addEventListener("click", closeLightbox);

    // Close when clicking outside the enlarged image.
    lightbox.addEventListener("click", function (event) {

        if (event.target === lightbox) {
            closeLightbox();
        }

    });

    // Close using Escape.
    document.addEventListener("keydown", function (event) {

        if (
            event.key === "Escape" &&
            lightbox.classList.contains("is-open")
        ) {
            closeLightbox();
        }

    });

});
</script>

</body>
</html>
