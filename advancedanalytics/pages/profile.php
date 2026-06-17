<?php
require_once(__DIR__ . '/../../../config.php');

require_login();
$context = context_system::instance();

$target_id = optional_param('userid', 0, PARAM_INT);
$viewing_own = ($target_id == 0 || $target_id == $USER->id);

if (!$viewing_own) {
    $can_view_all  = is_siteadmin() || has_capability('local/advancedanalytics:viewall', $context);
    $can_view_dept = has_capability('local/advancedanalytics:viewdepartment', $context);
    
    if (!$can_view_all && !$can_view_dept) {
        throw new \moodle_exception('nopermissions', 'error');
    }
    // Department manager can only view users in their own department
    if (!$can_view_all && $can_view_dept) {
        $target_user = $DB->get_record('user', ['id' => $target_id], 'department', MUST_EXIST);
        if ($target_user->department !== $USER->department) {
            throw new \moodle_exception('nopermissions', 'error', '',
                'You can only view profiles of users in your department.');
        }
    }
}

$profile_userid = $viewing_own ? $USER->id : $target_id;

// FIX: Changed specific fields to '*' to retrieve all phonetic/alternate name fields required by Moodle's user_picture class
$profile_user   = $DB->get_record('user', ['id' => $profile_userid, 'deleted' => 0], '*', MUST_EXIST);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/advancedanalytics/pages/profile.php', ['userid' => $profile_userid]));
$PAGE->set_title(fullname($profile_user) . ' — Analytics Profile');
$PAGE->set_heading(fullname($profile_user));
$PAGE->navbar->add(get_string('pluginname', 'local_advancedanalytics'), new moodle_url('/local/advancedanalytics/index.php'));
$PAGE->navbar->add(get_string('page_profile', 'local_advancedanalytics'));
echo $OUTPUT->header();

echo \local_advancedanalytics\ui_helper::render_tabs(''); 

// ---------------------------------------------------------
// SECTION 1: Profile Header
// ---------------------------------------------------------
echo html_writer::start_div('card p-4 shadow-sm mb-4 d-flex flex-row align-items-center');
echo $OUTPUT->user_picture($profile_user, ['size' => 72, 'class' => 'mr-4']);
echo html_writer::start_div('');
echo html_writer::tag('h3', fullname($profile_user), ['class' => 'mb-0']);
echo html_writer::tag('p', s($profile_user->department ?: 'No Department') . ' | Last active: ' .
    ($profile_user->lastaccess > 0 ? userdate($profile_user->lastaccess) : 'Never'), ['class' => 'text-muted mb-1']);
echo html_writer::link('mailto:' . s($profile_user->email), s($profile_user->email), ['class' => 'small']);
echo html_writer::end_div();

if (!$viewing_own) {
    echo html_writer::start_div('ml-auto');
    echo html_writer::link('mailto:' . s($profile_user->email), 'Send Email', ['class' => 'btn btn-outline-primary btn-sm']);
    echo html_writer::end_div();
}
echo html_writer::end_div();

// ---------------------------------------------------------
// SECTION 2: Four KPI Cards
// ---------------------------------------------------------
$total_time = (int)$DB->get_field_sql(
    "SELECT COALESCE(SUM(timespent), 0) FROM {local_adv_time_spent} WHERE userid = ?",
    [$profile_userid]
);
$enrol_count = $DB->count_records('user_enrolments', ['userid' => $profile_userid, 'status' => 0]);
$comp_count  = $DB->count_records('course_completions', ['userid' => $profile_userid]);
$avg_sql     = "SELECT AVG((gg.finalgrade / NULLIF(gi.grademax, 0)) * 100) FROM {grade_items} gi
                JOIN {grade_grades} gg ON gg.itemid = gi.id
                WHERE gi.itemtype = 'course' AND gg.userid = ? AND gg.finalgrade IS NOT NULL";
$avg_score   = round($DB->get_field_sql($avg_sql, [$profile_userid]) ?: 0, 1);

$kpi_data_profile = [
    ['value' => $enrol_count, 'label' => 'Enrolled Courses', 'tooltip_text' => 'Active course enrollments.'],
    ['value' => $comp_count,  'label' => 'Completed',         'tooltip_text' => 'Courses with a completion record.'],
    ['value' => $avg_score . '%', 'label' => 'Avg Grade',     'tooltip_text' => 'Mean grade across all graded courses.'],
    ['value' => \local_advancedanalytics\ui_helper::format_time_readable($total_time),
     'label' => 'Time Spent', 'tooltip_text' => get_string('tooltip_time_spent', 'local_advancedanalytics')],
];

echo html_writer::start_div('row mb-4');
foreach ($kpi_data_profile as $kd) {
    echo html_writer::start_div('col-md-3');
    echo $OUTPUT->render_from_template('local_advancedanalytics/kpi_card', $kd);
    echo html_writer::end_div();
}
echo html_writer::end_div();

// ---------------------------------------------------------
// SECTION 3: Course Progress Table
// ---------------------------------------------------------
$courses_sql = "
    SELECT c.id, c.fullname, c.enablecompletion,
           COALESCE((gg.finalgrade / NULLIF(gi.grademax, 0)) * 100, -1) AS grade_pct,
           COALESCE(ts.timespent, 0) AS timespent,
           cc.timecompleted,
           ue.timecreated AS enrolled_date
    FROM {user_enrolments} ue
    JOIN {enrol} e ON ue.enrolid = e.id
    JOIN {course} c ON e.courseid = c.id
    LEFT JOIN {grade_items} gi ON gi.courseid = c.id AND gi.itemtype = 'course'
    LEFT JOIN {grade_grades} gg ON gg.itemid = gi.id AND gg.userid = ue.userid
    LEFT JOIN {course_completions} cc ON cc.course = c.id AND cc.userid = ue.userid
    LEFT JOIN {local_adv_time_spent} ts ON ts.courseid = c.id AND ts.userid = ue.userid
    WHERE ue.userid = ? AND ue.status = 0
    ORDER BY ue.timecreated DESC
";
$profile_courses = $DB->get_records_sql($courses_sql, [$profile_userid]);

echo html_writer::tag('h5', get_string('profile_courses', 'local_advancedanalytics'), ['class' => 'mt-4 mb-3 border-bottom pb-2']);

if (empty($profile_courses)) {
    echo html_writer::tag('p', 'No active enrollments found.', ['class' => 'text-muted']);
} else {
    $ct = new html_table();
    $ct->attributes['class'] = 'table table-hover table-striped bg-white shadow-sm';
    $ct->head = ['Course', 'Status', 'Grade', 'Time Spent', 'Enrolled', 'Completed'];

    foreach ($profile_courses as $pc) {
        $grade_str = $pc->grade_pct >= 0 ? round($pc->grade_pct, 1) . '%' : 'Ungraded';
        $grade_cls = $pc->grade_pct >= 50 ? 'text-success' : ($pc->grade_pct >= 0 ? 'text-danger' : 'text-muted');
        
        $course_link = html_writer::link(new moodle_url('/course/view.php', ['id' => $pc->id]), s($pc->fullname));
        
        $ct->data[] = [
            $course_link,
            $pc->timecompleted ? html_writer::tag('span', 'Complete', ['class' => 'badge badge-success']) : html_writer::tag('span', 'In Progress', ['class' => 'badge badge-info']),
            html_writer::tag('span', $grade_str, ['class' => $grade_cls . ' font-weight-bold']),
            \local_advancedanalytics\ui_helper::format_time_readable((int)$pc->timespent),
            userdate($pc->enrolled_date, get_string('strftimedateshort', 'core_langconfig')),
            $pc->timecompleted ? userdate($pc->timecompleted, get_string('strftimedateshort', 'core_langconfig')) : '—',
        ];
    }
    echo html_writer::table($ct);
}

// ---------------------------------------------------------
// SECTION 4: Quiz History
// ---------------------------------------------------------
$quiz_hist_sql = "
    SELECT qa.id, q.name as quizname, c.fullname as coursename,
           qa.state, qa.sumgrades, q.sumgrades as maxgrade, qa.timefinish, qa.attempt
    FROM {quiz_attempts} qa
    JOIN {quiz} q ON qa.quiz = q.id
    JOIN {course} c ON q.course = c.id
    WHERE qa.userid = ?
    ORDER BY qa.timemodified DESC
    LIMIT 20
";
$quiz_history = $DB->get_records_sql($quiz_hist_sql, [$profile_userid]);

echo html_writer::tag('h5', get_string('profile_quizzes', 'local_advancedanalytics'), ['class' => 'mt-5 mb-3 border-bottom pb-2']);

if (empty($quiz_history)) {
    echo html_writer::tag('p', 'No quiz attempts recorded.', ['class' => 'text-muted']);
} else {
    $qt = new html_table();
    $qt->attributes['class'] = 'table table-sm table-hover bg-white shadow-sm';
    $qt->head = ['Quiz', 'Course', 'Attempt #', 'Score', 'Status', 'Date'];
    foreach ($quiz_history as $qa) {
        $score = ($qa->state === 'finished' && $qa->maxgrade > 0)
            ? round(($qa->sumgrades / $qa->maxgrade) * 100, 1) . '%' : 'N/A';
        $status_cls = $qa->state === 'finished' ? 'badge-success' : 'badge-info';
        $qt->data[] = [
            s($qa->quizname), s($qa->coursename), $qa->attempt, $score,
            html_writer::tag('span', ucfirst($qa->state), ['class' => 'badge ' . $status_cls]),
            $qa->timefinish ? userdate($qa->timefinish, get_string('strftimedatetimeshort', 'core_langconfig')) : '—',
        ];
    }
    echo html_writer::table($qt);
}

// ---------------------------------------------------------
// SECTION 5: Compliance Status
// ---------------------------------------------------------
echo html_writer::tag('h5', 'Compliance Status', ['class' => 'mt-5 mb-3 border-bottom pb-2']);

$comp_engine = new \local_advancedanalytics\compliance_engine($profile_userid, 'learner', null);
$profile_compliance = $comp_engine->get_learner_compliance();

if (empty($profile_compliance)) {
    echo html_writer::tag('p', 'No mandatory training records.', ['class' => 'text-muted']);
} else {
    $grace = (int)(get_config('local_advancedanalytics', 'analytics_compliance_grace_days') ?: 7);
    echo html_writer::start_div('row');
    foreach ($profile_compliance as $rec) {
        $status = \local_advancedanalytics\compliance_engine::calculate_compliance_status($rec, time(), $grace);
        $badge  = \local_advancedanalytics\compliance_engine::get_status_badge($status);
        $due    = $rec->required_by_date ? userdate($rec->required_by_date, get_string('strftimedateshort', 'core_langconfig')) : 'No deadline';
        $course_url = new moodle_url('/course/view.php', ['id' => $rec->courseid]);
        
        echo html_writer::start_div('col-md-4 mb-3');
        echo html_writer::start_div('card shadow-sm p-3 h-100');
        echo html_writer::tag('h6', s($rec->coursename), ['class' => 'font-weight-bold text-truncate']);
        echo html_writer::tag('p', 'Due: ' . $due . ' — ' . $badge, ['class' => 'mb-2']);
        echo html_writer::link($course_url, 'Go to Course →', ['class' => 'btn btn-sm btn-primary']);
        echo html_writer::end_div();
        echo html_writer::end_div();
    }
    echo html_writer::end_div();
}

echo $OUTPUT->footer();