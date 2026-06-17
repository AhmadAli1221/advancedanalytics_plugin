<?php
require_once(__DIR__ . '/../../../config.php');

require_login();
$context = context_system::instance();

if (!is_siteadmin() && !has_capability('local/advancedanalytics:viewall', $context)) {
    throw new \moodle_exception('nopermissions', 'error');
}

$debug_enabled = get_config('local_advancedanalytics', 'analytics_debug_mode');
if (!is_siteadmin() && !$debug_enabled) {
    $PAGE->set_context($context);
    $PAGE->set_url(new moodle_url('/local/advancedanalytics/pages/debug.php'));
    $PAGE->set_title(get_string('page_debug', 'local_advancedanalytics'));
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('debug_disabled', 'local_advancedanalytics'), 'warning');
    echo $OUTPUT->footer();
    exit;
}

$action = optional_param('action', '', PARAM_ALPHANUMEXT);
if (!empty($action) && confirm_sesskey()) {
    switch ($action) {
        case 'flush_cache':
            \cache::make('local_advancedanalytics', 'analytics_kpis')->purge();
            \cache::make('local_advancedanalytics', 'dept_stats')->purge();
            redirect(new moodle_url('/local/advancedanalytics/pages/debug.php'),
                'Plugin caches flushed.', null, \core\output\notification::NOTIFY_SUCCESS);
            break;
        case 'run_cron':
            $task = new \local_advancedanalytics\task\aggregate_analytics();
            $task->execute();
            redirect(new moodle_url('/local/advancedanalytics/pages/debug.php'),
                'Aggregation task executed.', null, \core\output\notification::NOTIFY_SUCCESS);
            break;
        case 'reset_time':
            global $DB, $USER;
            $DB->delete_records('local_adv_time_spent', ['userid' => $USER->id]);
            redirect(new moodle_url('/local/advancedanalytics/pages/debug.php'),
                'Your time tracking data has been reset.', null, \core\output\notification::NOTIFY_INFO);
            break;
        case 'clear_insights':
            global $DB;
            $DB->delete_records('local_adv_insights', []);
            redirect(new moodle_url('/local/advancedanalytics/pages/debug.php'),
                'All insights cleared.', null, \core\output\notification::NOTIFY_INFO);
            break;
    }
}

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/advancedanalytics/pages/debug.php'));
$PAGE->set_title(get_string('page_debug', 'local_advancedanalytics'));
$PAGE->set_heading(get_string('page_debug', 'local_advancedanalytics'));
$PAGE->navbar->add(get_string('pluginname', 'local_advancedanalytics'), new moodle_url('/local/advancedanalytics/index.php'));
$PAGE->navbar->add(get_string('page_debug', 'local_advancedanalytics'));
echo $OUTPUT->header();
echo \local_advancedanalytics\ui_helper::render_tabs('debug');

function debug_accordion_card(string $id, string $title, string $body_html): string {
    return '
    <div class="card shadow-sm mb-2">
      <div class="card-header p-0">
        <button class="btn btn-link btn-block text-left text-dark font-weight-bold p-3" data-toggle="collapse" data-target="#' . $id . '">
          ' . $title . '
        </button>
      </div>
      <div id="' . $id . '" class="collapse show">
        <div class="card-body bg-white">' . $body_html . '</div>
      </div>
    </div>';
}

echo '<div class="accordion" id="debugAccordion">';

// --- SECTION A: Health Dashboard ---
$secA = '<h5 class="mt-2">1. Capability Matrix</h5><table class="table table-sm table-bordered"><tbody>';
$caps = [
    'local/advancedanalytics:viewall'        => 'Analytics Executive (viewall)',
    'local/advancedanalytics:viewdepartment' => 'Department Manager (viewdepartment)',
    'local/advancedanalytics:viewown'        => 'Learner / All Users (viewown)',
];
foreach ($caps as $cap => $label) {
    $assigned = $DB->record_exists_sql("SELECT ra.id FROM {role_assignments} ra JOIN {role_capabilities} rc ON rc.roleid = ra.roleid WHERE rc.capability = :cap AND rc.permission = 1", ['cap' => $cap]);
    $archetype_check = $DB->record_exists_sql("SELECT id FROM {role_capabilities} WHERE capability = :cap AND permission = 1", ['cap' => $cap]);
    $status = ($assigned || $archetype_check) ? '<span class="badge badge-success">✅ Configured</span>' : '<span class="badge badge-danger">❌ Not assigned</span>';
    $secA .= "<tr><td>$label</td><td><code>$cap</code></td><td>$status</td></tr>";
}
$secA .= '</tbody></table>';

// FIX: Added the two new Phase 3 tables to the tracking array!
$secA .= '<h5 class="mt-4">2. Database Table Health</h5><table class="table table-sm table-bordered"><thead><tr><th>Table</th><th>Status</th><th>Rows</th><th>Last Write</th></tr></thead><tbody>';
$plugin_tables = [
    'local_adv_time_spent' => 'lastping', 'local_adv_summary_cache' => 'last_updated',
    'local_adv_dept_stats' => 'last_updated', 'local_adv_compliance' => 'last_checked',
    'local_adv_mandatory_courses' => 'timecreated', 'local_adv_insights' => 'generated_at',
    'local_adv_schedules' => 'timecreated', 'local_adv_email_logs' => 'timecreated',
];
foreach ($plugin_tables as $tbl => $ts_field) {
    $exists  = $DB->get_manager()->table_exists($tbl);
    $count   = $exists ? $DB->count_records($tbl) : 'N/A';
    $last_ts = $exists ? $DB->get_field_sql("SELECT MAX({$ts_field}) FROM {{$tbl}}") : null;
    $last    = $last_ts ? userdate($last_ts) : 'No records';
    $status  = $exists ? '<span class="badge badge-success">Exists</span>' : '<span class="badge badge-danger">MISSING</span>';
    $secA .= "<tr><td><code>$tbl</code></td><td>$status</td><td>$count</td><td>$last</td></tr>";
}
$secA .= '</tbody></table>';

$secA .= '<h5 class="mt-4">3. Cron Task Status</h5>';
$task = \core\task\manager::get_scheduled_task('local_advancedanalytics\\task\\aggregate_analytics');
if ($task) {
    $last_run  = $task->get_last_run_time() ? userdate($task->get_last_run_time()) : 'Never';
    $next_run  = userdate($task->get_next_run_time());
    $cron_status = $task->get_fail_delay() > 0 ? '<span class="badge badge-danger">⚠️ Last run failed</span>' : '<span class="badge badge-success">✅ Healthy</span>';
    $task_url = new moodle_url('/admin/tool/task/schedule_task.php', ['task' => 'local_advancedanalytics\task\aggregate_analytics']);
    $secA .= "<ul><li><strong>Last Run:</strong> $last_run</li><li><strong>Next Run:</strong> $next_run</li><li><strong>Status:</strong> $cron_status</li></ul>";
    $secA .= html_writer::link($task_url, 'Go to Task Settings →', ['class' => 'btn btn-sm btn-outline-primary']);
}

$secA .= '<h5 class="mt-4">4. System Context</h5><dl class="row mb-0">';
global $CFG;
$secA .= '<dt class="col-sm-3">Moodle Version</dt><dd class="col-sm-9">' . $CFG->version . '</dd>';
$secA .= '<dt class="col-sm-3">PHP Version</dt><dd class="col-sm-9">' . PHP_VERSION . '</dd>';
$secA .= '<dt class="col-sm-3">Plugin Version</dt><dd class="col-sm-9">' . get_config('local_advancedanalytics', 'version') . '</dd>';
$secA .= '<dt class="col-sm-3">Live Queries</dt><dd class="col-sm-9">' . (get_config('local_advancedanalytics', 'analytics_live_queries') ? '⚠️ ON (bypassing cache)' : '✅ OFF') . '</dd>';
$secA .= '</dl>';
echo debug_accordion_card('section-health', 'A. Plugin Health Dashboard', $secA);


// --- SECTION B: Role Simulator ---
$simulate_role = optional_param('simulate_role', '', PARAM_ALPHA);
$simulate_dept = optional_param('simulate_dept', '', PARAM_TEXT);

$secB = '<form method="post" class="mb-3">
    <input type="hidden" name="sesskey" value="'.sesskey().'">
    <div class="form-group mb-2">
        <label class="font-weight-bold mr-3">Simulate Role:</label>
        <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="simulate_role" id="r_admin" value="admin" '.($simulate_role=='admin'?'checked':'').'> <label class="form-check-label" for="r_admin">Admin</label>
        </div>
        <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="simulate_role" id="r_manager" value="manager" '.($simulate_role=='manager'?'checked':'').'> <label class="form-check-label" for="r_manager">Manager</label>
        </div>
        <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="simulate_role" id="r_learner" value="learner" '.($simulate_role=='learner'?'checked':'').'> <label class="form-check-label" for="r_learner">Learner</label>
        </div>
    </div>
    <div class="form-group">
        <label class="font-weight-bold">Target Department (Manager Only):</label>
        <select name="simulate_dept" class="form-control" style="max-width:300px;"><option value="">-- No Department --</option>';

$dept_options = $DB->get_fieldset_sql("SELECT DISTINCT department FROM {user} WHERE deleted = 0 AND department IS NOT NULL AND department <> '' ORDER BY department ASC");
$dept_options = $dept_options ?: []; 
foreach ($dept_options as $d) {
    $secB .= '<option value="'.s($d).'" '.($simulate_dept===$d?'selected':'').'>'.s($d).'</option>';
}
$secB .= '</select></div><button type="submit" class="btn btn-primary">Render Preview</button></form>';

if (!empty($simulate_role)) {
    $service = new \local_advancedanalytics\analytics_service($USER->id, $simulate_role, ($simulate_role === 'manager') ? ($simulate_dept ?: $USER->department) : null, 30);
    $sim_kpis = $service->get_kpis();
    $secB .= '<div class="bg-light border rounded p-4 mt-4">';
    $secB .= html_writer::tag('h5', 'Preview as: ' . ucfirst($simulate_role) . ($simulate_dept && $simulate_role === 'manager' ? " — Dept: {$simulate_dept}" : ''), ['class' => 'mb-3 text-primary']);
    
    $kpi_preview = [
        ['value' => $sim_kpis['total_users'], 'label' => 'Users in Scope', 'tooltip_text' => ''],
        ['value' => $sim_kpis['active_users'], 'label' => 'Active (30d)', 'tooltip_text' => ''],
        ['value' => $sim_kpis['total_enrollments'], 'label' => 'Enrollments', 'tooltip_text' => ''],
        ['value' => $sim_kpis['total_completions'], 'label' => 'Completions', 'tooltip_text' => ''],
    ];
    $secB .= html_writer::start_div('row');
    foreach ($kpi_preview as $kd) {
        $secB .= html_writer::start_div('col-md-3');
        $secB .= $OUTPUT->render_from_template('local_advancedanalytics/kpi_card', $kd);
        $secB .= html_writer::end_div();
    }
    $secB .= html_writer::end_div();
    $secB .= '<p class="text-muted small mt-2 mb-0">This shows data scoped as this role would see it.</p></div>';
}
echo debug_accordion_card('section-simulator', 'B. Role Simulator', $secB);


// --- SECTION C: Database Inspector ---
$inspect_table = optional_param('inspect_table', '', PARAM_ALPHANUMEXT);
$tablepage     = optional_param('tablepage', 0, PARAM_INT);
$perpage       = 20;

$secC = '<form method="get" class="form-inline mb-3">
    <label class="font-weight-bold mr-2">Select Table:</label>
    <select name="inspect_table" class="custom-select" onchange="this.form.submit()">
        <option value="">-- Choose a table --</option>';
foreach (array_keys($plugin_tables) as $tbl) {
    $secC .= '<option value="'.$tbl.'" '.($inspect_table===$tbl?'selected':'').'>'.$tbl.'</option>';
}
$secC .= '</select></form>';

if (in_array($inspect_table, array_keys($plugin_tables), true)) {
    $total   = $DB->count_records($inspect_table);
    $records = $DB->get_records($inspect_table, null, 'id DESC', '*', $tablepage * $perpage, $perpage);
    if (!empty($records)) {
        $first   = reset($records);
        $columns = array_keys((array)$first);
        $table = new html_table();
        $table->attributes['class'] = 'table table-sm table-striped table-bordered small';
        $table->head = $columns;
        foreach ($records as $rec) {
            $row = [];
            foreach ($columns as $col) {
                $val = $rec->$col;
                if (in_array($col, ['lastping','last_updated','last_checked','timecreated','generated_at','dismissed_at', 'lastrun']) && is_numeric($val) && $val > 0) {
                    $val = userdate($val, '%Y-%m-%d %H:%M') . " <small class='text-muted'>($val)</small>";
                }
                if ($col === 'insight_data' && strlen((string)$val) > 80) $val = substr((string)$val, 0, 80) . '...';
                $row[] = $val;
            }
            $table->data[] = $row;
        }
        $secC .= html_writer::table($table);
        $secC .= $OUTPUT->paging_bar($total, $tablepage, $perpage, new moodle_url('/local/advancedanalytics/pages/debug.php', ['inspect_table' => $inspect_table]));
    } else {
        $secC .= '<p class="text-muted">Table is empty.</p>';
    }
}
echo debug_accordion_card('section-db', 'C. Live Database Inspector', $secC);


// --- SECTION D: Quick Actions ---
$quick_actions = [
    ['action' => 'flush_cache', 'label' => 'Flush Plugin Caches', 'class' => 'btn-warning', 'confirm' => false],
    ['action' => 'run_cron', 'label' => 'Run Aggregation Now', 'class' => 'btn-primary', 'confirm' => false],
    ['action' => 'reset_time', 'label' => 'Reset My Time Data', 'class' => 'btn-secondary', 'confirm' => true],
    ['action' => 'clear_insights', 'label' => 'Clear All Insights', 'class' => 'btn-danger', 'confirm' => true],
];
$secD = '<div class="row mb-4">';
foreach ($quick_actions as $qa) {
    $confirm = $qa['confirm'] ? "onclick=\"return confirm('Are you sure? This cannot be undone.')\"" : '';
    $secD .= '<div class="col-md-3"><form method="post"><input type="hidden" name="action" value="'.$qa['action'].'"><input type="hidden" name="sesskey" value="'.sesskey().'">
              <button type="submit" class="btn '.$qa['class'].' btn-block" '.$confirm.'>'.$qa['label'].'</button></form></div>';
}
$secD .= '</div>';

$secD .= '<h5>Validate Plugin Installation</h5>';
$install_ok = true;
$val_table = new html_table();
$val_table->attributes['class'] = 'table table-sm table-bordered';
$val_table->head = ['Component', 'Status'];
foreach (array_keys($plugin_tables) as $tbl) {
    $exists = $DB->get_manager()->table_exists($tbl);
    if (!$exists) $install_ok = false;
    $val_table->data[] = ["Table: <code>$tbl</code>", $exists ? '<span class="text-success">✅ OK</span>' : '<span class="text-danger">❌ Missing</span>'];
}
foreach (array_keys($caps) as $cap) {
    $reg = $DB->record_exists('capabilities', ['name' => $cap]);
    if (!$reg) $install_ok = false;
    $val_table->data[] = ["Capability: <code>$cap</code>", $reg ? '<span class="text-success">✅ Registered</span>' : '<span class="text-danger">❌ Not in DB</span>'];
}
$secD .= $install_ok ? '<div class="alert alert-success py-2">✅ Installation looks fully healthy.</div>' : '<div class="alert alert-danger py-2">⚠️ Installation is missing components.</div>';
$secD .= html_writer::table($val_table);
echo debug_accordion_card('section-actions', 'D. Quick Actions Panel', $secD);


// --- SECTION E: Insight Rule Tester ---
$dry_rule = optional_param('rule', '', PARAM_ALPHANUMEXT);
$dry_results = [];
if ($action === 'dry_test' && !empty($dry_rule)) {
    $engine = new \local_advancedanalytics\insights_engine();
    $method = 'rule_' . $dry_rule . '_dry';
    if (method_exists($engine, $method)) $dry_results = $engine->$method();
}

$secE = '<table class="table table-sm table-bordered bg-white"><thead><tr><th>Rule Name</th><th>Would Insert N Insights</th><th>Severity</th><th>Sample Text</th><th>Action</th></tr></thead><tbody>';
$rules_list = [
    'inactive_users' => 'Inactive Users', 'suspicious_speed_completion' => 'Suspicious Speed',
    'compliance_below_threshold' => 'Low Compliance', 'low_completion_courses' => 'Low Completion Course',
    'high_quiz_retake_rate' => 'High Quiz Retakes', 'department_score_drop' => 'Department Score Drop',
];

foreach ($rules_list as $method_base => $r_name) {
    $is_active = ($action === 'dry_test' && $dry_rule === $method_base);
    $n_ins = $is_active ? count($dry_results) : '-';
    $sev = $is_active && !empty($dry_results) ? '<span class="badge badge-'.($dry_results[0]['severity']==='critical'?'danger':($dry_results[0]['severity']==='warning'?'warning text-dark':'info')).'">' . ucfirst($dry_results[0]['severity']) . '</span>' : '-';
    $sam = $is_active && !empty($dry_results) ? $dry_results[0]['sample'] : '-';
    
    $btn = '<form method="post" class="m-0"><input type="hidden" name="sesskey" value="'.sesskey().'"><input type="hidden" name="action" value="dry_test"><input type="hidden" name="rule" value="'.$method_base.'">
            <button type="submit" class="btn btn-sm btn-outline-primary">Run Dry Test</button></form>';
    $secE .= "<tr class=\"".($is_active?'table-primary':'')."\"><td>$r_name</td><td>$n_ins</td><td>$sev</td><td>$sam</td><td>$btn</td></tr>";
}
$secE .= '</tbody></table>';
echo debug_accordion_card('section-tester', 'E. Insight Rule Tester', $secE);


// --- SECTION F: Component Guide ---
$components = [
    'Time Spent Tracker' => ['what' => 'JavaScript pings ping.php every 10 seconds when mouse/keyboard/scroll activity is detected.', 'tables' => 'local_adv_time_spent', 'files' => 'ping.php, amd/src/timespent.js'],
    'Analytics Cron Task' => ['what' => 'Runs daily. Populates stats and runs AI rules.', 'tables' => 'local_adv_dept_stats, local_adv_summary_cache, local_adv_insights', 'files' => 'classes/task/aggregate_analytics.php'],
    'Compliance Engine' => ['what' => 'Tracks user compliance with mandatory courses.', 'tables' => 'local_adv_compliance, local_adv_mandatory_courses', 'files' => 'classes/compliance_engine.php'],
    'Automation Engine' => ['what' => 'PHASE 3: Generates scheduled HTML reports and logs emails.', 'tables' => 'local_adv_schedules, local_adv_email_logs', 'files' => 'pages/automation.php (incoming)'],
];
$secF = '<div class="accordion" id="compGuideAccordion">';
$cid = 0;
foreach ($components as $name => $cdata) {
    $cid++;
    $html = "<p><strong>What it does:</strong> {$cdata['what']}</p><p><strong>Tables:</strong> <code>{$cdata['tables']}</code></p><p><strong>Files:</strong> <code>{$cdata['files']}</code></p>";
    $secF .= '<div class="card shadow-sm mb-2"><div class="card-header p-0"><button class="btn btn-link btn-block text-left text-dark font-weight-bold p-3" data-toggle="collapse" data-target="#cg_'.$cid.'">'.$name.'</button></div><div id="cg_'.$cid.'" class="collapse" data-parent="#compGuideAccordion"><div class="card-body bg-light">'.$html.'</div></div></div>';
}
$secF .= '</div>';
echo debug_accordion_card('section-guide', 'F. Component Guide', $secF);

echo '</div>'; 
echo $OUTPUT->footer();