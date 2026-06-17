<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once(__DIR__ . '/../../../config.php');

require_login();
$context = context_system::instance();

if (!is_siteadmin() && !has_capability('local/advancedanalytics:viewall', $context)) {
    throw new \moodle_exception('nopermissions', 'error', '', 'access automation manager');
}

$action = optional_param('action', '', PARAM_ALPHA);

// --- HANDLE FORM SUBMISSIONS & ACTIONS ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && confirm_sesskey()) {
    
    if ($action === 'create') {
        $record = new \stdClass();
        $record->name        = optional_param('sched_name', '', PARAM_TEXT);
        $record->report_type = optional_param('report_type', 'executive', PARAM_ALPHA);
        $record->audience    = optional_param('audience', 'admin', PARAM_ALPHA);
        $record->department  = optional_param('department', '', PARAM_TEXT);
        $record->frequency   = optional_param('frequency', 'weekly', PARAM_ALPHA);
        $record->creatorid   = $USER->id;
        $record->timecreated = time();
        $record->lastrun     = 0;
        
        $DB->insert_record('local_adv_schedules', $record);
        redirect(new moodle_url('/local/advancedanalytics/pages/automation.php'), 'New schedule created successfully!', null, \core\output\notification::NOTIFY_SUCCESS);
    }
    
    if ($action === 'delete') {
        $id = optional_param('sched_id', 0, PARAM_INT);
        $DB->delete_records('local_adv_schedules', ['id' => $id]);
        redirect(new moodle_url('/local/advancedanalytics/pages/automation.php'), 'Schedule deleted.', null, \core\output\notification::NOTIFY_INFO);
    }

    if ($action === 'force_dispatch') {
        $sent_count = \local_advancedanalytics\automation_engine::dispatch_due_reports(true); // TRUE forces immediate send
        redirect(new moodle_url('/local/advancedanalytics/pages/automation.php'), "Test complete: $sent_count emails were dispatched.", null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/advancedanalytics/pages/automation.php'));
$PAGE->set_title('Automation Manager');
$PAGE->set_heading('Automation Manager');
$PAGE->navbar->add('Advanced Analytics', new moodle_url('/local/advancedanalytics/index.php'));
$PAGE->navbar->add('Automation');

echo $OUTPUT->header();
echo \local_advancedanalytics\ui_helper::render_tabs('automation');

echo html_writer::start_div('d-flex justify-content-between align-items-center mb-4 border-bottom pb-2');
echo html_writer::tag('h3', 'Email Automation & Reporting', ['class' => 'm-0']);

// TEST BUTTON: Forces an immediate dispatch
echo '<form method="post" class="m-0" onsubmit="return confirm(\'This will immediately send emails to everyone in your active schedules. Continue?\');">';
echo '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
echo '<input type="hidden" name="action" value="force_dispatch">';
echo '<button type="submit" class="btn btn-warning font-weight-bold">⚡ Test: Force Dispatch Now</button>';
echo '</form>';
echo html_writer::end_div();

echo html_writer::start_div('row');

// ====================================================
// COLUMN 1: CREATE NEW SCHEDULE FORM
// ====================================================
echo html_writer::start_div('col-md-4');
echo html_writer::start_div('card shadow-sm border-primary mb-4');
echo html_writer::start_div('card-header bg-primary text-white font-weight-bold');
echo '🗓️ Create New Schedule';
echo html_writer::end_div();
echo html_writer::start_div('card-body bg-light');

echo '<form method="post" action="automation.php">';
echo '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
echo '<input type="hidden" name="action" value="create">';

echo '<div class="form-group">';
echo '<label class="font-weight-bold">Schedule Name</label>';
echo '<input type="text" name="sched_name" class="form-control" placeholder="e.g., Weekly Exec Summary" required>';
echo '</div>';

echo '<div class="form-group">';
echo '<label class="font-weight-bold">Report Type (Content)</label>';
echo '<select name="report_type" class="custom-select">';
echo '<option value="executive">Global Executive Report</option>';
echo '<option value="department">Department Report (Team Data)</option>';
echo '<option value="learner">Learner Report (Personal Data)</option>';
echo '</select>';
echo '</div>';

echo '<div class="form-group">';
echo '<label class="font-weight-bold">Target Audience (Recipients)</label>';
echo '<select name="audience" class="custom-select">';
echo '<option value="admin">Site Administrators Only</option>';
echo '<option value="manager">Department Managers</option>';
echo '<option value="learner">All Active Learners</option>';
echo '</select>';
echo '</div>';

$dept_options = $DB->get_fieldset_sql("SELECT DISTINCT department FROM {user} WHERE deleted = 0 AND department IS NOT NULL AND department <> '' ORDER BY department ASC");
$dept_options = $dept_options ?: [];
echo '<div class="form-group">';
echo '<label class="font-weight-bold">Limit to Department (Optional)</label>';
echo '<select name="department" class="custom-select"><option value="">-- All Departments --</option>';
foreach ($dept_options as $d) {
    echo '<option value="' . s($d) . '">' . s($d) . '</option>';
}
echo '</select>';
echo '<small class="text-muted">Leave empty to send to everyone in the target audience.</small>';
echo '</div>';

echo '<div class="form-group">';
echo '<label class="font-weight-bold">Delivery Frequency</label>';
echo '<select name="frequency" class="custom-select">';
echo '<option value="daily">Daily</option>';
echo '<option value="weekly">Weekly (Mondays)</option>';
echo '<option value="monthly">Monthly (1st of Month)</option>';
echo '</select>';
echo '</div>';

echo '<button type="submit" class="btn btn-primary btn-block mt-4">Save Schedule</button>';
echo '</form>';

echo html_writer::end_div();
echo html_writer::end_div();
echo html_writer::end_div();

// ====================================================
// COLUMN 2: ACTIVE SCHEDULES & LOGS
// ====================================================
echo html_writer::start_div('col-md-8');

$schedules = $DB->get_records('local_adv_schedules', null, 'timecreated DESC');

echo html_writer::tag('h5', 'Active Email Schedules', ['class' => 'text-primary']);
if (empty($schedules)) {
    echo html_writer::tag('div', 'No automated reports are currently scheduled.', ['class' => 'alert alert-info shadow-sm']);
} else {
    $st = new html_table();
    $st->attributes['class'] = 'table table-hover table-striped bg-white shadow-sm';
    $st->head = ['Name', 'Content', 'Audience', 'Frequency', 'Last Run', 'Action'];
    
    foreach ($schedules as $s) {
        $freq_badge = '';
        if ($s->frequency === 'daily') $freq_badge = '<span class="badge badge-info">Daily</span>';
        if ($s->frequency === 'weekly') $freq_badge = '<span class="badge badge-success">Weekly</span>';
        if ($s->frequency === 'monthly') $freq_badge = '<span class="badge badge-warning text-dark">Monthly</span>';
        
        $last_run = $s->lastrun > 0 ? userdate($s->lastrun, '%Y-%m-%d %H:%M') : '<i>Never</i>';
        
        $delete_btn = '<form method="post" style="display:inline;" onsubmit="return confirm(\'Delete this schedule?\');">
            <input type="hidden" name="sesskey" value="'.sesskey().'">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="sched_id" value="'.$s->id.'">
            <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
        </form>';
        
        $audience_str = ucfirst($s->audience);
        if (!empty($s->department)) {
            $audience_str .= ' <small class="text-muted">(' . s($s->department) . ')</small>';
        }

        $st->data[] = [
            '<strong>' . s($s->name) . '</strong>',
            ucfirst($s->report_type),
            $audience_str,
            $freq_badge,
            $last_run,
            $delete_btn
        ];
    }
    echo html_writer::table($st);
}

// ====================================================
// UPDATED EMAIL AUDIT LOG TABLE (WITH ACTUAL EMAILS)
// ====================================================
echo html_writer::tag('h5', 'Recent Dispatch Logs', ['class' => 'text-secondary mt-5']);

// FIX: Join the user table to get real names and emails instead of a useless ID.
$log_sql = "
    SELECT l.*, u.firstname, u.lastname, u.email 
    FROM {local_adv_email_logs} l
    LEFT JOIN {user} u ON l.recipientid = u.id
    ORDER BY l.timecreated DESC
";
$logs = $DB->get_records_sql($log_sql, null, 0, 15);

if (empty($logs)) {
    echo html_writer::tag('p', 'No emails have been dispatched yet.', ['class' => 'text-muted']);
} else {
    $lt = new html_table();
    $lt->attributes['class'] = 'table table-sm table-bordered bg-white shadow-sm';
    $lt->head = ['Date', 'Recipient', 'Subject', 'Status'];
    
    foreach ($logs as $l) {
        $status_badge = $l->status === 'sent' 
            ? '<span class="badge badge-success">Delivered (Handed to Server)</span>' 
            : '<span class="badge badge-danger">Failed</span>';
            
        if ($l->status === 'failed' && !empty($l->errormessage)) {
            $status_badge .= ' <small class="text-danger d-block">'.s($l->errormessage).'</small>';
        }
        
        $recipient_details = $l->email 
            ? '<strong>'.s($l->firstname . ' ' . $l->lastname).'</strong><br><small class="text-muted">'.s($l->email).'</small>'
            : '<span class="text-danger">Deleted User (ID: '.$l->recipientid.')</span>';

        $lt->data[] = [
            userdate($l->timecreated, '%b %d, %H:%M'),
            $recipient_details,
            s($l->subject),
            $status_badge
        ];
    }
    echo html_writer::table($lt);
}

echo html_writer::end_div();
echo html_writer::end_div(); // End Row

echo $OUTPUT->footer();