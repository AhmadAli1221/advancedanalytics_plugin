<?php
define('AJAX_SCRIPT', true);
require_once(__DIR__ . '/../../config.php');

header('Content-Type: application/json; charset=utf-8');

try {
    require_login();
    global $USER;

    $sesskey = optional_param('sesskey', '', PARAM_RAW);
    if ($sesskey !== sesskey()) {
        throw new \Exception('Invalid session key. Please refresh the page.');
    }

    $context = context_system::instance();
    if (is_siteadmin() || has_capability('local/advancedanalytics:viewall', $context)) {
        $role = 'admin';
        $department = null;
    } elseif (has_capability('local/advancedanalytics:viewdepartment', $context)) {
        $role = 'manager';
        $department = $USER->department;
    } else {
        $role = 'learner';
        $department = null;
    }

    if (!class_exists('\local_advancedanalytics\report_builder')) {
        throw new \Exception('Report Builder class not found! You MUST go to Site Administration > Development > Purge caches.');
    }

    $html = \local_advancedanalytics\report_builder::generate_comprehensive_report($USER->id, $role, $department);

    echo json_encode([
        'status' => 'success',
        'html' => $html
    ]);
    die();

} catch (\Throwable $e) {
    // Catch EVERYTHING and force a readable string
    $msg = $e->getMessage();
    if (empty($msg)) {
        $msg = 'PHP Error: ' . get_class($e) . ' at ' . basename($e->getFile()) . ' line ' . $e->getLine();
    }
    
    echo json_encode([
        'status' => 'error',
        'message' => $msg
    ]);
    die();
}