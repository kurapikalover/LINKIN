<?php
// HEP creates a new club. No membership rows are made here:
// a System Admin assigns the first committee admin afterwards.

require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/shared_functions.php';     // escapeHTML()
require_once __DIR__ . '/../php/functions.php';            // pageHeader(), pageFooter(), pageIcons()
require_once __DIR__ . '/../php/hep_admin_functions.php';
require_once __DIR__ . '/../php/hep_admin_queries.php';

requireStudentAffairs();

$categories = getCategoryNames($pdo);        // [category_id => category_name]
$errors     = [];
$old = ['club_name' => '', 'category_id' => '', 'description' => '', 'activities' => '',
        'meeting_frequency' => '', 'exp_requirement' => '', 'membership_fee' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    // Same whitelist validation as the change-request code
    [$clean, $errors] = cleanRequestFields($_POST, CLUB_CHANGE_FIELDS);

    foreach ($clean as $field => $value) {   // refill the form if something fails
        $old[$field] = (string)$value;
    }

    if (!$errors && !isset($categories[(int)($clean['category_id'] ?? 0)])) {
        $errors[] = 'Please choose a category.';
    }
    if (!$errors && clubNameExists($pdo, $clean['club_name'])) {
        $errors[] = 'A club with that name already exists.';
    }

    if (!$errors) {
        try {
            $newId = createClub($pdo, $clean);
            setFlash('ok', 'Club "' . $clean['club_name'] . '" created (ID ' . $newId
                         . '). A System Admin can now assign its first committee admin.');
            header('Location: hep-admin.php');
            exit;
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $errors[] = 'Unable to create the club. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Club | ÜBuddy</title>

    <?php pageIcons(); ?>
    <link rel="stylesheet" href="../css/base.css">
    <link rel="stylesheet" href="../css/shared.css">
    <link rel="stylesheet" href="../css/event-form.css">
</head>
<body>

<?php pageHeader(); ?>

<main class="page-content">
  <div class="event-form-container">

    <a href="hep-admin.php" class="back-link">&larr; Back to HEP Admin</a>
    <h2>Add Club</h2>
    <p class="form-subtitle">Create a new club. Images and social links can be added later.</p>

    <?php if ($errors): ?>
        <div class="error-message">
            <?php foreach (array_unique($errors) as $err): ?>
                <p><?= escapeHTML($err) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="">
        <input type="hidden" name="csrf" value="<?= escapeHTML(csrfToken()) ?>">

        <div class="form-group">
            <label for="club_name">Club Name *</label>
            <input type="text" id="club_name" name="club_name" maxlength="150" required
                   value="<?= escapeHTML($old['club_name']) ?>">
        </div>

        <div class="form-group">
            <label for="category_id">Category *</label>
            <select id="category_id" name="category_id" required>
                <option value="">-- Select a category --</option>
                <?php foreach ($categories as $id => $name): ?>
                    <option value="<?= (int)$id ?>" <?= (string)$id === $old['category_id'] ? 'selected' : '' ?>>
                        <?= escapeHTML($name) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="description">Description</label>
            <textarea id="description" name="description" rows="4"><?= escapeHTML($old['description']) ?></textarea>
        </div>

        <div class="form-group">
            <label for="activities">Activities (one per line)</label>
            <textarea id="activities" name="activities" rows="3"><?= escapeHTML($old['activities']) ?></textarea>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="meeting_frequency">Meeting Frequency</label>
                <input type="text" id="meeting_frequency" name="meeting_frequency"
                       placeholder="e.g. Once a week" value="<?= escapeHTML($old['meeting_frequency']) ?>">
            </div>
            <div class="form-group">
                <label for="exp_requirement">Experience Requirement</label>
                <input type="text" id="exp_requirement" name="exp_requirement"
                       placeholder="e.g. No experience required" value="<?= escapeHTML($old['exp_requirement']) ?>">
            </div>
        </div>

        <div class="form-group">
            <label for="membership_fee">Membership Fee (BND)</label>
            <input type="number" id="membership_fee" name="membership_fee" min="0" step="0.01"
                   placeholder="Leave empty if not specified, 0 = Free"
                   value="<?= escapeHTML($old['membership_fee']) ?>">
        </div>

        <div class="form-actions">
            <a href="hep-admin.php" class="cancel-button">Cancel</a>
            <button type="submit" class="submit-button">Create Club</button>
        </div>
    </form>

  </div>
</main>

<?php pageFooter(); ?>
</body>
</html>