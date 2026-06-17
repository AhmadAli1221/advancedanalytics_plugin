<?php
namespace local_advancedanalytics;

defined('MOODLE_INTERNAL') || die();

class insights_engine {

    public function run_all_rules(): void {
        mtrace('  -> Running AI Insight Rules...');
        $this->rule_inactive_users();
        $this->rule_suspicious_speed_completion();
        $this->rule_compliance_below_threshold();
        $this->rule_low_completion_courses();
        $this->rule_high_quiz_retake_rate();
        $this->rule_department_score_drop();
    }

    private function generate_insight(?int $userid, string $type, array $data, string $severity): void {
        global $DB;
        $now = time();
        $json_data = json_encode($data);

        $params = ['type' => $type];
        $usercheck = "userid IS NULL";
        if ($userid !== null) {
            $usercheck = "userid = :userid";
            $params['userid'] = $userid;
        }

        $sql = "SELECT id, insight_data FROM {local_adv_insights} 
                WHERE insight_type = :type AND $usercheck AND dismissed_at IS NULL";
        $existing = $DB->get_record_sql($sql, $params);

        if ($existing) {
            if ($existing->insight_data !== $json_data) {
                $existing->insight_data = $json_data;
                $DB->update_record('local_adv_insights', $existing);
            }
        } else {
            $record = new \stdClass();
            $record->userid = $userid;
            $record->insight_type = $type;
            $record->insight_data = $json_data;
            $record->severity = $severity;
            $record->generated_at = $now;
            $DB->insert_record('local_adv_insights', $record);
        }
    }

    public static function get_active_insights(?string $role = 'admin', ?string $department = null): array {
        global $DB;
        return $DB->get_records_select('local_adv_insights', 'dismissed_at IS NULL', [], 'severity ASC, generated_at DESC');
    }

    // --- RULE 1: Inactive Users ---
    private function rule_inactive_users(): void {
        global $DB;
        $two_weeks_ago = time() - (14 * DAYSECS);
        $sql = "SELECT id, firstname, lastname, lastaccess FROM {user} 
                WHERE lastaccess < ? AND lastaccess > 0 AND deleted = 0 AND confirmed = 1";
        $records = $DB->get_records_sql($sql, [$two_weeks_ago], 0, 50);
        foreach ($records as $u) {
            $days = round((time() - $u->lastaccess) / DAYSECS);
            $this->generate_insight($u->id, 'inactive_user', ['fullname' => $u->firstname . ' ' . $u->lastname, 'days' => $days], 'warning');
        }
    }
    public function rule_inactive_users_dry(): array {
        global $DB;
        $two_weeks_ago = time() - (14 * DAYSECS);
        $records = $DB->get_records_sql("SELECT id, firstname, lastname, lastaccess FROM {user} 
                                         WHERE lastaccess < ? AND lastaccess > 0 AND deleted = 0 AND confirmed = 1", [$two_weeks_ago], 0, 10);
        $results = [];
        foreach ($records as $u) {
            $days = round((time() - $u->lastaccess) / DAYSECS);
            $results[] = ['rule' => 'Inactive Users', 'severity' => 'warning', 'sample' => s($u->firstname . ' ' . $u->lastname) . " hasn't logged in for {$days} days."];
        }
        return $results;
    }

    // --- RULE 2: Suspicious Speed ---
    private function rule_suspicious_speed_completion(): void {
        global $DB;
        $yesterday = time() - DAYSECS;
        $sql = "SELECT userid, COUNT(id) as comps FROM {course_completions} WHERE timecompleted > ? GROUP BY userid HAVING COUNT(id) >= 3";
        $records = $DB->get_records_sql($sql, [$yesterday]);
        foreach ($records as $rec) {
            $u = $DB->get_record('user', ['id' => $rec->userid], 'id, firstname, lastname');
            if ($u) $this->generate_insight($u->id, 'suspicious_speed', ['fullname' => $u->firstname . ' ' . $u->lastname, 'count' => $rec->comps], 'warning');
        }
    }
    public function rule_suspicious_speed_completion_dry(): array {
        global $DB;
        $records = $DB->get_records_sql("SELECT userid, COUNT(id) as comps FROM {course_completions} WHERE timecompleted > ? GROUP BY userid HAVING COUNT(id) >= 3", [time() - DAYSECS], 0, 10);
        $results = [];
        foreach ($records as $rec) {
            $u = $DB->get_record('user', ['id' => $rec->userid], 'firstname, lastname');
            if ($u) $results[] = ['rule' => 'Suspicious Speed', 'severity' => 'warning', 'sample' => s($u->firstname . ' ' . $u->lastname) . " completed {$rec->comps} courses in < 24 hrs."];
        }
        return $results;
    }

    // --- RULE 3: Low Compliance ---
    private function rule_compliance_below_threshold(): void {
        global $DB;
        $res = $DB->get_record_sql("SELECT COUNT(id) as total, SUM(CASE WHEN status IN ('completed', 'pending') THEN 1 ELSE 0 END) as compliant FROM {local_adv_compliance}");
        if ($res && $res->total > 0) {
            $rate = round(($res->compliant / $res->total) * 100);
            if ($rate < 80) $this->generate_insight(null, 'low_compliance', ['overdue' => $res->total - $res->compliant, 'rate' => $rate], 'critical');
        }
    }
    public function rule_compliance_below_threshold_dry(): array {
        global $DB;
        $res = $DB->get_record_sql("SELECT COUNT(id) as total, SUM(CASE WHEN status IN ('completed', 'pending') THEN 1 ELSE 0 END) as compliant FROM {local_adv_compliance}");
        $results = [];
        if ($res && $res->total > 0) {
            $rate = round(($res->compliant / $res->total) * 100);
            if ($rate < 80) $results[] = ['rule' => 'Low Compliance', 'severity' => 'critical', 'sample' => "Global compliance dropped to {$rate}%."];
        }
        return $results;
    }

    // --- RULE 4: Low Completion Courses ---
    private function rule_low_completion_courses(): void {
        global $DB;
        $cutoff = time() - (30 * DAYSECS);
        $sql = "SELECT c.id, c.fullname, COUNT(ue.id) AS enrolled, SUM(CASE WHEN cc.timecompleted IS NOT NULL THEN 1 ELSE 0 END) AS completed
                FROM {course} c JOIN {enrol} e ON e.courseid = c.id JOIN {user_enrolments} ue ON ue.enrolid = e.id
                LEFT JOIN {course_completions} cc ON cc.course = c.id AND cc.userid = ue.userid
                WHERE c.id > 1 AND c.enablecompletion = 1 AND ue.status = 0 AND c.timecreated < :cutoff
                GROUP BY c.id, c.fullname HAVING COUNT(ue.id) >= 5";
        $courses = $DB->get_records_sql($sql, ['cutoff' => $cutoff]);
        foreach ($courses as $c) {
            $pct = $c->enrolled > 0 ? round(($c->completed / $c->enrolled) * 100) : 0;
            if ($pct < 25) $this->generate_insight(null, 'low_completion_course_' . $c->id, ['coursename' => $c->fullname, 'pct' => $pct, 'enrolled' => $c->enrolled], 'warning');
        }
    }
    public function rule_low_completion_courses_dry(): array {
        global $DB;
        $sql = "SELECT c.id, c.fullname, COUNT(ue.id) AS enrolled, SUM(CASE WHEN cc.timecompleted IS NOT NULL THEN 1 ELSE 0 END) AS completed
                FROM {course} c JOIN {enrol} e ON e.courseid = c.id JOIN {user_enrolments} ue ON ue.enrolid = e.id
                LEFT JOIN {course_completions} cc ON cc.course = c.id AND cc.userid = ue.userid
                WHERE c.id > 1 AND c.enablecompletion = 1 AND ue.status = 0 AND c.timecreated < :cutoff
                GROUP BY c.id, c.fullname HAVING COUNT(ue.id) >= 5";
        $courses = $DB->get_records_sql($sql, ['cutoff' => time() - (30 * DAYSECS)], 0, 10);
        $results = [];
        foreach ($courses as $c) {
            $pct = $c->enrolled > 0 ? round(($c->completed / $c->enrolled) * 100) : 0;
            if ($pct < 25) $results[] = ['rule' => 'Low Completion', 'severity' => 'warning', 'sample' => "Course ".s($c->fullname)." has only {$pct}% completion."];
        }
        return $results;
    }

    // --- RULE 5: High Quiz Retakes ---
    private function rule_high_quiz_retake_rate(): void {
        global $DB;
        $sql = "SELECT q.id, q.name, AVG(max_attempts.max_att) AS avg_retakes FROM {quiz} q
                JOIN (SELECT quiz, userid, MAX(attempt) AS max_att FROM {quiz_attempts} GROUP BY quiz, userid) max_attempts ON max_attempts.quiz = q.id
                GROUP BY q.id, q.name HAVING AVG(max_attempts.max_att) >= 2.5 LIMIT 10";
        $quizzes = $DB->get_records_sql($sql);
        foreach ($quizzes as $quiz) {
            $this->generate_insight(null, 'high_retake_quiz_' . $quiz->id, ['quizname' => $quiz->name, 'avg_retakes' => round((float)$quiz->avg_retakes, 1)], 'info');
        }
    }
    public function rule_high_quiz_retake_rate_dry(): array {
        global $DB;
        $sql = "SELECT q.id, q.name, AVG(max_attempts.max_att) AS avg_retakes FROM {quiz} q
                JOIN (SELECT quiz, userid, MAX(attempt) AS max_att FROM {quiz_attempts} GROUP BY quiz, userid) max_attempts ON max_attempts.quiz = q.id
                GROUP BY q.id, q.name HAVING AVG(max_attempts.max_att) >= 2.5 LIMIT 10";
        $quizzes = $DB->get_records_sql($sql);
        $results = [];
        foreach ($quizzes as $quiz) {
            $results[] = ['rule' => 'High Retakes', 'severity' => 'info', 'sample' => "Quiz ".s($quiz->name)." averages ".round((float)$quiz->avg_retakes, 1)." attempts."];
        }
        return $results;
    }

    // --- RULE 6: Department Score Drop ---
    private function rule_department_score_drop(): void {
        global $DB;
        $now = time(); $this_wk_start = $now - (7 * DAYSECS); $last_wk_start = $now - (14 * DAYSECS); $last_wk_end = $this_wk_start;
        $sql = "SELECT COALESCE(NULLIF(u.department, ''), 'Unassigned') AS dept,
                       AVG(CASE WHEN qa.timefinish >= :tw AND q.sumgrades > 0 THEN (qa.sumgrades / q.sumgrades) * 100 END) AS this_week,
                       AVG(CASE WHEN qa.timefinish >= :lws AND qa.timefinish < :lwe AND q.sumgrades > 0 THEN (qa.sumgrades / q.sumgrades) * 100 END) AS last_week
                FROM {quiz_attempts} qa JOIN {quiz} q ON qa.quiz = q.id JOIN {user} u ON qa.userid = u.id
                WHERE qa.state = 'finished' AND qa.timefinish >= :lws2 GROUP BY COALESCE(NULLIF(u.department, ''), 'Unassigned')";
        $rows = $DB->get_records_sql($sql, ['tw' => $this_wk_start, 'lws' => $last_wk_start, 'lwe' => $last_wk_end, 'lws2' => $last_wk_start]);
        foreach ($rows as $row) {
            if ($row->this_week !== null && $row->last_week !== null && $row->last_week > 0) {
                $drop = (float)$row->last_week - (float)$row->this_week;
                if ($drop >= 10) $this->generate_insight(null, 'score_drop_' . md5($row->dept), ['dept' => $row->dept, 'drop' => round($drop, 1), 'this_week' => round((float)$row->this_week, 1)], 'critical');
            }
        }
    }
    public function rule_department_score_drop_dry(): array {
        global $DB;
        $now = time(); $this_wk_start = $now - (7 * DAYSECS); $last_wk_start = $now - (14 * DAYSECS); $last_wk_end = $this_wk_start;
        $sql = "SELECT COALESCE(NULLIF(u.department, ''), 'Unassigned') AS dept,
                       AVG(CASE WHEN qa.timefinish >= :tw AND q.sumgrades > 0 THEN (qa.sumgrades / q.sumgrades) * 100 END) AS this_week,
                       AVG(CASE WHEN qa.timefinish >= :lws AND qa.timefinish < :lwe AND q.sumgrades > 0 THEN (qa.sumgrades / q.sumgrades) * 100 END) AS last_week
                FROM {quiz_attempts} qa JOIN {quiz} q ON qa.quiz = q.id JOIN {user} u ON qa.userid = u.id
                WHERE qa.state = 'finished' AND qa.timefinish >= :lws2 GROUP BY COALESCE(NULLIF(u.department, ''), 'Unassigned')";
        $rows = $DB->get_records_sql($sql, ['tw' => $this_wk_start, 'lws' => $last_wk_start, 'lwe' => $last_wk_end, 'lws2' => $last_wk_start], 0, 10);
        $results = [];
        foreach ($rows as $row) {
            if ($row->this_week !== null && $row->last_week !== null && $row->last_week > 0) {
                $drop = (float)$row->last_week - (float)$row->this_week;
                if ($drop >= 10) $results[] = ['rule' => 'Score Drop', 'severity' => 'critical', 'sample' => "Dept {$row->dept} dropped ".round($drop, 1)."% this week."];
            }
        }
        return $results;
    }
}