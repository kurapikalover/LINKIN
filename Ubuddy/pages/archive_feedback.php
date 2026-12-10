<?php
require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/hep_admin_functions.php';
require_once __DIR__ . '/../php/hep_admin_queries.php';

requireStudentAffairs();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

verifyCsrf(); //from hep_admin_functions

$feedbackId = filter_input(INPUT_POST, 'feedback_id', FILTER_VALIDATE_INT);

if ($feedbackId && $feedbackId > 0) {
    try {
        archiveFeedback($pdo, $feedbackId);
    } catch (PDOException $e) {
        error_log($e->getMessage());
        http_response_code(500);
        exit('Something went wrong.');
    }
}

header('Location: hep-admin.php');
exit;