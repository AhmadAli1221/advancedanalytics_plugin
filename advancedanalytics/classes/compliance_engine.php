<?php
namespace local_advancedanalytics;

defined('MOODLE_INTERNAL') || die();

class compliance_engine {
    protected $userid;
    protected $role;
    protected $department;

    public function __construct(int $userid, string $role, ?string $department) {
        $this->userid = $userid;
        $this->role = $role;
        $this->department = $department;
    }

    public static function calculate_compliance_status($record, int $now, int $grace_days): string {
        if (empty($record->completed_date)) {
            if ($now <= $record->required_by_date) {
                return 'pending';
            }
            if ($now <= ($record->required_by_date + ($grace_days * DAYSECS))) {
                return 'due_soon';
            }
            return 'overdue';
        }
        
        if (!empty($record->certification_expiry_date)) {
            if ($now > $record->certification_expiry_date) {
                return 'overdue';
            }
            if ($now > ($record->certification_expiry_date - (30 * DAYSECS))) {
                return 'expiring_soon';
            }
        }
        
        return 'completed';
    }

    public function get_learner_compliance(): array {
        global $DB;
        $sql = "
            SELECT ac.id, ac.userid, ac.courseid, ac.required_by_date, ac.completed_date, ac.status, ac.certification_expiry_date, ac.last_checked, c.fullname as coursename, cc.timecompleted as actual_completion
            FROM {local_adv_compliance} ac
            JOIN {course} c ON ac.courseid = c.id
            LEFT JOIN {course_completions} cc ON cc.userid = ac.userid AND cc.course = ac.courseid
            WHERE ac.userid = ?
            ORDER BY ac.required_by_date ASC
        ";
        $records = $DB->get_records_sql($sql, [$this->userid]);
        return $this->process_live_statuses($records ?: []);
    }

    public function get_aggregate_compliance(): array {
        global $DB;
        $params = [];
        $join_dept = "";
        $where_dept = "1=1";
        
        if ($this->role === 'manager') {
            $join_dept = "JOIN {user} u ON ac.userid = u.id";
            $where_dept = "u.department = :dept";
            $params['dept'] = $this->department ?: 'INVALID_DEPT';
        }

        $sql = "
            SELECT ac.id, ac.userid, ac.courseid, ac.required_by_date, ac.completed_date, ac.status, ac.certification_expiry_date, ac.last_checked, c.fullname as coursename, cc.timecompleted as actual_completion
            FROM {local_adv_compliance} ac
            JOIN {course} c ON ac.courseid = c.id
            LEFT JOIN {course_completions} cc ON cc.userid = ac.userid AND cc.course = ac.courseid
            $join_dept
            WHERE $where_dept
        ";
        $records = $DB->get_records_sql($sql, $params);
        $processed = $this->process_live_statuses($records ?: []);

        // RESTORED: The aggregation loop!
        $aggregated = [];
        foreach ($processed as $rec) {
            if (!isset($aggregated[$rec->courseid])) {
                $aggregated[$rec->courseid] = [
                    'coursename' => $rec->coursename,
                    'total' => 0,
                    'compliant' => 0,
                    'due_soon' => 0,
                    'overdue' => 0
                ];
            }
            $aggregated[$rec->courseid]['total']++;
            
            if (in_array($rec->live_status, ['completed', 'pending'])) {
                $aggregated[$rec->courseid]['compliant']++;
            } elseif (in_array($rec->live_status, ['due_soon', 'expiring_soon'])) {
                $aggregated[$rec->courseid]['due_soon']++;
            } else {
                $aggregated[$rec->courseid]['overdue']++;
            }
        }
        return $aggregated;
    }

    public function get_filtered_granular_compliance(int $courseid = 0, string $status = 'all', string $search = ''): array {
        global $DB;
        $params = [];
        $join_dept = "JOIN {user} u ON ac.userid = u.id";
        $where_clauses = ["u.deleted = 0 AND u.confirmed = 1"];

        if ($this->role === 'manager') {
            $where_clauses[] = "u.department = :dept";
            $params['dept'] = $this->department ?: 'INVALID_DEPT';
        } elseif ($this->role === 'learner') {
            $where_clauses[] = "ac.userid = :userid";
            $params['userid'] = $this->userid;
        }

        if ($courseid > 0) {
            $where_clauses[] = "ac.courseid = :courseid";
            $params['courseid'] = $courseid;
        }

        if (!empty($search) && $this->role !== 'learner') {
            $where_clauses[] = "(u.firstname LIKE :search1 OR u.lastname LIKE :search2)";
            $params['search1'] = '%' . $search . '%';
            $params['search2'] = '%' . $search . '%';
        }

        $where_sql = implode(' AND ', $where_clauses);

        $sql = "
            SELECT ac.id, ac.userid, ac.courseid, ac.required_by_date, ac.completed_date, ac.status, ac.certification_expiry_date, ac.last_checked, c.fullname as coursename, u.firstname, u.lastname, u.email, cc.timecompleted as actual_completion
            FROM {local_adv_compliance} ac
            JOIN {course} c ON ac.courseid = c.id
            LEFT JOIN {course_completions} cc ON cc.userid = ac.userid AND cc.course = ac.courseid
            $join_dept
            WHERE $where_sql
            ORDER BY ac.required_by_date ASC
        ";
        
        $raw_records = $DB->get_records_sql($sql, $params);
        if (empty($raw_records)) return [];

        $processed = $this->process_live_statuses($raw_records);

        if ($status !== 'all') {
            $filtered = [];
            foreach ($processed as $rec) {
                $is_comp = in_array($rec->live_status, ['completed', 'pending']);
                $is_due = in_array($rec->live_status, ['due_soon', 'expiring_soon']);
                $is_over = ($rec->live_status === 'overdue');

                if ($status === 'compliant' && $is_comp) $filtered[] = $rec;
                elseif ($status === 'due_soon' && $is_due) $filtered[] = $rec;
                elseif ($status === 'overdue' && $is_over) $filtered[] = $rec;
            }
            $processed = $filtered;
        }

        if (empty($processed)) return [];

        $c_ids = []; $u_ids = [];
        foreach ($processed as $p) { $c_ids[$p->courseid] = $p->courseid; $u_ids[$p->userid] = $p->userid; }
        list($c_sql, $c_params) = $DB->get_in_or_equal($c_ids);
        list($u_sql, $u_params) = $DB->get_in_or_equal($u_ids);
        
        $prog_sql = "
            SELECT CONCAT(cmc.userid, '_', cm.course) as mapkey, COUNT(cm.id) as total_act, SUM(CASE WHEN cmc.completionstate IN (1,2) THEN 1 ELSE 0 END) as comp_act
            FROM {course_modules} cm
            LEFT JOIN {course_modules_completion} cmc ON cmc.coursemoduleid = cm.id
            WHERE cm.completion > 0 AND cm.course $c_sql AND cmc.userid $u_sql
            GROUP BY cmc.userid, cm.course
        ";
        $prog_recs = $DB->get_records_sql($prog_sql, array_merge($c_params, $u_params));

        foreach ($processed as $p) {
            $key = $p->userid . '_' . $p->courseid;
            $p->progress_pct = 0;
            if (isset($prog_recs[$key]) && $prog_recs[$key]->total_act > 0) {
                $p->progress_pct = round(($prog_recs[$key]->comp_act / $prog_recs[$key]->total_act) * 100);
            }
            if ($p->live_status === 'completed') $p->progress_pct = 100;
        }

        return $processed;
    }

    public function get_summary_stats(): array {
        $records = [];
        if ($this->role === 'learner') {
            $records = $this->get_learner_compliance();
        } else {
            global $DB;
            $params = [];
            $join_dept = "";
            $where_dept = "1=1";
            if ($this->role === 'manager') {
                $join_dept = "JOIN {user} u ON ac.userid = u.id";
                $where_dept = "u.department = :dept";
                $params['dept'] = $this->department ?: 'INVALID_DEPT';
            }
            $sql = "SELECT ac.id, ac.userid, ac.courseid, ac.required_by_date, ac.completed_date, ac.status, ac.certification_expiry_date, ac.last_checked, cc.timecompleted as actual_completion 
                    FROM {local_adv_compliance} ac 
                    LEFT JOIN {course_completions} cc ON cc.userid = ac.userid AND cc.course = ac.courseid
                    $join_dept WHERE $where_dept";
            $raw_records = $DB->get_records_sql($sql, $params);
            $records = $this->process_live_statuses($raw_records ?: []);
        }

        $summary = ['total' => count($records), 'compliant' => 0, 'due_soon' => 0, 'overdue' => 0];
        foreach ($records as $rec) {
            if (in_array($rec->live_status, ['completed', 'pending'])) {
                $summary['compliant']++;
            } elseif (in_array($rec->live_status, ['due_soon', 'expiring_soon'])) {
                $summary['due_soon']++;
            } else {
                $summary['overdue']++;
            }
        }
        return $summary;
    }

    private function process_live_statuses(array $records): array {
        $now = time();
        $grace_days = get_config('local_advancedanalytics', 'analytics_compliance_grace_days') ?: 7; 
        
        foreach ($records as $record) {
            if (empty($record->completed_date) && !empty($record->actual_completion)) {
                $record->completed_date = $record->actual_completion;
            }
            $record->live_status = self::calculate_compliance_status($record, $now, (int)$grace_days);
        }
        return $records;
    }

    public static function get_status_badge(string $status): string {
        switch ($status) {
            case 'completed': 
                return '<span class="badge badge-success">' . get_string('status_completed', 'local_advancedanalytics') . '</span>';
            case 'pending': 
                return '<span class="badge badge-info">' . get_string('status_pending', 'local_advancedanalytics') . '</span>';
            case 'due_soon': 
            case 'expiring_soon':
                $str = ($status === 'due_soon') ? get_string('status_due_soon', 'local_advancedanalytics') : get_string('status_expiring_soon', 'local_advancedanalytics');
                return '<span class="badge badge-warning text-dark">' . $str . '</span>';
            case 'overdue': 
                return '<span class="badge badge-danger">' . get_string('status_overdue', 'local_advancedanalytics') . '</span>';
            default: 
                return '<span class="badge badge-secondary">' . s($status) . '</span>';
        }
    }
}