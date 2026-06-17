<?php
require_once(__DIR__ . '/../../../config.php');

require_login();
$context = context_system::instance();

// Security: Strictly Site Admins or Global Analytics Executives
if (!is_siteadmin() && !has_capability('local/advancedanalytics:viewall', $context)) {
    throw new \moodle_exception('nopermissions', 'error', '', 'manage mandatory courses');
}

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/advancedanalytics/pages/compliance_manage.php'));
$PAGE->set_title('Manage Mandatory Courses');
$PAGE->set_heading('Manage Mandatory Courses');
$PAGE->navbar->add(get_string('pluginname', 'local_advancedanalytics'), new moodle_url('/local/advancedanalytics/index.php'));
$PAGE->navbar->add(get_string('page_compliance', 'local_advancedanalytics'), new moodle_url('/local/advancedanalytics/pages/compliance.php'));
$PAGE->navbar->add('Manage Mandatory Courses');

// --- HANDLE FORM SUBMISSIONS ---
$action = optional_param('action', '', PARAM_ALPHA);
if ($action === 'add' && confirm_sesskey()) {
    $courseid = required_param('courseid', PARAM_INT);
    $grace = required_param('grace_period_days', PARAM_INT);
    $recert = required_param('recertification_period_days', PARAM_INT);

    if (!$DB->record_exists('local_adv_mandatory_courses', ['courseid' => $courseid])) {
        // 1. Save the rule
        $record = new \stdClass();
        $record->courseid = $courseid;
        $record->grace_period_days = $grace;
        $record->recertification_period_days = $recert;
        $record->created_by = $USER->id;
        $record->timecreated = time();
        $DB->insert_record('local_adv_mandatory_courses', $record);
        
        // 2. AUTO-SYNC: Instantly populate compliance records for currently enrolled users
        $enrolled_users = $DB->get_records_sql("
            SELECT DISTINCT u.id 
            FROM {user} u
            JOIN {user_enrolments} ue ON ue.userid = u.id
            JOIN {enrol} e ON ue.enrolid = e.id
            WHERE e.courseid = ? AND u.deleted = 0
        ", [$courseid]);

        $now = time();
        $due_date = $now + (30 * DAYSECS); // Give users 30 days to complete

        foreach ($enrolled_users as $user) {
            if (!$DB->record_exists('local_adv_compliance', ['userid' => $user->id, 'courseid' => $courseid])) {
                $comp = new \stdClass();
                $comp->userid = $user->id;
                $comp->courseid = $courseid;
                $comp->required_by_date = $due_date;
                $comp->status = 'pending';
                $comp->last_checked = $now;
                $DB->insert_record('local_adv_compliance', $comp);
            }
        }
        
        redirect(new moodle_url('/local/advancedanalytics/pages/compliance_manage.php'), 'Mandatory course added and synced successfully.', null, \core\output\notification::NOTIFY_SUCCESS);
    }
} elseif ($action === 'remove' && confirm_sesskey()) {
    $id = required_param('id', PARAM_INT);
    $rule = $DB->get_record('local_adv_mandatory_courses', ['id' => $id]);
    if ($rule) {
        $DB->delete_records('local_adv_compliance', ['courseid' => $rule->courseid]); // Wipe related tracker records
        $DB->delete_records('local_adv_mandatory_courses', ['id' => $id]);
    }
    redirect(new moodle_url('/local/advancedanalytics/pages/compliance_manage.php'), 'Course and tracking records removed.', null, \core\output\notification::NOTIFY_INFO);
}

echo $OUTPUT->header();

echo html_writer::start_div('d-flex justify-content-between align-items-center mb-4');
echo html_writer::tag('h3', 'Mandatory Course Configuration');
echo html_writer::link(new moodle_url('/local/advancedanalytics/pages/compliance.php'), '← Back to Compliance Dashboard', ['class' => 'btn btn-outline-secondary']);
echo html_writer::end_div();

// --- ADD NEW FORM ---
$courses = $DB->get_records_menu('course', ['enablecompletion' => 1], 'fullname ASC', 'id, fullname');
unset($courses[1]); // Remove site frontpage

echo html_writer::start_div('card p-4 shadow-sm mb-5 bg-light');
echo html_writer::tag('h5', 'Add a Mandatory Course');
echo html_writer::start_tag('form', ['method' => 'post', 'action' => 'compliance_manage.php', 'class' => 'form-inline mt-3']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'add']);

echo html_writer::start_tag('select', ['name' => 'courseid', 'class' => 'custom-select mr-3', 'required' => 'required']);
echo html_writer::tag('option', 'Select a course (Completion Tracking Enabled)...', ['value' => '']);
foreach ($courses as $id => $name) {
    echo html_writer::tag('option', s($name), ['value' => $id]);
}
echo html_writer::end_tag('select');

echo html_writer::tag('label', 'Grace Period (Days):', ['class' => 'mr-2']);
echo html_writer::empty_tag('input', ['type' => 'number', 'name' => 'grace_period_days', 'value' => 7, 'class' => 'form-control mr-3', 'style' => 'width: 80px;']);

echo html_writer::tag('label', 'Recertification (Days, 0=Never):', ['class' => 'mr-2']);
echo html_writer::empty_tag('input', ['type' => 'number', 'name' => 'recertification_period_days', 'value' => 365, 'class' => 'form-control mr-3', 'style' => 'width: 80px;']);

echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => 'Set as Mandatory', 'class' => 'btn btn-primary']);
echo html_writer::end_tag('form');
echo html_writer::end_div();

// --- LIST EXISTING ---
$sql = "SELECT mc.*, c.fullname, u.firstname, u.lastname 
        FROM {local_adv_mandatory_courses} mc
        JOIN {course} c ON mc.courseid = c.id
        JOIN {user} u ON mc.created_by = u.id
        ORDER BY mc.timecreated DESC";
$mandatory_list = $DB->get_records_sql($sql);

if (empty($mandatory_list)) {
    echo $OUTPUT->notification('No mandatory courses configured.', 'info');
} else {
    $table = new html_table();
    $table->attributes['class'] = 'table table-hover table-striped bg-white shadow-sm';
    $table->head = ['Course', 'Grace Period', 'Recertification Cycle', 'Added By', 'Action'];

    foreach ($mandatory_list as $row) {
        $recert = $row->recertification_period_days > 0 ? $row->recertification_period_days . ' Days' : 'Never Expires';
        
        $remove_url = new moodle_url('/local/advancedanalytics/pages/compliance_manage.php', [
            'action' => 'remove', 'id' => $row->id, 'sesskey' => sesskey()
        ]);
        $remove_btn = html_writer::link($remove_url, 'Remove', ['class' => 'btn btn-sm btn-danger', 'onclick' => 'return confirm("Remove this mandatory requirement and wipe associated tracking data?");']);

        $table->data[] = [s($row->fullname), $row->grace_period_days . ' Days', $recert, s($row->firstname . ' ' . $row->lastname), $remove_btn];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->footer();