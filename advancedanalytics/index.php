<?php
require_once(__DIR__ . '/../../config.php');

// 1. Core Security
require_login();
$context = context_system::instance();

// 2. Capability Evaluation & Routing
if (has_capability('local/advancedanalytics:viewall', $context) || is_siteadmin()) {
    redirect(new moodle_url('/local/advancedanalytics/pages/executive.php'));
} elseif (has_capability('local/advancedanalytics:viewdepartment', $context)) {
    redirect(new moodle_url('/local/advancedanalytics/pages/department.php'));
} elseif (has_capability('local/advancedanalytics:viewown', $context)) {
    redirect(new moodle_url('/local/advancedanalytics/pages/learner.php'));
} else {
    // If they somehow have none of the above (e.g., guest user), lock them out.
    throw new \moodle_exception('nopermissions', 'error', '', 'access analytics dashboard');
}