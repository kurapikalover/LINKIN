
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/functions.php';
require_once __DIR__ . '/../php/com_admin_funct.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = $_SESSION['user_id'];
$adminClubs = getAdminClubs($pdo, $userId);

$allowedClubIds = array_map(
    'intval',
    array_column($adminClubs, 'club_id')
);

// Get event ID
$eventId = filter_input(INPUT_GET, 'event_id', FILTER_VALIDATE_INT);

if (!$eventId) {
    header('Location: com-admin.php');
    exit;
}

// Get event and its club
$stmt = $pdo->prepare("
    SELECT
        event_id,
        event_name,
        description,
        start_date,
        end_date,
        location,
        event_status,
        club_id
    FROM public.event
    WHERE event_id = :event_id
");

$stmt->execute(['event_id' => $eventId]);
$event = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$event) {
    http_response_code(404);
    exit('Event not found.');
}

$clubId = (int)$event['club_id'];

// Make sure this user administers the event's club
if (!in_array($clubId, $allowedClubIds, true)) {
    http_response_code(403);
    exit('You do not have permission to edit this event.');
}

// Get existing event images
$stmt = $pdo->prepare("
    SELECT event_image_id, image_url, is_primary
    FROM public.event_image
    WHERE event_id = :event_id
    ORDER BY is_primary DESC, created_at ASC
");

$stmt->execute(['event_id' => $eventId]);
$eventImages = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Separate main image and gallery images
$mainImage = null;
$galleryImages = [];

foreach ($eventImages as $image) {
    if ($image['is_primary']) {
        $mainImage = $image;
    } else {
        $galleryImages[] = $image;
    }
}

$errors = [];

$eventName = $event['event_name'];
$description = $event['description'] ?? '';
$startDate = $event['start_date'];
$endDate = $event['end_date'];
$location = $event['location'] ?? '';
$eventStatus = $event['event_status'];

$allowedStatuses = [
    'upcoming',
    'ongoing',
    'completed',
    'cancelled'
];

// Validate uploaded event images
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
        return ['error' => 'Only JPG, PNG and WebP images are allowed.'];
    }

    return [
        'tmp_name' => $file['tmp_name'],
        'extension' => $allowedTypes[$mimeType]
    ];
};

// Create CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $eventName = trim($_POST['event_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $startDate = trim($_POST['start_date'] ?? '');
    $endDate = trim($_POST['end_date'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $eventStatus = $_POST['event_status'] ?? 'upcoming';

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = 'Invalid form submission. Please try again.';
    }

    if ($eventName === '') {
        $errors[] = 'Please enter an event name.';
    }

    $start = DateTime::createFromFormat('!Y-m-d', $startDate);
    $end = DateTime::createFromFormat('!Y-m-d', $endDate);

    if (!$start || $start->format('Y-m-d') !== $startDate) {
        $errors[] = 'Please enter a valid start date.';
    }

    if (!$end || $end->format('Y-m-d') !== $endDate) {
        $errors[] = 'Please enter a valid end date.';
    }

    if ($start && $end && $end < $start) {
        $errors[] = 'The end date cannot be earlier than the start date.';
    }

    if (!in_array($eventStatus, $allowedStatuses, true)) {
        $errors[] = 'Please select a valid event status.';
    }

    // Validate replacement main image
    $mainUpload = null;

    if (isset($_FILES['main_image'])) {
        $result = $validateEventImage($_FILES['main_image']);

        if (isset($result['error'])) {
            $errors[] = $result['error'];
        } else {
            $mainUpload = $result;
        }
    }

    // Validate new gallery images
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

    // Limit newly uploaded gallery images
    if (count($galleryUploads) > 10) {
        $errors[] = 'You can upload a maximum of 10 gallery images at a time.';
    }

    if (empty($errors)) {
        $uploadDir = __DIR__ . '/../uploads/events/';

        $movedFiles = [];
        $oldFiles = [];

        try {
            $pdo->beginTransaction();

            // Update event details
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
                'event_name' => $eventName,
                'description' => $description !== '' ? $description : null,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'location' => $location !== '' ? $location : null,
                'event_status' => $eventStatus,
                'event_id' => $eventId,
                'club_id' => $clubId
            ]);

            // Remove selected gallery images
            $removeIds = $_POST['remove_images'] ?? [];

            if (!is_array($removeIds)) {
                throw new Exception('Invalid image selection.');
            }

            foreach ($removeIds as $removeId) {
                $removeId = filter_var($removeId, FILTER_VALIDATE_INT);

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

            // Replace main event image, if a new one was uploaded
            if ($mainUpload !== null) {

                // Get the existing main image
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

                // Remove old main image records
                $stmt = $pdo->prepare("
                    DELETE FROM public.event_image
                    WHERE event_id = :event_id
                    AND is_primary = TRUE
                ");

                $stmt->execute(['event_id' => $eventId]);

                // Save replacement image
                $filename = bin2hex(random_bytes(16))
                    . '.' . $mainUpload['extension'];

                $destination = $uploadDir . $filename;

                if (!move_uploaded_file($mainUpload['tmp_name'], $destination)) {
                    throw new Exception('Unable to save the main event image.');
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
                        TRUE
                    )
                ");

                $stmt->execute([
                    'event_id' => $eventId,
                    'image_url' => $imagePath
                ]);
            }

            // Add new gallery images
            foreach ($galleryUploads as $upload) {

                $filename = bin2hex(random_bytes(16))
                    . '.' . $upload['extension'];

                $destination = $uploadDir . $filename;

                if (!move_uploaded_file($upload['tmp_name'], $destination)) {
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

            $pdo->commit();

            // Delete old physical image files after successful commit
            foreach ($oldFiles as $oldFile) {
                $oldPath = __DIR__ . '/../' . $oldFile;

                if (is_file($oldPath)) {
                    unlink($oldPath);
                }
            }

            header('Location: com-admin.php?id=' . $clubId . '&event_updated=1');
            exit;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            // Clean up newly uploaded files if the update failed
            foreach ($movedFiles as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }

            error_log('Edit event error: ' . $e->getMessage());

            $errors[] = 'Unable to update the event or its images. Please try again.';
        }
    }
}

pageHeader(
    $_SESSION['name'] ?? 'Student',
    $userId,
    $adminClubs
);
?>

<link rel="stylesheet" href="../css/event-form.css">

<div class="event-form-container">
    <a href="com-admin.php?id=<?= $clubId ?>" class="back-link">
        &larr; Back to Dashboard
    </a>

    <h2>Edit Event</h2>
    <p class="form-subtitle">
        Update the details of your event.
    </p>

    <?php if (!empty($errors)): ?>
        <div class="error-message">
            <?php foreach ($errors as $error): ?>
                <p><?= htmlspecialchars($error) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="" enctype="multipart/form-data">
        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
        >

        <div class="form-group">
            <label for="event_name">Event Name *</label>
            <input
                type="text"
                id="event_name"
                name="event_name"
                maxlength="150"
                value="<?= htmlspecialchars($eventName) ?>"
                required
            >
        </div>

        <div class="form-group">
            <label for="description">Description</label>
            <textarea
                id="description"
                name="description"
                rows="4"
            ><?= htmlspecialchars($description) ?></textarea>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="start_date">Start Date *</label>
                <input
                    type="date"
                    id="start_date"
                    name="start_date"
                    value="<?= htmlspecialchars($startDate) ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="end_date">End Date *</label>
                <input
                    type="date"
                    id="end_date"
                    name="end_date"
                    value="<?= htmlspecialchars($endDate) ?>"
                    required
                >
            </div>
        </div>

        <div class="form-group">
            <label for="location">Location</label>
            <input
                type="text"
                id="location"
                name="location"
                maxlength="255"
                value="<?= htmlspecialchars($location) ?>"
            >
        </div>

        <!-- Main Event Image -->
        <div class="form-group">
            <label>Current Main Image</label>

            <?php if ($mainImage): ?>
                <div class="current-image">
                    <img
                        src="../<?= htmlspecialchars($mainImage['image_url']) ?>"
                        alt="Current event image"
                        style="max-width: 200px; border-radius: 8px;"
                    >
                </div>
            <?php else: ?>
                <p>No main image uploaded.</p>
            <?php endif; ?>

            <label for="main_image">Replace Main Image</label>
            <input
                type="file"
                id="main_image"
                name="main_image"
                accept="image/jpeg,image/png,image/webp"
            >

            <small>Leave empty to keep the current image. JPG, PNG or WebP, maximum 5 MB.</small>
        </div>

        <!-- Existing Gallery Images -->
        <div class="form-group">
            <label>Current Additional Pictures</label>

            <?php if (!empty($galleryImages)): ?>
                <div class="current-gallery">
                    <?php foreach ($galleryImages as $image): ?>
                        <div class="gallery-image">
                            <img
                                src="../<?= htmlspecialchars($image['image_url']) ?>"
                                alt="Event gallery image"
                                style="width: 120px; height: 100px; object-fit: cover; border-radius: 8px;"
                            >

                            <label>
                                <input
                                    type="checkbox"
                                    name="remove_images[]"
                                    value="<?= (int)$image['event_image_id'] ?>"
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

        <!-- Add More Gallery Images -->
        <div class="form-group">
            <label for="gallery_images">Add Additional Pictures</label>
            <input
                type="file"
                id="gallery_images"
                name="gallery_images[]"
                accept="image/jpeg,image/png,image/webp"
                multiple
            >

            <small>Upload more pictures. JPG, PNG or WebP, maximum 5 MB per image.</small>
        </div>

        <div class="form-group">
            <label for="event_status">Event Status *</label>
            <select id="event_status" name="event_status" required>
                <?php foreach ($allowedStatuses as $status): ?>
                    <option
                        value="<?= htmlspecialchars($status) ?>"
                        <?= $eventStatus === $status ? 'selected' : '' ?>
                    >
                        <?= ucfirst($status) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-actions">
            <a
                href="com-admin.php?id=<?= $clubId ?>"
                class="cancel-button"
            >
                Cancel
            </a>

            <button type="submit" class="submit-button">
                Save Changes
            </button>
        </div>
    </form>
</div>

<?php pageFooter(); ?>
