<?php
// CRITICAL: Tells Moodle not to print standard HTML headers or HTML error traces
define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../config.php');

// Force the response to be strict JSON
header('Content-Type: application/json');

try {
    require_login();

    if (!isloggedin() || isguestuser()) {
        throw new \moodle_exception('User not logged in or is guest.');
    }

    $courseid = optional_param('courseid', 0, PARAM_INT);
    
    // Safely get the configured interval, fallback to 10 seconds
    $interval = (int)get_config('local_advancedanalytics', 'analytics_ping_interval');
    if ($interval <= 0) {
        $interval = 10; 
    }

    $now = time();
    global $DB, $USER;

    // Check if a time record already exists for this user and course context
    $record = $DB->get_record('local_adv_time_spent', ['userid' => $USER->id, 'courseid' => $courseid]);

    if ($record) {
        $record->timespent += $interval;
        $record->lastping = $now;
        $DB->update_record('local_adv_time_spent', $record);
        $total_seconds = $record->timespent;
    } else {
        $record = new \stdClass();
        $record->userid = $USER->id;
        $record->courseid = $courseid;
        $record->timespent = $interval;
        $record->lastping = $now;
        $DB->insert_record('local_adv_time_spent', $record);
        $total_seconds = $record->timespent;
    }

    // Return a perfectly formatted JSON string
    echo json_encode([
        'status' => 'success',
        'total_seconds' => $total_seconds
    ]);
    die();

} catch (\Exception $e) {
    // If anything fails, catch it and return a clean JSON error instead of HTML
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage()
    ]);
    die();
}