<?php
namespace local_advancedanalytics\task;

defined('MOODLE_INTERNAL') || die();

class aggregate_analytics extends \core\task\scheduled_task {

    public function get_name(): string {
        return get_string('task_aggregate', 'local_advancedanalytics');
    }

    public function execute(): void {
        global $CFG;
        mtrace('Advanced Analytics: Starting aggregation...');
        
        $timeframes = [7, 30, 90, 365];
        $this->aggregate_department_stats($timeframes);
        $this->aggregate_user_course_cache();
        $this->sync_new_enrolments_to_compliance();
        
        $insights = new \local_advancedanalytics\insights_engine();
        $insights->run_all_rules();

        // ==========================================
        // NEW PHASE 3: AUTOMATION DISPATCHER
        // ==========================================
        mtrace('Advanced Analytics: Checking Scheduled Email Reports...');
        if (class_exists('\local_advancedanalytics\automation_engine')) {
            $sent = \local_advancedanalytics\automation_engine::dispatch_due_reports(false);
            mtrace("Advanced Analytics: Dispatched $sent automated emails.");
        }
        
        // Invalidate MUC Caches so the UI fetches the fresh data
        $cache_kpis = \cache::make('local_advancedanalytics', 'analytics_kpis');
        $cache_kpis->purge();
        
        $cache_dept = \cache::make('local_advancedanalytics', 'dept_stats');
        $cache_dept->purge();
        
        mtrace('Advanced Analytics: Aggregation complete.');
    }

    private function aggregate_department_stats(array $timeframes): void {
        global $DB;
        foreach ($timeframes as $days) {
            $timestart = time() - ($days * DAYSECS);
            $DB->delete_records('local_adv_dept_stats', ['timeframe_days' => $days]);
            
            // Get departments and their active user counts
            $dept_users_sql = "
                SELECT COALESCE(NULLIF(u.department, ''), 'Unassigned') AS dept,
                       COUNT(u.id) AS total_users,
                       SUM(CASE WHEN u.lastaccess >= :ts THEN 1 ELSE 0 END) AS active_users
                FROM {user} u
                WHERE u.deleted = 0 AND u.confirmed = 1
                GROUP BY COALESCE(NULLIF(u.department, ''), 'Unassigned')
            ";
            $dept_user_rows = $DB->get_records_sql($dept_users_sql, ['ts' => $timestart]);
            
            // Get per-department average score from quiz attempts
            $dept_score_sql = "
                SELECT COALESCE(NULLIF(u.department, ''), 'Unassigned') AS dept,
                       AVG((qa.sumgrades / NULLIF(q.sumgrades, 0)) * 100) AS avg_score
                FROM {quiz_attempts} qa
                JOIN {quiz} q ON qa.quiz = q.id
                JOIN {user} u ON qa.userid = u.id
                WHERE qa.state = 'finished' AND qa.timefinish >= :ts AND q.sumgrades > 0
                GROUP BY COALESCE(NULLIF(u.department, ''), 'Unassigned')
            ";
            $dept_score_rows = $DB->get_records_sql($dept_score_sql, ['ts' => $timestart]);
            $scores_indexed  = [];
            foreach ($dept_score_rows as $r) { $scores_indexed[$r->dept] = round((float)$r->avg_score, 2); }
            
            // Get per-department average completion (completed / enrolled)
            $dept_comp_sql = "
                SELECT COALESCE(NULLIF(u.department, ''), 'Unassigned') AS dept,
                       COUNT(DISTINCT ue.id) AS total_enrolments,
                       COUNT(DISTINCT cc.id) AS total_completions
                FROM {user} u
                JOIN {user_enrolments} ue ON ue.userid = u.id AND ue.status = 0
                LEFT JOIN {course_completions} cc ON cc.userid = u.id AND cc.timecompleted >= :ts
                WHERE u.deleted = 0
                GROUP BY COALESCE(NULLIF(u.department, ''), 'Unassigned')
            ";
            $dept_comp_rows = $DB->get_records_sql($dept_comp_sql, ['ts' => $timestart]);
            $comps_indexed  = [];
            foreach ($dept_comp_rows as $r) {
                $pct = $r->total_enrolments > 0 ? round(($r->total_completions / $r->total_enrolments) * 100, 2) : 0;
                $comps_indexed[$r->dept] = $pct;
            }
            
            foreach ($dept_user_rows as $row) {
                $record = new \stdClass();
                $record->department     = $row->dept;
                $record->timeframe_days = $days;
                $record->total_users    = (int)$row->total_users;
                $record->active_users   = (int)$row->active_users;
                $record->avg_score      = $scores_indexed[$row->dept]  ?? 0.00;
                $record->avg_completion = $comps_indexed[$row->dept]   ?? 0.00;
                $record->compliance_rate = 0.00; // Updated by compliance sync
                $record->last_updated   = time();
                $DB->insert_record('local_adv_dept_stats', $record);
            }
            mtrace("  -> Dept stats aggregated for {$days}d timeframe.");
        }
    }

    private function aggregate_user_course_cache(): void {
        global $DB;
        $DB->delete_records('local_adv_summary_cache', []);
        
        $enrol_sql = "
            SELECT ue.userid, e.courseid
            FROM {user_enrolments} ue
            JOIN {enrol} e ON ue.enrolid = e.id
            JOIN {user} u ON ue.userid = u.id
            WHERE ue.status = 0 AND u.deleted = 0 AND u.confirmed = 1
            LIMIT 5000
        ";
        $enrollments = $DB->get_records_sql($enrol_sql);
        
        // Batch-fetch grades, progress, time, and quiz stats
        $user_ids   = array_unique(array_column((array)$enrollments, 'userid'));
        $course_ids = array_unique(array_column((array)$enrollments, 'courseid'));
        
        if (empty($user_ids) || empty($course_ids)) { mtrace("  -> No active enrollments."); return; }
        
        list($u_sql, $u_params) = $DB->get_in_or_equal($user_ids);
        list($c_sql, $c_params) = $DB->get_in_or_equal($course_ids);
        
        // All grades in one query
        $all_grades = [];
        $grade_rows = $DB->get_records_sql(
            "SELECT CONCAT(gg.userid,'_',gi.courseid) as k, gg.finalgrade, gi.grademax
             FROM {grade_items} gi JOIN {grade_grades} gg ON gg.itemid = gi.id
             WHERE gi.itemtype = 'course' AND gi.courseid $c_sql AND gg.userid $u_sql",
            array_merge($c_params, $u_params)
        );
        foreach ($grade_rows as $r) { $all_grades[$r->k] = $r; }
        
        // All progress in one query
        $all_progress = [];
        $prog_rows = $DB->get_records_sql(
            "SELECT CONCAT(cmc.userid,'_',cm.course) as k,
                    COUNT(cm.id) as total,
                    SUM(CASE WHEN cmc.completionstate IN (1,2) THEN 1 ELSE 0 END) as done
             FROM {course_modules} cm
             LEFT JOIN {course_modules_completion} cmc ON cmc.coursemoduleid = cm.id
             WHERE cm.completion > 0 AND cm.course $c_sql AND cmc.userid $u_sql
             GROUP BY cmc.userid, cm.course",
            array_merge($c_params, $u_params)
        );
        foreach ($prog_rows as $r) { $all_progress[$r->k] = $r; }
        
        // All time in one query
        $all_time = [];
        $time_rows = $DB->get_records_sql(
            "SELECT CONCAT(userid,'_',courseid) as k, timespent
             FROM {local_adv_time_spent} WHERE userid $u_sql AND courseid $c_sql",
            array_merge($u_params, $c_params)
        );
        foreach ($time_rows as $r) { $all_time[$r->k] = $r->timespent; }
        
        // All quiz stats in one query
        $all_quiz = [];
        $quiz_rows = $DB->get_records_sql(
            "SELECT CONCAT(qa.userid,'_',q.course) as k,
                    COUNT(qa.id) as attempts,
                    AVG(CASE WHEN qa.state='finished' AND q.sumgrades > 0
                        THEN (qa.sumgrades/q.sumgrades)*100 END) as avg_score
             FROM {quiz_attempts} qa JOIN {quiz} q ON qa.quiz = q.id
             WHERE qa.userid $u_sql AND q.course $c_sql
             GROUP BY qa.userid, q.course",
            array_merge($u_params, $c_params)
        );
        foreach ($quiz_rows as $r) { $all_quiz[$r->k] = $r; }
        
        // Build and insert cache rows
        $count = 0;
        foreach ($enrollments as $en) {
            $k = $en->userid . '_' . $en->courseid;
            $grade = $all_grades[$k] ?? null;
            $prog  = $all_progress[$k] ?? null;
            $quiz  = $all_quiz[$k] ?? null;
            
            $rec = new \stdClass();
            $rec->userid              = (int)$en->userid;
            $rec->courseid            = (int)$en->courseid;
            $rec->completion_pct      = ($prog && $prog->total > 0) ? round(($prog->done / $prog->total) * 100, 2) : 0.00;
            $rec->avg_score           = ($grade && $grade->grademax > 0) ? round(($grade->finalgrade / $grade->grademax) * 100, 2) : 0.00;
            $rec->total_time_seconds  = (int)($all_time[$k] ?? 0);
            $rec->quiz_attempts       = (int)($quiz ? $quiz->attempts : 0);
            $rec->quiz_avg_score      = $quiz ? round((float)$quiz->avg_score, 2) : 0.00;
            $rec->last_updated        = time();
            $DB->insert_record('local_adv_summary_cache', $rec);
            $count++;
        }
        mtrace("  -> User-course cache built for {$count} enrollments.");
    }

    private function sync_new_enrolments_to_compliance(): void {
        global $DB;
        $mandatory_courses = $DB->get_records('local_adv_mandatory_courses');
        if (empty($mandatory_courses)) return;
        
        $synced = 0;
        foreach ($mandatory_courses as $mc) {
            // Find enrolled users who don't yet have a compliance record
            $new_users_sql = "
                SELECT DISTINCT u.id
                FROM {user} u
                JOIN {user_enrolments} ue ON ue.userid = u.id
                JOIN {enrol} e ON ue.enrolid = e.id
                WHERE e.courseid = :cid AND ue.status = 0 AND u.deleted = 0
                  AND NOT EXISTS (
                    SELECT 1 FROM {local_adv_compliance} ac
                    WHERE ac.userid = u.id AND ac.courseid = :cid2
                  )
            ";
            $new_users = $DB->get_records_sql($new_users_sql, ['cid' => $mc->courseid, 'cid2' => $mc->courseid]);
            
            $due_date = time() + (30 * DAYSECS);
            foreach ($new_users as $u) {
                $comp = new \stdClass();
                $comp->userid           = $u->id;
                $comp->courseid         = $mc->courseid;
                $comp->required_by_date = $due_date;
                $comp->status           = 'pending';
                $comp->last_checked     = time();
                $DB->insert_record('local_adv_compliance', $comp);
                $synced++;
            }
        }
        if ($synced > 0) mtrace("  -> Compliance sync: added {$synced} new records.");
    }
}