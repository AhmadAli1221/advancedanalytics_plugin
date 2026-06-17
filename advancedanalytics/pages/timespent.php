<?php
require_once(__DIR__ . '/../../../config.php');

require_login();
$context = context_system::instance();

$can_view = has_capability('local/advancedanalytics:viewall', $context) || 
            has_capability('local/advancedanalytics:viewdepartment', $context) || 
            has_capability('local/advancedanalytics:viewown', $context);

if (!$can_view) {
    throw new \moodle_exception('nopermissions', 'error', '', 'access time tracking dashboard');
}

if (has_capability('local/advancedanalytics:viewall', $context) || is_siteadmin()) {
    $role = 'admin'; $department = null;
} elseif (has_capability('local/advancedanalytics:viewdepartment', $context)) {
    $role = 'manager'; $department = $USER->department;
} else {
    $role = 'learner'; $department = null;
}

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/advancedanalytics/pages/timespent.php'));
$PAGE->set_title(get_string('page_timespent', 'local_advancedanalytics'));
$PAGE->set_heading(get_string('page_timespent', 'local_advancedanalytics'));
$PAGE->navbar->add(get_string('pluginname', 'local_advancedanalytics'), new moodle_url('/local/advancedanalytics/index.php'));
$PAGE->navbar->add(get_string('page_timespent', 'local_advancedanalytics'));

echo $OUTPUT->header();
echo \local_advancedanalytics\ui_helper::render_tabs('timespent');

$service = new \local_advancedanalytics\analytics_service($USER->id, $role, $department);
$time_data = $service->get_time_by_course(10); // Limit 10 for the chart

echo html_writer::tag('h3', 'Time Spent Analytics', ['class' => 'mb-4 border-bottom pb-2']);

// ---------------------------------------------------------
// SECTION A: LEARNER VIEW
// ---------------------------------------------------------
if ($role === 'learner') {
    echo html_writer::start_div('row mb-5');
    
    // FETCH INITIAL TIME TO PREVENT "0 SECONDS" BUG
    $initial_record = $DB->get_record('local_adv_time_spent', ['userid' => $USER->id, 'courseid' => 0]);
    $initial_seconds = $initial_record ? $initial_record->timespent : 0;
    
    // The Live Tracker Widget
    echo html_writer::start_div('col-md-5');
    echo html_writer::start_div('card p-4 shadow-sm h-100 border-primary');
    echo html_writer::tag('h5', 'Active Session Tracker');
    echo html_writer::tag('p', 'Status: <span id="tracker-status" class="badge badge-success">Active</span>', ['class' => 'mt-2']);
    echo html_writer::tag('h2', $initial_seconds . ' seconds', ['id' => 'live-time-spent-display', 'class' => 'text-primary font-weight-bold mt-3']);
    echo html_writer::tag('small', 'This widget listens for mouse and keyboard activity. It pauses automatically after 5 minutes of idle time.', ['class' => 'text-muted']);
    echo html_writer::end_div();
    echo html_writer::end_div();
    
    // The Moodle Chart
    echo html_writer::start_div('col-md-7');
    echo html_writer::start_div('card p-3 shadow-sm h-100');
    if (empty($time_data)) {
        echo $OUTPUT->notification(get_string('nodata_timespent', 'local_advancedanalytics'), 'info');
    } else {
        $chart = new \core\chart_bar();
        $labels = []; $values = [];
        foreach ($time_data as $row) {
            // Truncate labels to fix horizontal overlapping
            $raw_label = $row->courseid == 0 ? 'Site Dashboard' : format_string($row->fullname);
            $labels[] = shorten_text($raw_label, 15); 
            $values[] = round($row->totaltime / 3600, 2);
        }
        $series = new \core\chart_series('Hours Spent (Active)', $values);
        $chart->add_series($series);
        $chart->set_labels($labels);
        echo $OUTPUT->render($chart);
    }
    echo html_writer::end_div();
    echo html_writer::end_div();
    
    echo html_writer::end_div(); // End Row

    $PAGE->requires->js_call_amd('local_advancedanalytics/timespent', 'init', [0]);
}

// ---------------------------------------------------------
// SECTION B: ADMIN & MANAGER VIEW
// ---------------------------------------------------------
if ($role === 'admin' || $role === 'manager') {
    
    // Top Courses Chart
    echo html_writer::start_div('card p-4 shadow-sm mb-5');
    echo html_writer::tag('h5', 'Top Courses by Cumulative Time');
    if (empty($time_data)) {
        echo $OUTPUT->notification(get_string('nodata_timespent', 'local_advancedanalytics'), 'info');
    } else {
        $chart = new \core\chart_bar();
        $labels = []; $values = [];
        foreach ($time_data as $row) {
            $raw_label = $row->courseid == 0 ? 'Site Dashboard' : format_string($row->fullname);
            $labels[] = shorten_text($raw_label, 15);
            $values[] = round($row->totaltime / 3600, 2);
        }
        $series = new \core\chart_series('Cumulative Hours', $values);
        $chart->add_series($series);
        $chart->set_labels($labels);
        echo $OUTPUT->render($chart);
    }
    echo html_writer::end_div();

    // NEW FEATURE: Granular Log Table (Who spent time on what)
    echo html_writer::tag('h4', 'Granular Time Log', ['class' => 'mt-5 mb-3']);
    
    // Fetch granular data linking users to their tracked time
    $where = "1=1";
    $params = [];
    if ($role === 'manager') {
        $where = "u.department = :dept";
        $params['dept'] = $department ?: 'INVALID_DEPT';
    }
    
    $granular_sql = "
        SELECT ts.id, ts.userid, ts.courseid, ts.timespent, ts.lastping, u.firstname, u.lastname, c.fullname
        FROM {local_adv_time_spent} ts
        JOIN {user} u ON ts.userid = u.id
        LEFT JOIN {course} c ON ts.courseid = c.id
        WHERE $where AND ts.timespent > 0
        ORDER BY ts.lastping DESC
    ";
    
    $granular_data = $DB->get_records_sql($granular_sql, $params, 0, 30); // Limit 30 for UI safety
    
    if (empty($granular_data)) {
        echo html_writer::tag('div', 'No tracking logs available for your scope.', ['class' => 'alert alert-info']);
    } else {
        $log_table = new html_table();
        $log_table->attributes['class'] = 'table table-hover table-striped bg-white shadow-sm';
        $log_table->head = ['Learner', 'Context / Course', 'Active Time Spent', 'Last Ping Received'];
        
        foreach ($granular_data as $log) {
            $context_name = $log->courseid == 0 ? html_writer::tag('span', 'Site Dashboard', ['class' => 'badge badge-secondary']) : s($log->fullname);
            $log_table->data[] = [
                s($log->firstname . ' ' . $log->lastname),
                $context_name,
                // FIX: Centralized UI helper call
                html_writer::tag('strong', \local_advancedanalytics\ui_helper::format_time_readable((int)$log->timespent), ['class' => 'text-primary']),
                userdate($log->lastping, get_string('strftimedatetimeshort', 'core_langconfig'))
            ];
        }
        echo html_writer::table($log_table);
    }

    // At-Risk Users Table
    $inactive_users = $service->get_zero_activity_users(7);
    echo html_writer::tag('h4', 'At-Risk: No Activity (Last 7 Days)', ['class' => 'mt-5 mb-3 border-top pt-4']);
    
    if (empty($inactive_users)) {
        echo html_writer::tag('div', 'All tracking-enabled users have been active this week. Great job!', ['class' => 'alert alert-success']);
    } else {
        $table = new html_table();
        $table->attributes['class'] = 'table table-hover table-striped bg-white shadow-sm';
        $table->head = ['Learner Name', 'Email', 'Last Access', 'Action'];
        foreach ($inactive_users as $u) {
            $lastaccess = $u->lastaccess ? userdate($u->lastaccess) : 'Never logged in';
            $email_link = html_writer::link('mailto:' . s($u->email), 'Send Nudge', ['class' => 'btn btn-sm btn-outline-primary']);
            $table->data[] = [s($u->firstname . ' ' . $u->lastname), s($u->email), $lastaccess, $email_link];
        }
        echo html_writer::table($table);
    }
}

echo $OUTPUT->footer();