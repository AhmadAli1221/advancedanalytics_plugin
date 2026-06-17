<?php
require_once(__DIR__ . '/../../../config.php');

require_login();
$context = context_system::instance();

$can_view = has_capability('local/advancedanalytics:viewall', $context) || 
            has_capability('local/advancedanalytics:viewdepartment', $context) || 
            has_capability('local/advancedanalytics:viewown', $context);

if (!$can_view) {
    throw new \moodle_exception('nopermissions', 'error', '', 'access compliance dashboard');
}

if (has_capability('local/advancedanalytics:viewall', $context) || is_siteadmin()) {
    $role = 'admin'; $department = null;
} elseif (has_capability('local/advancedanalytics:viewdepartment', $context)) {
    $role = 'manager'; $department = $USER->department;
} else {
    $role = 'learner'; $department = null;
}

// --- FILTER CAPTURE ---
$filter_course = optional_param('filter_course', 0, PARAM_INT);
$filter_status = optional_param('filter_status', 'all', PARAM_ALPHA);
$filter_search = optional_param('filter_search', '', PARAM_TEXT);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/advancedanalytics/pages/compliance.php'));
$PAGE->set_title(get_string('page_compliance', 'local_advancedanalytics'));
$PAGE->set_heading(get_string('page_compliance', 'local_advancedanalytics'));
$PAGE->navbar->add(get_string('pluginname', 'local_advancedanalytics'), new moodle_url('/local/advancedanalytics/index.php'));
$PAGE->navbar->add(get_string('page_compliance', 'local_advancedanalytics'));

echo $OUTPUT->header();
echo \local_advancedanalytics\ui_helper::render_tabs('compliance');

$engine = new \local_advancedanalytics\compliance_engine($USER->id, $role, $department);
$summary = $engine->get_summary_stats();

// Initialize the Beautiful Export JS Engine
$report_filename = 'Compliance_Report_' . ($department ?: 'Global');
$PAGE->requires->js_call_amd('local_advancedanalytics/export', 'init', ['compliance-export-target', $report_filename]);

echo html_writer::start_div('d-flex justify-content-between align-items-center mb-4 border-bottom pb-2');
echo html_writer::tag('h3', 'Compliance Tracker', ['class' => 'm-0']);

// UI CHANGE: Single, clean button (No more CSV or dropdowns)
echo '<button id="export-pdf-btn" class="btn btn-outline-secondary btn-sm">📄 Export PDF</button>';
echo html_writer::end_div();

if ($summary['total'] === 0) {
    echo $OUTPUT->notification(get_string('nodata_compliance', 'local_advancedanalytics'), 'info');
    if ($role === 'admin') {
        $manage_url = new moodle_url('/local/advancedanalytics/pages/compliance_manage.php');
        echo html_writer::link($manage_url, 'Manage Mandatory Courses (Setup)', ['class' => 'btn btn-primary mt-2']);
    }
    echo $OUTPUT->footer();
    exit;
}

// WRAPPER START: Everything inside here gets photographed for the PDF
echo html_writer::start_div('', ['id' => 'compliance-export-target']);

$tt_rate = $OUTPUT->render_from_template('local_advancedanalytics/tooltip_icon', ['tooltip_text' => 'Percentage of tracked users currently meeting their mandatory training deadlines.']);
$tt_comp = $OUTPUT->render_from_template('local_advancedanalytics/tooltip_icon', ['tooltip_text' => 'Users who have completed the training or are well within their deadline.']);
$tt_due  = $OUTPUT->render_from_template('local_advancedanalytics/tooltip_icon', ['tooltip_text' => 'Users inside the grace period or nearing certification expiry.']);
$tt_over = $OUTPUT->render_from_template('local_advancedanalytics/tooltip_icon', ['tooltip_text' => 'Users who have missed deadlines and require immediate action.']);

$compliance_pct = round(($summary['compliant'] / $summary['total']) * 100);

echo html_writer::start_div('row mb-4 text-center');
    echo html_writer::start_div('col-md-3');
    echo html_writer::start_div('card shadow-sm border-primary h-100');
    echo html_writer::tag('div', $compliance_pct . '%', ['class' => 'display-4 text-primary font-weight-bold mt-3']);
    echo html_writer::tag('p', 'Overall Compliance Rate ' . $tt_rate, ['class' => 'text-muted']);
    echo html_writer::end_div(); echo html_writer::end_div();

    echo html_writer::start_div('col-md-3');
    echo html_writer::start_div('card shadow-sm border-success h-100 p-3');
    echo html_writer::tag('h3', '🟢 ' . $summary['compliant'], ['class' => 'text-success']);
    echo html_writer::tag('strong', 'Compliant / On Track ' . $tt_comp);
    echo html_writer::end_div(); echo html_writer::end_div();

    echo html_writer::start_div('col-md-3');
    echo html_writer::start_div('card shadow-sm border-warning h-100 p-3');
    echo html_writer::tag('h3', '🟡 ' . $summary['due_soon'], ['class' => 'text-warning']);
    echo html_writer::tag('strong', 'Due Soon / Expiring ' . $tt_due);
    echo html_writer::end_div(); echo html_writer::end_div();

    echo html_writer::start_div('col-md-3');
    echo html_writer::start_div('card shadow-sm border-danger h-100 p-3');
    echo html_writer::tag('h3', '🔴 ' . $summary['overdue'], ['class' => 'text-danger']);
    echo html_writer::tag('strong', 'Overdue / Non-Compliant ' . $tt_over);
    echo html_writer::end_div(); echo html_writer::end_div();
echo html_writer::end_div();

if ($role !== 'learner') {
    echo html_writer::start_div('card p-3 mb-4 bg-light shadow-sm');
    echo html_writer::start_tag('form', ['method' => 'get', 'class' => 'form-inline']);

    $course_opts = $DB->get_records_sql_menu("SELECT c.id, c.fullname FROM {local_adv_mandatory_courses} mc JOIN {course} c ON mc.courseid = c.id");
    echo html_writer::tag('label', 'Course: ', ['class' => 'mr-2 font-weight-bold']);
    echo html_writer::start_tag('select', ['name' => 'filter_course', 'class' => 'custom-select mr-4']);
    echo html_writer::tag('option', 'All Mandatory Courses', ['value' => 0]);
    if ($course_opts) {
        foreach ($course_opts as $cid => $cname) {
            $sel = ($filter_course == $cid) ? 'selected' : '';
            echo "<option value=\"$cid\" $sel>" . s($cname) . "</option>";
        }
    }
    echo html_writer::end_tag('select');

    echo html_writer::tag('label', 'Status: ', ['class' => 'mr-2 font-weight-bold']);
    echo html_writer::start_tag('select', ['name' => 'filter_status', 'class' => 'custom-select mr-4']);
    foreach (['all' => 'All Statuses', 'compliant' => 'Compliant', 'due_soon' => 'Due Soon', 'overdue' => 'Overdue'] as $val => $label) {
        $sel = ($filter_status == $val) ? 'selected' : '';
        echo "<option value=\"$val\" $sel>$label</option>";
    }
    echo html_writer::end_tag('select');

    echo html_writer::tag('label', 'Learner: ', ['class' => 'mr-2 font-weight-bold']);
    echo html_writer::empty_tag('input', ['type' => 'text', 'name' => 'filter_search', 'value' => s($filter_search), 'class' => 'form-control mr-4', 'placeholder' => 'Name...']);

    echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => 'Filter', 'class' => 'btn btn-primary']);
    if ($filter_status !== 'all' || !empty($filter_search) || $filter_course > 0) {
        echo html_writer::link(new moodle_url('/local/advancedanalytics/pages/compliance.php'), 'Clear', ['class' => 'btn btn-link text-muted ml-2']);
    }
    echo html_writer::end_tag('form');
    echo html_writer::end_div();
}

echo html_writer::tag('h4', 'Granular Drill-Down', ['class' => 'mb-3 border-bottom pb-2']);

$granular_records = $engine->get_filtered_granular_compliance($filter_course, $filter_status, $filter_search);

if (empty($granular_records)) {
    echo html_writer::tag('div', 'No compliance records match your current filters.', ['class' => 'alert alert-info shadow-sm']);
} else {
    $table = new html_table();
    $table->attributes['class'] = 'table table-striped table-hover shadow-sm bg-white';
    $table->head = ['Learner', 'Mandatory Course', 'Due Date', 'Progress', 'Status', 'Action'];

    foreach ($granular_records as $rec) {
        $name = ($role === 'learner') ? 'You' : s($rec->firstname . ' ' . $rec->lastname);
        $due = $rec->required_by_date ? userdate($rec->required_by_date, get_string('strftimedateshort', 'core_langconfig')) : '-';
        $status_badge = \local_advancedanalytics\compliance_engine::get_status_badge($rec->live_status);
        
        $bar_color = ($rec->progress_pct == 100) ? 'bg-success' : 'bg-info';
        $prog_bar = '
            <div class="progress" style="height: 12px; margin-top: 5px;">
                <div class="progress-bar ' . $bar_color . '" role="progressbar" style="width: ' . $rec->progress_pct . '%;"></div>
            </div>
            <small class="text-muted">' . $rec->progress_pct . '% Completed</small>
        ';

        $action = '';
        if ($role !== 'learner') {
            if ($rec->live_status === 'overdue') {
                $action = html_writer::link('mailto:' . s($rec->email), 'Send Nudge', ['class' => 'btn btn-sm btn-danger']);
            } elseif (in_array($rec->live_status, ['due_soon', 'expiring_soon'])) {
                $action = html_writer::link('mailto:' . s($rec->email), 'Remind', ['class' => 'btn btn-sm btn-outline-warning text-dark']);
            } else {
                $action = html_writer::tag('span', 'On Track', ['class' => 'text-muted small']);
            }
        } else {
            $action = html_writer::link(new moodle_url('/course/view.php', ['id' => $rec->courseid]), 'Go to Course →', ['class' => 'btn btn-sm btn-primary']);
        }

        $table->data[] = [$name, s($rec->coursename), $due, $prog_bar, $status_badge, $action];
    }
    
    if (count($granular_records) > 100) {
        echo html_writer::tag('div', 'Warning: High volume of records. Please use the search filters to narrow results.', ['class' => 'alert alert-warning']);
    }
    echo html_writer::table($table);
}

// WRAPPER END
echo html_writer::end_div();

if ($role === 'admin') {
    $manage_url = new moodle_url('/local/advancedanalytics/pages/compliance_manage.php');
    echo html_writer::link($manage_url, 'Manage Mandatory Courses', ['class' => 'btn btn-outline-primary mt-4']);
}

echo $OUTPUT->footer();