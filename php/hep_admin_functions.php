
<?php
// Helpers for HEP Admin pages.
// SQL queries are handled in hep_admin_queries.php.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =========================
   ACCESS CONTROL
========================= */

// Only Student Affairs accounts may continue.
// Call at the top of every HEP page and action script.
function requireStudentAffairs(): void
{
    if (empty($_SESSION['user_id'])) {
        header('Location: ../pages/login.php');
        exit;
    }

    if (($_SESSION['user_type'] ?? '') !== 'Student Affairs') {
        http_response_code(403);
        exit('Not allowed');
    }
}

/* =========================
   CSRF PROTECTION
========================= */

function csrfToken(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf'];
}

function verifyCsrf(): void
{
    if (
        !hash_equals(
            $_SESSION['csrf'] ?? '',
            $_POST['csrf'] ?? ''
        )
    ) {
        http_response_code(400);
        exit('Invalid request');
    }
}

/* =========================
   REQUEST HELPERS
========================= */

// Request type -> CSS class.
function getRequestTypeClass(string $type): string
{
    $classes = [
        'New Event' => 'new-event-type',
        'Club Detail Change' => 'club-detail-change-type',
        'Event Detail Change' => 'event-detail-change-type',
        'Add Achievement' => 'add-achievement-type',
    ];

    return $classes[$type] ?? '';
}

// Example: 2026-10-01 -> 01/10/26.
function formatShortDate(?string $date): string
{
    return $date ? date('d/m/y', strtotime($date)) : '';
}

// Only allow HTTP and HTTPS links.
function safeUrl(?string $url): string
{
    if (!$url) {
        return '';
    }

    $url = trim($url);

    return preg_match('#^https?://#i', $url) ? $url : '';
}

// One-line summary of a change request's payload.
function summariseChanges(array $payload): string
{
    if (!$payload) {
        return 'No details.';
    }

    $names = array_map(
        fn($key) => fieldLabel((string)$key),
        array_keys($payload)
    );

    return 'Changes: ' . implode(', ', $names);
}

/* =========================
   CONSTANTS
========================= */

// The only feedback category HEP may read.
// Must match feedback.recipient_type.
const FEEDBACK_FOR_HEP = 'Club Complaints & Concerns';

// Club columns allowed in a club detail change request.
// These match the actual club table.
const CLUB_CHANGE_FIELDS = [
    'club_name',
    'category_id',
    'description',
    'activities',
    'exp_requirement',
    'membership_fee',
    'fee_currency',
    'exp_level'
];

// Event columns allowed in an event detail change request.
const EVENT_CHANGE_FIELDS = [
    'event_name',
    'description',
    'start_date',
    'end_date',
    'location'
];

// Must match achievement_submit.php.
const ACHIEVEMENT_TYPES = [
    'Academic',
    'Sports',
    'Leadership',
    'Community',
    'Arts',
    'Other'
];

/* =========================
   FLASH MESSAGES
========================= */

// Store a message to display after redirect.
function setFlash(string $kind, string $text): void
{
    $_SESSION['hep_flash'] = [
        'kind' => $kind,
        'text' => $text
    ];
}

// Retrieve and remove the stored message.
function popFlash(): ?array
{
    $flash = $_SESSION['hep_flash'] ?? null;

    unset($_SESSION['hep_flash']);

    return $flash;
}

/* =========================
   VALIDATION
========================= */

// Check whether a date follows YYYY-MM-DD.
function isValidDate(string $value): bool
{
    $date = DateTime::createFromFormat('Y-m-d', $value);

    return $date !== false
        && $date->format('Y-m-d') === $value;
}

// Check whether the end date is not before the start date.
function dateOrderOk(string $start, string $end): bool
{
    return strtotime($end) >= strtotime($start);
}

// Convert database field names into readable labels.
function fieldLabel(string $field): string
{
    $labels = [
        'club_name' => 'Club name',
        'category_id' => 'Category',
        'description' => 'Description',
        'activities' => 'Activities',
        'exp_requirement' => 'Experience requirement',
        'membership_fee' => 'Membership fee',
        'fee_currency' => 'Fee currency',
        'exp_level' => 'Experience level',

        'event_name' => 'Event name',
        'start_date' => 'Start date',
        'end_date' => 'End date',
        'location' => 'Location',
    ];

    return $labels[$field] ?? ucfirst(str_replace('_', ' ', $field));
}

/* =========================
   REQUEST FIELD VALIDATION
========================= */

// Check input against an allowed field list.
// Returns [cleanValues, errors].
function cleanRequestFields(array $input, array $allowed): array
{
    $clean = [];
    $errors = [];

    foreach ($allowed as $field) {

        if (!array_key_exists($field, $input)) {
            continue;
        }

        $value = is_scalar($input[$field])
            ? trim((string)$input[$field])
            : '';

        switch ($field) {

            case 'club_name':
            case 'event_name':

                if ($value === '' || mb_strlen($value) > 150) {
                    $errors[] = fieldLabel($field)
                        . ' must be 1 to 150 characters.';
                }

                break;

            case 'location':

                if ($value === '' || mb_strlen($value) > 200) {
                    $errors[] = 'Location must be 1 to 200 characters.';
                }

                break;

            case 'membership_fee':

                if ($value === '') {
                    $value = null;
                } elseif (!is_numeric($value) || (float)$value < 0) {
                    $errors[] = 'Membership fee must be a number, 0 or higher.';
                }

                break;

            case 'category_id':

                if (!ctype_digit($value)) {
                    $errors[] = 'Category is invalid.';
                }

                break;

            case 'fee_currency':

                if ($value === '' || mb_strlen($value) > 10) {
                    $errors[] = 'Fee currency is invalid.';
                }

                break;

            case 'exp_requirement':

                if (!in_array(strtolower($value), ['true', 'false', '1', '0'], true)) {
                    $errors[] = 'Experience requirement is invalid.';
                } else {
                    $value = in_array(strtolower($value), ['true', '1'], true)
                        ? 'true'
                        : 'false';
                }

                break;

            case 'start_date':
            case 'end_date':

                if (!isValidDate($value)) {
                    $errors[] = fieldLabel($field)
                        . ' must be a valid date.';
                }

                break;

            default:

                // Description, activities and experience level.
                if (mb_strlen($value) > 2000) {
                    $errors[] = fieldLabel($field) . ' is too long.';
                }

                break;
        }

        $clean[$field] = $value;
    }

    return [$clean, $errors];
}

/* =========================
   DISPLAY HELPERS
========================= */

// Format values shown in the View Details window.
// Escape the returned value with escapeHTML() when printing.
function displayFieldValue(
    string $field,
    $value,
    array $categoryNames = []
): string {

    if ($value === null || $value === '') {
        return '(empty)';
    }

    if ($field === 'category_id') {
        return $categoryNames[(int)$value] ?? 'Unknown category';
    }

    if ($field === 'membership_fee') {
        return ((float)$value == 0)
            ? 'Free'
            : number_format((float)$value, 2);
    }

    if ($field === 'fee_currency') {
        return strtoupper((string)$value);
    }

    if ($field === 'exp_requirement') {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN)
            ? 'Experience required'
            : 'No experience required';
    }

    if ($field === 'start_date' || $field === 'end_date') {
        return date('j M Y', strtotime((string)$value));
    }

    return (string)$value;
}
