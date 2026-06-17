<?php
require_once(__DIR__ . '/../../../config.php');

require_login();
$context = context_system::instance();

$can_view = has_capability('local/advancedanalytics:viewall', $context) || 
            has_capability('local/advancedanalytics:viewdepartment', $context) || 
            has_capability('local/advancedanalytics:viewown', $context);

if (!$can_view) {
    throw new \moodle_exception('nopermissions', 'error', '', 'access quiz analytics');
}

if (has_capability('local/advancedanalytics:viewall', $context) || is_siteadmin()) {
    $role = 'admin'; $department = null;
} elseif (has_capability('local/advancedanalytics:viewdepartment', $context)) {
    $role = 'manager'; $department = $USER->department;
} else {
    $role = 'learner'; $department = null;
}

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/advancedanalytics/pages/quiz.php'));
$PAGE->set_title(get_string('page_quiz', 'local_advancedanalytics'));
$PAGE->set_heading(get_string('page_quiz', 'local_advancedanalytics'));
$PAGE->navbar->add(get_string('pluginname', 'local_advancedanalytics'), new moodle_url('/local/advancedanalytics/index.php'));
$PAGE->navbar->add(get_string('page_quiz', 'local_advancedanalytics'));

// --- FILTER CAPTURE ---
$filter_course = optional_param('filter_course', 0, PARAM_INT);
$filter_status = optional_param('filter_status', 'all', PARAM_ALPHA);
$filter_search = optional_param('filter_search', '', PARAM_TEXT);
$filter_days   = optional_param('filter_days', 30, PARAM_INT);

$timestart = time() - ($filter_days * DAYSECS);

// --- BUILD THE SQL QUERY DYNAMICALLY ---
$params = ['timestart' => $timestart];
$where_clauses = ["qa.timemodified >= :timestart"];

if ($role === 'manager') {
    $where_clauses[] = "u.department = :dept";
    $params['dept'] = $department ?: 'INVALID_DEPT';
} elseif ($role === 'learner') {
    $where_clauses[] = "u.id = :userid";
    $params['userid'] = $USER->id;
}

if ($filter_course > 0) {
    $where_clauses[] = "c.id = :courseid";
    $params['courseid'] = $filter_course;
}
if ($filter_status !== 'all') {
    $where_clauses[] = "qa.state = :state";
    $params['state'] = $filter_status;
}
if (!empty($filter_search) && $role !== 'learner') {
    $where_clauses[] = "(u.firstname LIKE :search1 OR u.lastname LIKE :search2)";
    $params['search1'] = '%' . $filter_search . '%';
    $params['search2'] = '%' . $filter_search . '%';
}

$where_sql = implode(' AND ', $where_clauses);

// Fetch the Data
$sql = "
    SELECT qa.id, u.id as userid, u.firstname, u.lastname, q.id AS quiz_id, q.name AS quizname, c.id AS courseid, c.fullname AS coursename, 
           qa.state, qa.sumgrades, q.sumgrades AS maxgrade, qa.timefinish, qa.timemodified, qa.attempt
    FROM {quiz_attempts} qa
    JOIN {quiz} q ON qa.quiz = q.id
    JOIN {course} c ON q.course = c.id
    JOIN {user} u ON qa.userid = u.id
    WHERE $where_sql
    ORDER BY qa.timemodified DESC
";

$attempts = $DB->get_records_sql($sql, $params, 0, 100); 

echo $OUTPUT->header();
echo \local_advancedanalytics\ui_helper::render_tabs('quiz');

// --- THE FILTER BAR UI ---
echo html_writer::start_div('card p-3 mb-4 bg-light shadow-sm');
echo html_writer::start_tag('form', ['method' => 'get', 'class' => 'form-inline']);

echo html_writer::tag('label', 'Timeframe: ', ['class' => 'mr-2 font-weight-bold']);
echo html_writer::start_tag('select', ['name' => 'filter_days', 'class' => 'custom-select mr-4']);
foreach ([7 => 'Last 7 Days', 30 => 'Last 30 Days', 90 => 'Last 90 Days', 365 => 'Last Year'] as $val => $label) {
    $sel = ($filter_days == $val) ? 'selected' : '';
    echo "<option value=\"$val\" $sel>$label</option>";
}
echo html_writer::end_tag('select');

echo html_writer::tag('label', 'Status: ', ['class' => 'mr-2 font-weight-bold']);
echo html_writer::start_tag('select', ['name' => 'filter_status', 'class' => 'custom-select mr-4']);
foreach (['all' => 'All Attempts', 'finished' => 'Finished / Graded', 'inprogress' => 'In Progress', 'abandoned' => 'Abandoned'] as $val => $label) {
    $sel = ($filter_status == $val) ? 'selected' : '';
    echo "<option value=\"$val\" $sel>$label</option>";
}
echo html_writer::end_tag('select');

if ($role !== 'learner') {
    echo html_writer::tag('label', 'Search Learner: ', ['class' => 'mr-2 font-weight-bold']);
    echo html_writer::empty_tag('input', ['type' => 'text', 'name' => 'filter_search', 'value' => s($filter_search), 'class' => 'form-control mr-4', 'placeholder' => 'Name...']);
}

echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => 'Apply Filters', 'class' => 'btn btn-primary']);
if ($filter_status !== 'all' || !empty($filter_search)) {
    echo html_writer::link(new moodle_url('/local/advancedanalytics/pages/quiz.php'), 'Clear', ['class' => 'btn btn-link text-muted ml-2']);
}
echo html_writer::end_tag('form');
echo html_writer::end_div();

// --- DATA RENDERING ---
if (empty($attempts)) {
    echo $OUTPUT->notification('No quiz activity found matching your filters.', 'info');
} else {
    $total_finished = 0; $total_passed = 0; $sum_score = 0;
    foreach ($attempts as $a) {
        if ($a->state === 'finished' && $a->maxgrade > 0) {
            $total_finished++;
            $pct = ($a->sumgrades / $a->maxgrade) * 100;
            $sum_score += $pct;
            if ($pct >= 50) $total_passed++;
        }
    }
    
    echo html_writer::start_div('row mb-4');
        $kpi_col = 'col-md-4';
        echo html_writer::start_div($kpi_col);
        echo $OUTPUT->render_from_template('local_advancedanalytics/kpi_card', ['value' => count($attempts), 'label' => 'Total Attempts Mapped', 'tooltip_text' => 'Attempts matching current filters.']);
        echo html_writer::end_div();
        
        if ($total_finished > 0) {
            $avg = round($sum_score / $total_finished, 1) . '%';
            $pass_rate = round(($total_passed / $total_finished) * 100, 1) . '%';
            
            echo html_writer::start_div($kpi_col);
            echo $OUTPUT->render_from_template('local_advancedanalytics/kpi_card', ['value' => $avg, 'label' => 'Average Filtered Score', 'tooltip_text' => 'Mean score of the finished attempts currently visible.']);
            echo html_writer::end_div();
            
            echo html_writer::start_div($kpi_col);
            echo $OUTPUT->render_from_template('local_advancedanalytics/kpi_card', ['value' => $pass_rate, 'label' => 'Filtered Pass Rate', 'tooltip_text' => 'Percentage of visible finished attempts that scored 50% or higher.']);
            echo html_writer::end_div();
        }
    echo html_writer::end_div();

    echo html_writer::tag('h4', 'Granular Attempt Log', ['class' => 'mb-3 border-bottom pb-2']);
    $table = new html_table();
    $table->attributes['class'] = 'table table-hover table-striped bg-white shadow-sm mb-5';
    $table->head = ['Learner', 'Quiz Context', 'Attempt #', 'Status', 'Final Grade', 'Last Modified'];

    foreach ($attempts as $a) {
        $name = ($role === 'learner') ? 'You' : s($a->firstname . ' ' . $a->lastname);
        $quiz_cell = html_writer::tag('strong', s($a->quizname)) . html_writer::empty_tag('br') . html_writer::tag('small', s($a->coursename), ['class' => 'text-muted']);
        
        switch ($a->state) {
            case 'finished': $badge = '<span class="badge badge-success">Finished (Graded)</span>'; break;
            case 'inprogress': $badge = '<span class="badge badge-info">In Progress (Non-Graded)</span>'; break;
            case 'abandoned': $badge = '<span class="badge badge-warning text-dark">Abandoned</span>'; break;
            default: $badge = '<span class="badge badge-secondary">' . s($a->state) . '</span>';
        }

        if ($a->state === 'finished' && $a->maxgrade > 0) {
            $pct = round(($a->sumgrades / $a->maxgrade) * 100, 1);
            $grade_class = ($pct >= 50) ? 'text-success font-weight-bold' : 'text-danger font-weight-bold';
            $grade = html_writer::tag('span', $pct . '%', ['class' => $grade_class]) . html_writer::tag('small', ' (' . round($a->sumgrades, 2) . '/' . round($a->maxgrade, 2) . ')', ['class' => 'text-muted']);
        } else {
            $grade = '<span class="text-muted">N/A</span>';
        }

        $table->data[] = [
            $name, $quiz_cell, $a->attempt, $badge, $grade,
            userdate($a->timemodified, get_string('strftimedatetimeshort', 'core_langconfig'))
        ];
    }
    echo html_writer::table($table);

    // ---------------------------------------------------------
    // PART 9: SCORE DISTRIBUTION ACCORDION
    // ---------------------------------------------------------
    $unique_quizzes = [];
    foreach ($attempts as $a) {
        if (!isset($unique_quizzes[$a->quiz_id])) {
            $unique_quizzes[$a->quiz_id] = $a->quizname;
        }
    }
    $unique_quizzes = array_slice($unique_quizzes, 0, 5, true); 

    if (!empty($unique_quizzes)) {
        echo html_writer::tag('h4', 'Per-Quiz Score Distribution', ['class' => 'mt-5 mb-3 border-bottom pb-2']);
        echo html_writer::start_div('accordion', ['id' => 'quizAccordion']);
        
        $is_first = true;
        foreach ($unique_quizzes as $qid => $qname) {
            $hist_where = $role === 'manager' ? "AND u.department = ?" : ($role === 'learner' ? "AND qa.userid = ?" : "");
            $hist_param = $role === 'manager' ? [$qid, $department] : ($role === 'learner' ? [$qid, $USER->id] : [$qid]);
            
            $hist_rows = $DB->get_records_sql(
                "SELECT qa.id, qa.sumgrades, q.sumgrades as maxgrade
                 FROM {quiz_attempts} qa JOIN {quiz} q ON qa.quiz = q.id
                 JOIN {user} u ON qa.userid = u.id
                 WHERE qa.quiz = ? AND qa.state = 'finished' AND qa.sumgrades IS NOT NULL $hist_where",
                $hist_param
            );
            
            $buckets = array_fill(0, 10, 0);
            foreach ($hist_rows as $h) {
                $pct    = $h->maxgrade > 0 ? ($h->sumgrades / $h->maxgrade) * 100 : 0;
                $bucket = min(9, (int)floor($pct / 10));
                $buckets[$bucket]++;
            }
            $total_attempts = array_sum($buckets);
            $passed         = array_sum(array_slice($buckets, 5));
            $pass_rate      = $total_attempts > 0 ? round(($passed / $total_attempts) * 100, 1) : 0;
            
            $bucket_labels = ['0-10%','11-20%','21-30%','31-40%','41-50%','51-60%','61-70%','71-80%','81-90%','91-100%'];
            
            $accordion_id = 'quiz_dist_' . $qid;
            $show_class = $is_first ? 'show' : '';
            $aria_exp   = $is_first ? 'true' : 'false';

            echo html_writer::start_div('card shadow-sm mb-2');
            echo html_writer::start_div('card-header p-0', ['id' => 'heading_' . $qid]);
            
            echo '<button class="btn btn-link btn-block text-left p-3 font-weight-bold text-dark" ' .
                 'data-toggle="collapse" data-bs-toggle="collapse" ' .
                 'data-target="#' . $accordion_id . '" data-bs-target="#' . $accordion_id . '" ' .
                 'aria-expanded="' . $aria_exp . '" aria-controls="' . $accordion_id . '">'
               . s($qname) . ' <span class="badge badge-secondary ml-2">' . $total_attempts . ' attempts</span> <span class="badge badge-'.($pass_rate >= 50 ? 'success' : 'warning').' ml-2">' . $pass_rate . '% pass rate</span>'
               . '</button>';
            echo html_writer::end_div();
            
            echo html_writer::start_div('collapse ' . $show_class, ['id' => $accordion_id, 'aria-labelledby' => 'heading_' . $qid, 'data-parent' => '#quizAccordion']);
            echo html_writer::start_div('card-body');
            
            if ($total_attempts > 0) {
                $hist_chart = new \core\chart_bar();
                $hist_chart->add_series(new \core\chart_series('Attempts', array_values($buckets)));
                $hist_chart->set_labels($bucket_labels);
                
                // THE FIX: Explicitly setting the Max Value forces Chart.js to abandon decimal auto-scaling
                $max_val = max($buckets);
                $y_max = max(5, ceil(($max_val + 1) / 5) * 5); // Forces scale to 5, 10, 15...

                $count_axis = new \core\chart_axis();
                $count_axis->set_min(0);
                $count_axis->set_max($y_max);
                $count_axis->set_stepsize(max(1, $y_max / 5)); 
                $hist_chart->set_yaxis($count_axis);
                
                echo $OUTPUT->render($hist_chart);
            } else {
                echo html_writer::tag('p', 'No finished attempts for this quiz matching current filters.', ['class' => 'text-muted']);
            }
            echo html_writer::end_div();
            echo html_writer::end_div();
            echo html_writer::end_div();
            
            $is_first = false;
        }
        echo html_writer::end_div();
    }
}

echo $OUTPUT->footer();