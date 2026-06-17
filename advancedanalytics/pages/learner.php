<?php
require_once(__DIR__ . '/../../../config.php');

require_login();
$context = context_system::instance();

// Security: Must have viewown
if (!has_capability('local/advancedanalytics:viewown', $context)) {
    throw new \moodle_exception('nopermissions', 'error', '', 'access learner dashboard');
}

$userid = $USER->id;

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/advancedanalytics/pages/learner.php'));
$PAGE->set_title(get_string('page_learner', 'local_advancedanalytics'));
$PAGE->set_heading(get_string('page_learner', 'local_advancedanalytics'));
$PAGE->navbar->add(get_string('pluginname', 'local_advancedanalytics'), new moodle_url('/local/advancedanalytics/index.php'));
$PAGE->navbar->add(get_string('page_learner', 'local_advancedanalytics'));

echo $OUTPUT->header();
echo \local_advancedanalytics\ui_helper::render_tabs('learner');
$PAGE->requires->js_call_amd('local_advancedanalytics/dashboard', 'init', []);

// ---------------------------------------------------------
// SECTION 7A: KPI ROW (3 Cards)
// ---------------------------------------------------------
$enrol_count = $DB->count_records('user_enrolments', ['userid' => $userid, 'status' => 0]);
$comp_count  = $DB->count_records('course_completions', ['userid' => $userid]);
$total_time  = (int)$DB->get_field_sql(
    "SELECT COALESCE(SUM(timespent), 0) FROM {local_adv_time_spent} WHERE userid = ?", [$userid]
);

$kpi_data = [
    ['value' => $enrol_count, 'label' => 'Active Enrollments', 'tooltip_text' => 'Courses you are currently taking.'],
    ['value' => $comp_count,  'label' => 'Completed Courses',  'tooltip_text' => 'Courses you have successfully finished.'],
    ['value' => \local_advancedanalytics\ui_helper::format_time_readable($total_time),
     'label' => 'Total Time Spent', 'tooltip_text' => get_string('tooltip_time_spent', 'local_advancedanalytics')],
];

echo html_writer::start_div('row mb-5');
foreach ($kpi_data as $kd) {
    echo html_writer::start_div('col-md-4 mb-3');
    echo $OUTPUT->render_from_template('local_advancedanalytics/kpi_card', $kd);
    echo html_writer::end_div();
}
echo html_writer::end_div();

echo html_writer::start_div('row');

// ---------------------------------------------------------
// LEFT COLUMN (Course Progress & Time Chart)
// ---------------------------------------------------------
echo html_writer::start_div('col-md-7');

// RECONSTRUCTED: My Active Course Progress
echo html_writer::start_div('card shadow-sm p-4 mb-5');
echo html_writer::tag('h5', 'My Active Course Progress', ['class' => 'mb-4 border-bottom pb-2']);
$courses_sql = "
    SELECT c.id, c.fullname,
           COALESCE((gg.finalgrade / NULLIF(gi.grademax, 0)) * 100, -1) AS grade_pct,
           cc.timecompleted
    FROM {user_enrolments} ue
    JOIN {enrol} e ON ue.enrolid = e.id
    JOIN {course} c ON e.courseid = c.id
    LEFT JOIN {grade_items} gi ON gi.courseid = c.id AND gi.itemtype = 'course'
    LEFT JOIN {grade_grades} gg ON gg.itemid = gi.id AND gg.userid = ue.userid
    LEFT JOIN {course_completions} cc ON cc.course = c.id AND cc.userid = ue.userid
    WHERE ue.userid = ? AND ue.status = 0
    ORDER BY ue.timecreated DESC
";
$my_courses = $DB->get_records_sql($courses_sql, [$userid]);

if (empty($my_courses)) {
    echo html_writer::tag('p', 'You are not enrolled in any courses.', ['class' => 'text-muted']);
} else {
    foreach ($my_courses as $mc) {
        $grade_str = $mc->grade_pct >= 0 ? round($mc->grade_pct, 1) . '%' : 'Ungraded';
        $status_badge = $mc->timecompleted 
            ? html_writer::tag('span', 'Completed', ['class' => 'badge badge-success']) 
            : html_writer::tag('span', 'In Progress', ['class' => 'badge badge-info']);
        
        $c_url = new moodle_url('/course/view.php', ['id' => $mc->id]);
        echo html_writer::start_div('mb-3 pb-3 border-bottom');
        echo html_writer::start_div('d-flex justify-content-between align-items-center');
        echo html_writer::tag('h6', html_writer::link($c_url, s($mc->fullname), ['class' => 'text-dark font-weight-bold']), ['class' => 'mb-1']);
        echo $status_badge;
        echo html_writer::end_div();
        echo html_writer::tag('small', 'Grade: <strong>' . $grade_str . '</strong>', ['class' => 'text-muted']);
        echo html_writer::end_div();
    }
}
echo html_writer::end_div();

// SECTION 7C: 7-Day Time Chart
echo html_writer::start_div('card shadow-sm p-4 mb-5');
echo html_writer::tag('h5', 'My Activity — Last 7 Days', ['class' => 'mb-4 border-bottom pb-2']);
$day_labels = []; $day_values = [];
for ($i = 6; $i >= 0; $i--) {
    $d_start = mktime(0, 0, 0, (int)date('n'), (int)date('j') - $i, (int)date('Y'));
    $d_end   = $d_start + DAYSECS;
    $secs = (int)$DB->get_field_sql(
        "SELECT COALESCE(SUM(timespent), 0) FROM {local_adv_time_spent}
         WHERE userid = ? AND lastping >= ? AND lastping < ?",
        [$userid, $d_start, $d_end]
    );
    $day_labels[] = date('D', $d_start);
    $day_values[] = round($secs / 3600, 2);
}
$day_chart = new \core\chart_bar();
$day_chart->add_series(new \core\chart_series('Hours Active', $day_values));
$day_chart->set_labels($day_labels);
echo $OUTPUT->render($day_chart);
echo html_writer::end_div();

echo html_writer::end_div(); // End Left Column


// ---------------------------------------------------------
// RIGHT COLUMN (Compliance, Quizzes & Tracker)
// ---------------------------------------------------------
echo html_writer::start_div('col-md-5');

// FIX: SECTION 7D: My Compliance Status (Now powered by the engine)
echo html_writer::start_div('card shadow-sm p-4 mb-5');
echo html_writer::tag('h5', 'My Mandatory Training Status', ['class' => 'mb-3 border-bottom pb-2']);

$comp_engine = new \local_advancedanalytics\compliance_engine($userid, 'learner', null);
$my_compliance = $comp_engine->get_learner_compliance();

if (empty($my_compliance)) {
    echo html_writer::tag('p', 'No mandatory training records assigned.', ['class' => 'text-muted']);
} else {
    foreach ($my_compliance as $rec) {
        // We use the pre-calculated live_status from the engine
        $badge  = \local_advancedanalytics\compliance_engine::get_status_badge($rec->live_status);
        $due    = $rec->required_by_date ? userdate($rec->required_by_date, get_string('strftimedateshort', 'core_langconfig')) : 'No deadline';
        $course_url = new moodle_url('/course/view.php', ['id' => $rec->courseid]);
        
        echo html_writer::start_div('mb-3 pb-3 border-bottom');
        echo html_writer::tag('h6', s($rec->coursename), ['class' => 'font-weight-bold text-truncate']);
        echo html_writer::tag('p', 'Due: ' . $due . ' <span class="ml-2">' . $badge . '</span>', ['class' => 'mb-2']);
        echo html_writer::link($course_url, 'Go to Course →', ['class' => 'btn btn-sm btn-outline-primary']);
        echo html_writer::end_div();
    }
}
echo html_writer::end_div();

// SECTION 7B: Recent Quiz Attempts
echo html_writer::start_div('card shadow-sm p-4 mb-5');
echo html_writer::tag('h5', 'My Recent Quiz Activity', ['class' => 'mb-3 border-bottom pb-2']);
$quiz_sql = "
    SELECT qa.id, q.name as quizname, c.fullname as coursename,
           qa.state, qa.sumgrades, q.sumgrades as maxgrade, qa.timefinish, qa.attempt
    FROM {quiz_attempts} qa
    JOIN {quiz} q ON qa.quiz = q.id
    JOIN {course} c ON q.course = c.id
    WHERE qa.userid = ?
    ORDER BY qa.timemodified DESC
    LIMIT 5
";
$recent_quiz = $DB->get_records_sql($quiz_sql, [$userid]);
if (empty($recent_quiz)) {
    echo html_writer::tag('p', 'No recent quiz attempts found.', ['class' => 'text-muted']);
} else {
    $qt = new html_table();
    $qt->attributes['class'] = 'table table-sm table-hover bg-white shadow-sm';
    $qt->head = ['Quiz', 'Course', 'Attempt #', 'Score', 'Status', 'Date'];
    foreach ($recent_quiz as $qa) {
        $score = ($qa->state === 'finished' && $qa->maxgrade > 0)
            ? round(($qa->sumgrades / $qa->maxgrade) * 100, 1) . '%' : 'N/A';
        $status_cls = $qa->state === 'finished' ? 'badge-success' : 'badge-info';
        $qt->data[] = [
            s($qa->quizname), 
            s($qa->coursename), 
            $qa->attempt, 
            $score,
            html_writer::tag('span', ucfirst($qa->state), ['class' => 'badge ' . $status_cls]),
            $qa->timefinish ? userdate($qa->timefinish, get_string('strftimedateshort', 'core_langconfig')) : '—',
        ];
    }
    echo html_writer::table($qt);
}
echo html_writer::end_div();

// SECTION 7E: Live Tracker Widget
echo html_writer::start_div('card p-4 shadow-sm border-primary mb-5');
echo html_writer::tag('h5', 'Live Session Tracker');
$live_record = $DB->get_record('local_adv_time_spent', ['userid' => $userid, 'courseid' => 0]);
$live_secs   = $live_record ? $live_record->timespent : 0;
echo html_writer::tag('p', 'Status: <span id="tracker-status" class="badge badge-success">Active</span>', ['class' => 'mt-2']);
echo html_writer::tag('h2', $live_secs . ' seconds', ['id' => 'live-time-spent-display', 'class' => 'text-primary font-weight-bold mt-3']);
echo html_writer::tag('small', 'Active time on this site. Pauses automatically after idle timeout.', ['class' => 'text-muted']);
echo html_writer::end_div();

echo html_writer::end_div(); // End Right Column
echo html_writer::end_div(); // End Row

// Inject Javascript Ping Tracker Module
$PAGE->requires->js_call_amd('local_advancedanalytics/timespent', 'init', [0]);

echo $OUTPUT->footer();