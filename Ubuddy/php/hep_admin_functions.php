<?php
//helpers for the hep admin pages.no sql here (thats hep_admin_queries.php)

if (session_status() === PHP_SESSION_NONE){
    session_start();
}

//Only student Affairs (HEP admin) accounts may continue 
//call at the TOP of every HEP page and action script, before any output
//hiding a link is not security.anyone can type the URL, so the server checks
function requireStudentAffairs(): void
{
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php'); //not logged in
        exit;
    }

    if (($_SESSION['user_type'] ?? '') !== 'Student Affairs') {
        http_response_code(403); //logged in, wrong role
        exit('Not allowed');
    }
}

//csrf: a secret token stored in the session and placed in every form
// A form posted from another website wont know it, so it is rejected
function csrfToken():string 
{
    if (empty($_SESSION['csrf'])){
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

//call at the top of every action script that handles a POST
function verifyCsrf(): void
{
    if(!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')){
        http_response_code(400);//bad request
        exit('Invalid request');
    }
}

// Request type -> CSS class that sets the flag color in hep-admin.css
function getRequestTypeClass(string $type): string
{
    $classes= [
        'New Event' => 'new-event-type',
        'Club Detail Change' => 'club-detail-change-type',
        'Event Detail Change' => 'event-detail-change-type',
        'Add Achievement' => 'add-achievement-type',
    ];
    return $classes[$type] ?? '';
}

//2026-10-01 -> 01/10/26
function formatShortDate(?string $date): string
{
    return $date ? date('d/m/y', strtotime($date)) : '';
}

//only allow secure links such as http(s).A value like "javascript:alert(1)" 
// in evidence_url would other run code when clicked
function safeUrl(?string $url): string
{
    return ($url && preg_match ('#^http?://#i', $url)) ? $url : '' ;
}

// One-line summary of a change request's payload for the card,
// e.g. "Changes: location, meeting frequency".
function summariseChanges(array $payload): string
{
    if (!$payload) {
        return 'No details.';
    }
    $names = array_map(
        fn($key) => str_replace('_', ' ', (string)$key),
        array_keys($payload)
    );
    return 'Changes: ' . implode(', ', $names);
}

/* =========================
   CONSTANTS
========================= */

// The ONLY feedback category HEP may read. Must match EXACTLY what feedback.php saves
// in feedback.recipient_type (check with SELECT DISTINCT recipient_type ...).
const FEEDBACK_FOR_HEP = 'Club Complaints & Concerns';

// Columns a change request is allowed to touch. Column names in SQL come ONLY from these lists.
const CLUB_CHANGE_FIELDS  = ['club_name', 'category_id', 'description', 'activities',
                             'meeting_frequency', 'exp_requirement', 'membership_fee'];
const EVENT_CHANGE_FIELDS = ['event_name', 'description', 'start_date', 'end_date', 'location'];

// matches achievement_submit.php
const ACHIEVEMENT_TYPES = ['Academic', 'Sports', 'Leadership', 'Community', 'Arts', 'Other'];

/* =========================
   FLASH MESSAGES (shown once after a redirect)
========================= */

function setFlash(string $kind, string $text): void
{
    $_SESSION['hep_flash'] = ['kind' => $kind, 'text' => $text];   // kind: 'ok' or 'error'
}

function popFlash(): ?array
{
    $flash = $_SESSION['hep_flash'] ?? null;
    unset($_SESSION['hep_flash']);
    return $flash;
}

/* =========================
   VALIDATION
========================= */

function isValidDate(string $value): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $value);
    return $d && $d->format('Y-m-d') === $value;
}

function dateOrderOk(string $start, string $end): bool
{
    return strtotime($end) >= strtotime($start);
}

function fieldLabel(string $field): string
{
    $labels = [
        'club_name' => 'Club name', 'category_id' => 'Category', 'description' => 'Description',
        'activities' => 'Activities', 'meeting_frequency' => 'Meeting frequency',
        'exp_requirement' => 'Experience requirement', 'membership_fee' => 'Fee',
        'event_name' => 'Event name', 'start_date' => 'Start date', 'end_date' => 'End date',
        'location' => 'Location',
    ];
    return $labels[$field] ?? ucfirst(str_replace('_', ' ', $field));
}

// Checks input against a whitelist of fields. Returns [cleanValues, errors].
// Fields not in $allowed are ignored, so a crafted payload can't reach other columns.
function cleanRequestFields(array $input, array $allowed): array
{
    $clean  = [];
    $errors = [];

    foreach ($allowed as $field) {
        if (!array_key_exists($field, $input)) {
            continue;
        }
        $value = is_scalar($input[$field]) ? trim((string)$input[$field]) : '';

        switch ($field) {
            case 'club_name':
            case 'event_name':
                if ($value === '' || mb_strlen($value) > 150) {
                    $errors[] = fieldLabel($field) . ' must be 1 to 150 characters.';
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
                    $errors[] = 'Fee must be a number, 0 or higher.';
                }
                break;
            case 'category_id':
                if (!ctype_digit($value)) {
                    $errors[] = 'Category is invalid.';
                }
                break;
            case 'start_date':
            case 'end_date':
                if (!isValidDate($value)) {
                    $errors[] = fieldLabel($field) . ' must be a valid date.';
                }
                break;
            default:   // description, activities, meeting_frequency, exp_requirement
                if (mb_strlen($value) > 2000) {
                    $errors[] = fieldLabel($field) . ' is too long.';
                }
        }
        $clean[$field] = $value;
    }
    return [$clean, $errors];
}

// Text shown in the View Details window. Escape it with escapeHTML() when printing.
function displayFieldValue(string $field, $value, array $categoryNames = []): string
{
    if ($value === null || $value === '') {
        return '(empty)';
    }
    if ($field === 'category_id') {
        return $categoryNames[(int)$value] ?? 'Unknown category';
    }
    if ($field === 'membership_fee') {
        return ((float)$value == 0) ? 'Free' : 'BND ' . number_format((float)$value, 2);
    }
    if ($field === 'start_date' || $field === 'end_date') {
        return date('j M Y', strtotime((string)$value));
    }
    return (string)$value;
}