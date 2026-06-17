<?php
require_once(__DIR__ . '/../../../config.php');

require_login();
$context = context_system::instance();

// Security: Must be an admin or have viewall
if (!is_siteadmin() && !has_capability('local/advancedanalytics:viewall', $context)) {
    throw new \moodle_exception('nopermissions', 'error', '', 'access executive dashboard');
}

$timerange = optional_param('timerange', 30, PARAM_INT);
$timestart = time() - ($timerange * DAYSECS);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/advancedanalytics/pages/executive.php', ['timerange' => $timerange]));
$PAGE->set_title(get_string('page_executive', 'local_advancedanalytics'));
$PAGE->set_heading(get_string('page_executive', 'local_advancedanalytics'));
$PAGE->navbar->add(get_string('pluginname', 'local_advancedanalytics'), new moodle_url('/local/advancedanalytics/index.php'));
$PAGE->navbar->add(get_string('page_executive', 'local_advancedanalytics'));

// Fetch Data via Service
$service = new \local_advancedanalytics\analytics_service($USER->id, 'admin', null, $timerange);
$kpis = $service->get_kpis();

// Handle Insight Dismissals
$action = optional_param('action', '', PARAM_ALPHA);
$insightid = optional_param('insightid', 0, PARAM_INT);
if ($action === 'dismissinsight' && $insightid > 0 && confirm_sesskey()) {
    $insight = $DB->get_record('local_adv_insights', ['id' => $insightid]);
    if ($insight) {
        $insight->dismissed_at = time();
        $insight->dismissed_by = $USER->id;
        $DB->update_record('local_adv_insights', $insight);
        redirect(new moodle_url('/local/advancedanalytics/pages/executive.php', ['timerange' => $timerange]));
    }
}

echo $OUTPUT->header();
echo \local_advancedanalytics\ui_helper::render_tabs('executive');

// Time Range Filter Bar
echo html_writer::start_div('d-flex justify-content-between align-items-center mb-4 bg-light p-3 rounded border shadow-sm');
echo html_writer::tag('h5', 'Executive View — Global Platform Analytics', ['class' => 'm-0 text-dark']);
echo html_writer::start_tag('form', ['method' => 'get', 'class' => 'form-inline m-0']);
echo html_writer::tag('label', 'Time Range: ', ['class' => 'mr-2 font-weight-bold']);
echo html_writer::start_tag('select', ['name' => 'timerange', 'class' => 'custom-select', 'onchange' => 'this.form.submit()']);
foreach ([7 => 'Last 7 Days', 30 => 'Last 30 Days', 90 => 'Last 90 Days', 365 => 'Last Year'] as $val => $label) {
    $selected = ($timerange == $val) ? 'selected' : '';
    echo "<option value=\"$val\" $selected>$label</option>";
}
echo html_writer::end_tag('select');
echo html_writer::end_tag('form');
echo html_writer::end_div();

// Check if cron has populated data
$cron_has_run = $DB->record_exists('local_adv_dept_stats', []);
if (!$cron_has_run) {
    echo html_writer::start_div('alert alert-warning shadow-sm');
    echo html_writer::tag('strong', '<i class="fa fa-exclamation-triangle"></i> ' . get_string('cron_not_run', 'local_advancedanalytics'));
    if (is_siteadmin()) {
        $task_url = new moodle_url('/admin/tool/task/schedule_task.php', ['task' => 'local_advancedanalytics\task\aggregate_analytics']);
        echo html_writer::empty_tag('br');
        echo html_writer::link($task_url, 'Run Aggregation Task Now →', ['class' => 'btn btn-sm btn-warning mt-2']);
    }
    echo html_writer::end_div();
}

// ---------------------------------------------------------
// ROW 1: KPI CARDS
// ---------------------------------------------------------
$avg_score_sql = "
    SELECT AVG((qa.sumgrades / NULLIF(q.sumgrades, 0)) * 100)
    FROM {quiz_attempts} qa JOIN {quiz} q ON qa.quiz = q.id
    WHERE qa.state = 'finished' AND qa.timefinish >= :ts AND q.sumgrades > 0
";
$platform_avg_score = round($DB->get_field_sql($avg_score_sql, ['ts' => $timestart]) ?: 0, 1);

$comp_total  = $DB->count_records('local_adv_compliance');
$comp_ok     = $DB->count_records_select('local_adv_compliance', "status IN ('completed', 'pending')");
$comp_rate   = $comp_total > 0 ? round(($comp_ok / $comp_total) * 100, 1) . '%' : 'N/A';

$kpi_data = [
    ['value' => $kpis['total_users'], 'label' => 'Total Users', 'tooltip_text' => get_string('tooltip_total_users', 'local_advancedanalytics')],
    ['value' => $kpis['active_users'], 'label' => 'Active Users', 'tooltip_text' => get_string('tooltip_active_users', 'local_advancedanalytics')],
    ['value' => $kpis['total_enrollments'], 'label' => 'Active Enrols', 'tooltip_text' => 'Total active enrollments currently in progress.'],
    ['value' => $kpis['total_completions'], 'label' => 'Completions', 'tooltip_text' => get_string('tooltip_completion_rate', 'local_advancedanalytics')],
    ['value' => $platform_avg_score . '%', 'label' => 'Avg Quiz Score', 'tooltip_text' => get_string('tooltip_avg_score', 'local_advancedanalytics')],
    ['value' => $comp_rate, 'label' => 'Compliance', 'tooltip_text' => get_string('tooltip_compliance_rate', 'local_advancedanalytics')],
];

echo html_writer::start_div('row mb-4 d-flex align-items-stretch');
foreach ($kpi_data as $data) {
    echo html_writer::start_div('col-xl-2 col-md-4 mb-3 d-flex');
    echo $OUTPUT->render_from_template('local_advancedanalytics/kpi_card', $data);
    echo html_writer::end_div();
}
echo html_writer::end_div();

// ---------------------------------------------------------
// ROW 2: VISUAL CHARTS
// ---------------------------------------------------------
echo html_writer::start_div('row mb-5');

// Chart 1: Department Completion Performance (Bar)
echo html_writer::start_div('col-md-8');
echo html_writer::start_div('card shadow-sm h-100 p-4');
echo html_writer::tag('h5', 'Department Performance (Top 10)');
$dept_sql = "SELECT department, avg_completion FROM {local_adv_dept_stats} WHERE timeframe_days = ? ORDER BY avg_completion DESC LIMIT 10";
$dept_stats = $DB->get_records_sql($dept_sql, [in_array($timerange, [7,30,90,365]) ? $timerange : 30]);

if (empty($dept_stats)) {
    echo html_writer::tag('p', 'No department data aggregated yet.', ['class' => 'text-muted mt-3']);
} else {
    $chart_bar = new \core\chart_bar();
    $labels = []; $values = [];
    foreach ($dept_stats as $stat) {
        $labels[] = s($stat->department ?: 'Unassigned');
        $values[] = (float)$stat->avg_completion;
    }
    $series = new \core\chart_series('Avg Completion %', $values);
    $chart_bar->add_series($series);
    $chart_bar->set_labels($labels);
    echo $OUTPUT->render($chart_bar);
}
echo html_writer::end_div();
echo html_writer::end_div();

// Chart 2: Platform Course Health
echo html_writer::start_div('col-md-4');
echo html_writer::start_div('card shadow-sm h-100 p-4');
echo html_writer::tag('h5', 'Platform Course Health', ['class' => 'mb-4 border-bottom pb-2']);

$c_total   = $DB->count_records_select('course', 'id > 1');
$c_track   = $DB->count_records_select('course', 'id > 1 AND enablecompletion = 1');
$c_untrack = $c_total - $c_track;
$c_mand    = $DB->count_records('local_adv_mandatory_courses');

$pct_track = $c_total > 0 ? round(($c_track / $c_total) * 100) : 0;

echo '<ul class="list-group list-group-flush mb-4">';
echo '<li class="list-group-item d-flex justify-content-between align-items-center px-0 border-0 pt-0">Total Active Courses <span class="badge badge-primary badge-pill">'.$c_total.'</span></li>';
echo '<li class="list-group-item d-flex justify-content-between align-items-center px-0 border-0">Completion Tracking Enabled <span class="badge badge-success badge-pill">'.$c_track.'</span></li>';
echo '<li class="list-group-item d-flex justify-content-between align-items-center px-0 border-0">Tracking Disabled (Untracked) <span class="badge badge-warning badge-pill">'.$c_untrack.'</span></li>';
echo '<li class="list-group-item d-flex justify-content-between align-items-center px-0 border-0 pb-0">Mandatory Courses <span class="badge badge-info badge-pill">'.$c_mand.'</span></li>';
echo '</ul>';

echo '<small class="text-muted font-weight-bold">Global Tracking Adoption ('.$pct_track.'%)</small>';
echo '<div class="progress mt-2" style="height: 8px;">
        <div class="progress-bar bg-success" role="progressbar" style="width: '.$pct_track.'%"></div>
      </div>';

echo html_writer::end_div();
echo html_writer::end_div();
echo html_writer::end_div(); 

// ---------------------------------------------------------
// ROW 3: ENROLLMENT TREND LINE CHART 
// ---------------------------------------------------------
echo html_writer::start_div('card shadow-sm p-4 mb-5');
echo html_writer::tag('h5', 'Enrollment Trend — Last 8 Weeks');

$enrol_labels = []; $enrol_values = [];
for ($i = 7; $i >= 0; $i--) {
    $w_start = mktime(0, 0, 0, (int)date('n'), (int)date('j') - ($i * 7), (int)date('Y'));
    $w_end   = $w_start + (7 * DAYSECS);
    $enrol_labels[] = date('M j', $w_start);
    $enrol_values[] = $DB->count_records_select('user_enrolments', 'timecreated >= ? AND timecreated < ?', [$w_start, $w_end]);
}
$enrol_chart = new \core\chart_line();
$enrol_chart->add_series(new \core\chart_series('New Enrollments', $enrol_values));
$enrol_chart->set_labels($enrol_labels);
echo $OUTPUT->render($enrol_chart);
echo html_writer::end_div();

// ---------------------------------------------------------
// ROW 4: DEPARTMENT SUMMARY TABLE 
// ---------------------------------------------------------
echo html_writer::tag('h4', 'Department Detailed Summary', ['class' => 'mb-3 border-bottom pb-2']);
$dept_table_sql = "SELECT * FROM {local_adv_dept_stats} WHERE timeframe_days = ? ORDER BY avg_completion DESC";
$dept_rows = $DB->get_records_sql($dept_table_sql, [in_array($timerange, [7,30,90,365]) ? $timerange : 30]);

$table = new html_table();
$table->attributes['class'] = 'table table-hover table-striped shadow-sm bg-white mb-5';
$table->head = ['Department', 'Total Users', 'Active Users', 'Active %', 'Avg Completion', 'Avg Quiz Score', 'Compliance Rate'];

$total_users_sum = $total_active_sum = $avg_comp_vals = $avg_score_vals = [];
foreach ($dept_rows as $dr) {
    $active_pct = $dr->total_users > 0 ? round(($dr->active_users / $dr->total_users) * 100, 1) : 0;
    $dept_url   = new moodle_url('/local/advancedanalytics/pages/department.php', ['dept' => $dr->department]);
    $dept_link  = html_writer::link($dept_url, s($dr->department));
    
    $comp_class = $dr->avg_completion >= 70 ? 'text-success' : ($dr->avg_completion >= 40 ? 'text-warning' : 'text-danger');
    
    $table->data[] = [
        $dept_link,
        $dr->total_users,
        $dr->active_users,
        $active_pct . '%',
        html_writer::tag('strong', $dr->avg_completion . '%', ['class' => $comp_class]),
        $dr->avg_score . '%',
        $dr->compliance_rate . '%',
    ];
    $total_users_sum[]  = $dr->total_users;
    $total_active_sum[] = $dr->active_users;
    $avg_comp_vals[]    = $dr->avg_completion;
    $avg_score_vals[]   = $dr->avg_score;
}

if (!empty($avg_comp_vals)) {
    $table->data[] = [
        html_writer::tag('strong', 'Platform Average', ['class' => 'text-primary']),
        array_sum($total_users_sum),
        array_sum($total_active_sum),
        round(array_sum($total_active_sum) / max(array_sum($total_users_sum), 1) * 100, 1) . '%',
        html_writer::tag('strong', round(array_sum($avg_comp_vals) / count($avg_comp_vals), 1) . '%'),
        round(array_sum($avg_score_vals) / count($avg_score_vals), 1) . '%',
        '—'
    ];
}
echo html_writer::table($table);

// ---------------------------------------------------------
// ROW 5: AT-RISK USERS PANEL 
// ---------------------------------------------------------
echo html_writer::tag('h4', 'At-Risk Users (No Activity in 14+ Days)', ['class' => 'mb-3 border-bottom pb-2']);
$at_risk_sql = "
    SELECT u.id, u.firstname, u.lastname, u.email, u.lastaccess,
           COALESCE(NULLIF(u.department, ''), 'No Department') AS dept,
           COUNT(ue.id) AS enrolled_count
    FROM {user} u
    LEFT JOIN {user_enrolments} ue ON ue.userid = u.id AND ue.status = 0
    WHERE u.deleted = 0 AND u.confirmed = 1 AND u.lastaccess > 0
      AND u.lastaccess < :cutoff
    GROUP BY u.id, u.firstname, u.lastname, u.email, u.lastaccess, u.department
    ORDER BY u.lastaccess ASC
    LIMIT 20
";
$at_risk = $DB->get_records_sql($at_risk_sql, ['cutoff' => time() - (14 * DAYSECS)]);

if (empty($at_risk)) {
    echo html_writer::tag('div', '✅ All users have been active in the last 14 days.', ['class' => 'alert alert-success mb-5']);
} else {
    $risk_table = new html_table();
    $risk_table->attributes['class'] = 'table table-hover table-striped bg-white shadow-sm mb-5';
    $risk_table->head = ['Name', 'Department', 'Last Active', 'Enrolled Courses', 'Action'];
    foreach ($at_risk as $u) {
        $days_ago   = floor((time() - $u->lastaccess) / DAYSECS);
        $badge_cls  = $days_ago > 30 ? 'badge-danger' : 'badge-warning text-dark';
        $profile_url = new moodle_url('/local/advancedanalytics/pages/profile.php', ['userid' => $u->id]);
        $risk_table->data[] = [
            html_writer::link($profile_url, s($u->firstname . ' ' . $u->lastname)),
            s($u->dept),
            html_writer::tag('span', $days_ago . ' days ago', ['class' => 'badge ' . $badge_cls]),
            $u->enrolled_count,
            html_writer::link('mailto:' . s($u->email), 'Send Email', ['class' => 'btn btn-sm btn-outline-primary']),
        ];
    }
    echo html_writer::table($risk_table);
}

// ---------------------------------------------------------
// ROW 6: AI INSIGHTS (PART 10 FIX)
// ---------------------------------------------------------
echo html_writer::tag('h3', 'Platform Insights & Warnings', ['class' => 'mt-4 border-bottom pb-2']);

$insights = \local_advancedanalytics\insights_engine::get_active_insights();

if (empty($insights)) {
    echo html_writer::tag('div', 'No active insights or warnings at this time. All systems nominal.', ['class' => 'alert alert-success shadow-sm']);
} else {
    echo html_writer::start_div('row');
    foreach ($insights as $insight) {
        $data = json_decode($insight->insight_data);
        
        $border_class = 'border-info'; $icon = 'fa-info-circle text-info'; $text = '';
        if ($insight->severity === 'critical') { $border_class = 'border-danger'; $icon = 'fa-exclamation-triangle text-danger'; } 
        elseif ($insight->severity === 'warning') { $border_class = 'border-warning'; $icon = 'fa-bell text-warning'; }

        // FIX: Replaced hardcoded fallback to actually render the Part 10 Insight logic
        if ($insight->insight_type === 'inactive_user') {
            $text = "<strong>" . s($data->fullname) . "</strong> hasn't logged in for " . $data->days . " days. Consider a re-engagement nudge.";
        } elseif ($insight->insight_type === 'suspicious_speed') {
            $text = "<strong>" . s($data->fullname) . "</strong> completed " . $data->count . " courses in less than 24 hours. Verify actual content engagement.";
        } elseif ($insight->insight_type === 'low_compliance') {
            $text = "<strong>" . $data->overdue . " users</strong> are overdue for mandatory training. Global compliance rate has dropped to <strong>" . $data->rate . "%</strong>.";
        } elseif (strpos($insight->insight_type, 'low_completion_course') === 0) {
            $text = "Course <strong>" . s($data->coursename) . "</strong> has only {$data->pct}% completion after 30+ days ({$data->enrolled} enrolled). Review content difficulty or prerequisites.";
        } elseif (strpos($insight->insight_type, 'high_retake_quiz') === 0) {
            $text = "Quiz <strong>" . s($data->quizname) . "</strong> averages {$data->avg_retakes} attempts per student. Consider adding study resources before the quiz.";
        } elseif (strpos($insight->insight_type, 'score_drop') === 0) {
            $text = "Department <strong>" . s($data->dept) . "</strong> quiz average dropped {$data->drop}% this week (now {$data->this_week}%). Investigate recent course changes.";
        } else {
            $text = "System insight generated.";
        }

        $time_ago = format_time(time() - $insight->generated_at) . ' ago';

        echo html_writer::start_div('col-md-4 mb-3');
        echo html_writer::start_div("card shadow-sm h-100 $border_class");
        echo html_writer::start_div('card-body d-flex flex-column');
        echo html_writer::tag('p', "<i class='fa $icon mr-2'></i>" . $text, ['class' => 'flex-grow-1']);
        echo html_writer::start_div('d-flex justify-content-between align-items-center mt-3 pt-2 border-top');
        echo html_writer::tag('small', 'Generated: ' . $time_ago, ['class' => 'text-muted']);
        
        $dismiss_url = new moodle_url('/local/advancedanalytics/pages/executive.php', ['action' => 'dismissinsight', 'insightid' => $insight->id, 'sesskey' => sesskey(), 'timerange' => $timerange]);
        echo html_writer::link($dismiss_url, 'Dismiss', ['class' => 'btn btn-sm btn-outline-secondary']);
        
        echo html_writer::end_div(); echo html_writer::end_div(); echo html_writer::end_div(); echo html_writer::end_div();
    }
    echo html_writer::end_div();
}
echo $OUTPUT->footer();