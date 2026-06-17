<?php
namespace local_advancedanalytics;

defined('MOODLE_INTERNAL') || die();

class analytics_service {
    protected $userid;
    protected $role;
    protected $department;
    protected $timerange;
    protected $timestart;
    protected $timeend;

    public function __construct(int $userid, string $role, ?string $department, int $timerange = 30) {
        $this->userid = $userid;
        $this->role = $role;
        $this->department = $department;
        $this->timerange = $timerange;
        $this->timeend = time();
        $this->timestart = $this->timeend - ($this->timerange * DAYSECS);
    }

    public function get_kpis(): array {
        global $DB;
        $forcelive = get_config('local_advancedanalytics', 'analytics_live_queries');
        
        if (!$forcelive && in_array($this->role, ['admin', 'manager'])) {
            $cache = \cache::make('local_advancedanalytics', 'analytics_kpis');
            $cachekey = $this->role . '_' . ($this->department ?: 'global') . '_' . $this->timerange;
            $data = $cache->get($cachekey);
            if ($data !== false) { return $data; }
        }

        $kpis = ['total_users' => 0, 'active_users' => 0, 'total_enrollments' => 0, 'total_completions' => 0];

        if ($this->role === 'admin') {
            $kpis['total_users'] = $DB->count_records_select('user', 'deleted = 0 AND confirmed = 1');
            $kpis['active_users'] = $DB->count_records_select('user', 'deleted = 0 AND confirmed = 1 AND lastaccess >= ?', [$this->timestart]);
            $kpis['total_enrollments'] = $DB->count_records_select('user_enrolments', 'status = 0');
            $kpis['total_completions'] = $DB->count_records_select('course_completions', 'timecompleted >= ? AND timecompleted <= ?', [$this->timestart, $this->timeend]);
        } elseif ($this->role === 'manager') {
            $dept_param = $this->department ?: 'INVALID_DEPT';
            $kpis['total_users'] = $DB->count_records_select('user', 'deleted = 0 AND confirmed = 1 AND department = ?', [$dept_param]);
            $kpis['active_users'] = $DB->count_records_select('user', 'deleted = 0 AND confirmed = 1 AND department = ? AND lastaccess >= ?', [$dept_param, $this->timestart]);
            $kpis['total_enrollments'] = $DB->count_records_sql("SELECT COUNT(ue.id) FROM {user_enrolments} ue JOIN {user} u ON ue.userid = u.id WHERE ue.status = 0 AND u.department = ?", [$dept_param]);
            $kpis['total_completions'] = $DB->count_records_sql("SELECT COUNT(cc.id) FROM {course_completions} cc JOIN {user} u ON cc.userid = u.id WHERE cc.timecompleted >= ? AND cc.timecompleted <= ? AND u.department = ?", [$this->timestart, $this->timeend, $dept_param]);
        } else {
            $kpis['total_users'] = 1;
            $kpis['active_users'] = 1;
            $kpis['total_enrollments'] = $DB->count_records('user_enrolments', ['userid' => $this->userid, 'status' => 0]);
            $kpis['total_completions'] = $DB->count_records_select('course_completions', 'userid = ? AND timecompleted >= ? AND timecompleted <= ?', [$this->userid, $this->timestart, $this->timeend]);
        }

        if (!$forcelive && isset($cache) && isset($cachekey)) { $cache->set($cachekey, $kpis); }
        return $kpis;
    }

    public function get_live_hybrid_scores(int $limit = 50): array {
        global $DB;
        $params = [];
        if ($this->role === 'admin') {
            $where = "ue.status = 0";
        } elseif ($this->role === 'manager') {
            $where = "ue.status = 0 AND u.department = :dept";
            $params['dept'] = $this->department ?: 'INVALID_DEPT';
        } else {
            $where = "ue.status = 0 AND u.id = :userid";
            $params['userid'] = $this->userid;
        }

        $sql_enrollments = "SELECT ue.id as uniqueid, u.id as learnerid, u.firstname, u.lastname, c.id as courseid, c.fullname, c.enablecompletion
                            FROM {course} c JOIN {enrol} e ON e.courseid = c.id JOIN {user_enrolments} ue ON ue.enrolid = e.id JOIN {user} u ON ue.userid = u.id
                            WHERE $where ORDER BY ue.timecreated DESC";
        $enrollments = $DB->get_records_sql($sql_enrollments, $params, 0, $limit);

        if (empty($enrollments)) return [];

        $course_ids = []; $user_ids = [];
        foreach ($enrollments as $e) { $course_ids[$e->courseid] = $e->courseid; $user_ids[$e->learnerid] = $e->learnerid; }

        list($c_sql, $c_params) = $DB->get_in_or_equal($course_ids);
        list($u_sql, $u_params) = $DB->get_in_or_equal($user_ids);
        $batch_params = array_merge($c_params, $u_params);

        $grade_sql = "SELECT gg.id, gg.userid, gi.courseid, gg.finalgrade, gi.grademax FROM {grade_items} gi JOIN {grade_grades} gg ON gg.itemid = gi.id 
                      WHERE gi.itemtype = 'course' AND gi.courseid $c_sql AND gg.userid $u_sql";
        $raw_grades = $DB->get_records_sql($grade_sql, $batch_params);
        
        $grades_indexed = [];
        foreach ($raw_grades as $rg) { $grades_indexed[$rg->userid . '_' . $rg->courseid] = $rg; }

        $progress_sql = "SELECT CONCAT(cmc.userid, '_', cm.course) as mapkey, COUNT(cm.id) as total_activities, SUM(CASE WHEN cmc.completionstate IN (1,2) THEN 1 ELSE 0 END) as completed_activities
                         FROM {course_modules} cm LEFT JOIN {course_modules_completion} cmc ON cmc.coursemoduleid = cm.id
                         WHERE cm.completion > 0 AND cm.course $c_sql AND cmc.userid $u_sql GROUP BY cmc.userid, cm.course";
        $raw_progress = $DB->get_records_sql($progress_sql, $batch_params);

        $results = [];
        foreach ($enrollments as $enrol) {
            $key = $enrol->learnerid . '_' . $enrol->courseid;
            $grade_data = $grades_indexed[$key] ?? null;
            $progress_data = $raw_progress[$key] ?? null;

            $record = new \stdClass();
            $record->learner_name = ($this->role === 'learner') ? 'You' : $enrol->firstname . ' ' . $enrol->lastname;
            $record->course_name = $enrol->fullname;
            $record->mode = 'None'; $record->score_display = 'N/A'; $record->status = 'Non-Graded / Untracked'; $record->is_passing = false;

            if ($grade_data && !is_null($grade_data->finalgrade)) {
                $record->mode = 'Gradebook';
                $percentage = round(($grade_data->finalgrade / $grade_data->grademax) * 100, 1);
                $record->score_display = $percentage . '%';
                $record->is_passing = ($percentage >= 50);
                $record->status = $record->is_passing ? 'Passed [Graded]' : 'Failing [Graded]';
            } elseif ($enrol->enablecompletion == 1 && $progress_data && $progress_data->total_activities > 0) {
                $record->mode = 'Activity Progress';
                $completion_pct = round(($progress_data->completed_activities / $progress_data->total_activities) * 100, 1);
                $record->score_display = $completion_pct . '% (' . $progress_data->completed_activities . '/' . $progress_data->total_activities . ')';
                $record->is_passing = true;
                $record->status = ($completion_pct == 100) ? 'Completed (No Grade)' : 'In-Progress';
            }
            $results[] = $record;
        }
        return $results;
    }

    // --- NEW METHODS FOR TIME TRACKING MODULE ---

    /**
     * Fetches aggregated time spent grouped by course.
     */
    public function get_time_by_course(int $limit = 10): array {
        global $DB;
        $params = [];
        if ($this->role === 'learner') {
            $where = "ts.userid = :userid";
            $params['userid'] = $this->userid;
        } elseif ($this->role === 'manager') {
            $where = "u.department = :dept";
            $params['dept'] = $this->department ?: 'INVALID_DEPT';
        } else {
            $where = "1=1";
        }

        $sql = "SELECT ts.courseid, c.fullname, SUM(ts.timespent) as totaltime, MAX(ts.lastping) as lastactive
                FROM {local_adv_time_spent} ts
                JOIN {user} u ON ts.userid = u.id
                LEFT JOIN {course} c ON ts.courseid = c.id
                WHERE $where
                GROUP BY ts.courseid, c.fullname
                ORDER BY totaltime DESC";
        
        return $DB->get_records_sql($sql, $params, 0, $limit);
    }

    /**
     * Finds users who have not logged in within the specified timeframe.
     */
    public function get_zero_activity_users(int $days = 7): array {
        global $DB;
        $params = ['timestart' => time() - ($days * DAYSECS)];
        $where = "u.deleted = 0 AND u.confirmed = 1 AND u.lastaccess < :timestart";
        
        if ($this->role === 'manager') {
            $where .= " AND u.department = :dept";
            $params['dept'] = $this->department ?: 'INVALID_DEPT';
        }

        $sql = "SELECT u.id, u.firstname, u.lastname, u.email, u.lastaccess
                FROM {user} u
                WHERE $where
                ORDER BY u.lastaccess DESC";
        
        return $DB->get_records_sql($sql, $params, 0, 20);
    }
}