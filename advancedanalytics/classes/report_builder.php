<?php
namespace local_advancedanalytics;

defined('MOODLE_INTERNAL') || die();

class report_builder {
    
    public static function generate_comprehensive_report(int $userid, string $role, ?string $department): string {
        global $DB, $SITE;

        $service = new \local_advancedanalytics\analytics_service($userid, $role, $department, 30);
        $kpis = $service->get_kpis();
        
        $comp_engine = new \local_advancedanalytics\compliance_engine($userid, $role, $department);
        $comp_summary = $comp_engine->get_summary_stats();
        $comp_records = $comp_engine->get_filtered_granular_compliance(0, 'all', '');

        if ($role === 'manager') {
            $scope_title = "Department: " . s($department);
        } elseif ($role === 'learner') {
            $scope_title = "Personal Analytics Portfolio";
        } else {
            $scope_title = "Global Platform Analytics";
        }
        
        $date_str = date('F j, Y, g:i a');

        // Core CSS: Added Page-Break protections and Pure CSS Charting
        $css = "
            <style>
                body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; color: #333; line-height: 1.6; }
                .report-wrapper { padding: 20px; max-width: 900px; margin: 0 auto; }
                .cover-page { text-align: center; margin-top: 150px; margin-bottom: 200px; }
                .cover-title { font-size: 38px; color: #2c3e50; font-weight: bold; margin-bottom: 10px; }
                .cover-subtitle { font-size: 22px; color: #7f8c8d; }
                
                /* ANTI-BLEED CSS */
                .page-break { page-break-before: always; clear: both; }
                table { page-break-inside: auto; width: 100%; border-collapse: collapse; margin-top: 15px; font-size: 13px; }
                tr { page-break-inside: avoid; page-break-after: auto; }
                thead { display: table-header-group; }
                .avoid-break { page-break-inside: avoid; }
                
                .section-title { color: #2980b9; border-bottom: 2px solid #ecf0f1; padding-bottom: 5px; margin-top: 30px; font-size: 24px; margin-bottom: 20px;}
                .kpi-container { display: table; width: 100%; margin-top: 20px; table-layout: fixed; border-spacing: 10px; page-break-inside: avoid;}
                .kpi-box { display: table-cell; text-align: center; padding: 20px 10px; background: #f8f9fa; border: 1px solid #e9ecef; border-radius: 8px; }
                .kpi-value { font-size: 32px; font-weight: bold; color: #2c3e50; }
                .kpi-label { font-size: 13px; color: #7f8c8d; text-transform: uppercase; letter-spacing: 1px; margin-top: 5px;}
                
                th { background-color: #2c3e50; color: white; text-align: left; padding: 12px; }
                td { padding: 12px; border-bottom: 1px solid #ecf0f1; vertical-align: middle; }
                tr:nth-child(even) td { background-color: #fcfcfc; }
                .badge { padding: 5px 10px; border-radius: 12px; font-size: 11px; font-weight: bold; color: white; display: inline-block; text-align: center;}
                
                .bg-success { background-color: #27ae60; }
                .bg-info { background-color: #3498db; }
                .bg-warning { background-color: #f1c40f; color: #333; }
                .bg-danger { background-color: #c0392b; }
                .bg-secondary { background-color: #95a5a6; }
                
                .insight-card { border-left: 4px solid #3498db; background: #fdfdfd; padding: 15px; margin-bottom: 15px; border-radius: 0 4px 4px 0; border: 1px solid #eee; page-break-inside: avoid;}
                .insight-critical { border-left-color: #c0392b; background: #fffaf9;}
                .insight-warning { border-left-color: #f1c40f; background: #fffdf5;}
                
                /* PURE CSS CHART STYLES */
                .css-chart-wrapper { background: #fdfdfd; border: 1px solid #e9ecef; border-radius: 8px; padding: 20px; margin-top: 20px; page-break-inside: avoid;}
                .css-chart-row { display: table; width: 100%; margin-bottom: 12px; }
                .css-chart-label { display: table-cell; width: 25%; font-weight: bold; font-size: 13px; vertical-align: middle; color: #34495e; padding-right: 10px;}
                .css-chart-bar-container { display: table-cell; width: 65%; vertical-align: middle; }
                .css-chart-value { display: table-cell; width: 10%; text-align: right; font-size: 13px; font-weight: bold; vertical-align: middle; color: #2c3e50;}
                .progress-bg { background-color: #ecf0f1; border-radius: 6px; height: 16px; width: 100%; overflow: hidden; }
                .progress-bar { height: 100%; border-radius: 6px;}
            </style>
        ";

        $html = $css . '<div class="report-wrapper">';

        // ==========================================
        // PAGE 1: COVER & EXECUTIVE SUMMARY
        // ==========================================
        $html .= '<div class="cover-page">';
        $html .= '<div class="cover-title">Advanced Analytics Report</div>';
        $html .= '<div class="cover-subtitle">' . s($SITE->fullname) . '</div>';
        $html .= '<p style="margin-top: 40px; font-size: 18px; color: #34495e;"><strong>Scope:</strong> ' . $scope_title . '<br><strong>Generated:</strong> ' . $date_str . '</p>';
        $html .= '</div>';

        $html .= '<div class="page-break"></div>';
        $html .= '<h2 class="section-title">Performance Overview (Last 30 Days)</h2>';
        
        $html .= '<div class="kpi-container">';
        if ($role === 'learner') {
            $html .= '<div class="kpi-box"><div class="kpi-value text-info">'.($kpis['active_courses'] ?? 0).'</div><div class="kpi-label">Active Courses</div></div>';
            $html .= '<div class="kpi-box"><div class="kpi-value text-success">'.($kpis['completed_courses'] ?? 0).'</div><div class="kpi-label">Completed Courses</div></div>';
            $html .= '<div class="kpi-box"><div class="kpi-value text-primary">'.($kpis['avg_score'] ?? 0).'%</div><div class="kpi-label">Avg Grade</div></div>';
        } else {
            $html .= '<div class="kpi-box"><div class="kpi-value text-info">'.($kpis['total_users'] ?? 0).'</div><div class="kpi-label">Total Users</div></div>';
            $html .= '<div class="kpi-box"><div class="kpi-value text-primary">'.($kpis['active_users'] ?? 0).'</div><div class="kpi-label">Active Users</div></div>';
            $html .= '<div class="kpi-box"><div class="kpi-value text-success">'.($kpis['total_completions'] ?? 0).'</div><div class="kpi-label">Completions</div></div>';
        }
        $html .= '</div>';

        $comp_rate = $comp_summary['total'] > 0 ? round(($comp_summary['compliant'] / $comp_summary['total']) * 100) : 0;
        $html .= '<div class="kpi-container">';
        $html .= '<div class="kpi-box" style="border-top: 4px solid #27ae60;"><div class="kpi-value text-success">'.$comp_rate.'%</div><div class="kpi-label">Compliance Rate</div></div>';
        $html .= '<div class="kpi-box" style="border-top: 4px solid #f1c40f;"><div class="kpi-value text-warning">'.($comp_summary['due_soon'] ?? 0).'</div><div class="kpi-label">Due Soon</div></div>';
        $html .= '<div class="kpi-box" style="border-top: 4px solid #c0392b;"><div class="kpi-value text-danger">'.($comp_summary['overdue'] ?? 0).'</div><div class="kpi-label">Overdue</div></div>';
        $html .= '</div>';

        // ==========================================
        // PAGE 2: ADMIN/MANAGER SPECIFIC DATA
        // ==========================================
        if ($role !== 'learner') {
            
            // 2A. Insights & Warnings
            $html .= '<div class="page-break"></div>';
            $html .= '<h2 class="section-title">Platform Insights & Warnings</h2>';
            
            $insights = \local_advancedanalytics\insights_engine::get_active_insights();
            if (empty($insights)) {
                $html .= '<p>✅ No active insights or warnings at this time. All systems nominal.</p>';
            } else {
                foreach ($insights as $insight) {
                    $data = json_decode($insight->insight_data);
                    $cls = 'insight-card';
                    if ($insight->severity === 'critical') $cls .= ' insight-critical';
                    elseif ($insight->severity === 'warning') $cls .= ' insight-warning';

                    $text = "System insight generated.";
                    if ($insight->insight_type === 'inactive_user') $text = "<strong>" . s($data->fullname) . "</strong> hasn't logged in for " . $data->days . " days.";
                    elseif ($insight->insight_type === 'suspicious_speed') $text = "<strong>" . s($data->fullname) . "</strong> completed " . $data->count . " courses suspiciously fast.";
                    elseif ($insight->insight_type === 'low_compliance') $text = "<strong>" . $data->overdue . " users</strong> are overdue. Global rate dropped to <strong>" . $data->rate . "%</strong>.";
                    elseif (strpos($insight->insight_type, 'low_completion_course') === 0) $text = "Course <strong>" . s($data->coursename) . "</strong> has low completion ({$data->pct}%).";
                    elseif (strpos($insight->insight_type, 'high_retake_quiz') === 0) $text = "Quiz <strong>" . s($data->quizname) . "</strong> averages {$data->avg_retakes} retakes per student.";
                    elseif (strpos($insight->insight_type, 'score_drop') === 0) $text = "Department <strong>" . s($data->dept) . "</strong> quiz average dropped {$data->drop}% this week.";

                    $html .= '<div class="'.$cls.'">';
                    $html .= '<div style="font-size: 11px; text-transform: uppercase; color: #7f8c8d; margin-bottom: 4px;">' . ucfirst($insight->severity) . ' Alert</div>';
                    $html .= '<div>' . $text . '</div>';
                    $html .= '</div>';
                }
            }

            // 2B. Team Member Details (Calculate Risk Distribution Chart Data)
            $html .= '<div class="page-break"></div>';
            $html .= '<h2 class="section-title">Team Risk Analysis</h2>';
            
            $team_sql = "
                SELECT u.id, u.firstname, u.lastname, u.email, u.lastaccess,
                       (SELECT COUNT(ue.id) FROM {user_enrolments} ue WHERE ue.userid = u.id AND ue.status = 0) AS enrolled,
                       (SELECT COUNT(cc.id) FROM {course_completions} cc WHERE cc.userid = u.id) AS completed,
                       (SELECT COALESCE(AVG((qa.sumgrades / q.sumgrades) * 100), 0) 
                        FROM {quiz_attempts} qa JOIN {quiz} q ON qa.quiz = q.id 
                        WHERE qa.userid = u.id AND qa.state = 'finished' AND q.sumgrades > 0) AS avg_score,
                       (SELECT COALESCE(SUM(ts.timespent), 0) FROM {local_adv_time_spent} ts WHERE ts.userid = u.id) AS total_seconds
                FROM {user} u
                WHERE u.deleted = 0 AND u.confirmed = 1
            ";
            $params = [];
            if ($role === 'manager' && $department) {
                $team_sql .= " AND u.department = ?";
                $params[] = $department;
            }
            $team_sql .= " ORDER BY u.firstname ASC LIMIT 150"; 
            
            $team_members = $DB->get_records_sql($team_sql, $params);
            
            if (empty($team_members)) {
                $html .= '<p>No team members found for this scope.</p>';
            } else {
                
                // Pre-calculate risk metrics for the Chart and buffer table rows
                $risk_counts = ['green' => 0, 'yellow' => 0, 'red' => 0];
                $table_rows_html = '';
                
                foreach ($team_members as $m) {
                    $days_inactive = $m->lastaccess ? floor((time() - $m->lastaccess) / DAYSECS) : 9999;
                    $score = round((float)$m->avg_score, 1);
                    
                    if ($days_inactive > 21 || ($score > 0 && $score < 40)) {
                        $risk_counts['red']++;
                        $risk_badge = '<span class="badge bg-danger">At Risk</span>';
                    } elseif ($days_inactive > 7 || ($score >= 40 && $score < 60)) {
                        $risk_counts['yellow']++;
                        $risk_badge = '<span class="badge bg-warning">Needs Attention</span>';
                    } else {
                        $risk_counts['green']++;
                        $risk_badge = '<span class="badge bg-success">On Track</span>';
                    }
                    
                    $last_active = $m->lastaccess > 0 ? $days_inactive . ' days ago' : 'Never';
                    $time_str = \local_advancedanalytics\ui_helper::format_time_readable((int)$m->total_seconds);

                    $table_rows_html .= '<tr>';
                    $table_rows_html .= '<td><strong>' . s($m->firstname . ' ' . $m->lastname) . '</strong><br><span style="font-size:11px;color:#7f8c8d;">' . s($m->email) . '</span></td>';
                    $table_rows_html .= '<td>' . $last_active . '</td>';
                    $table_rows_html .= '<td>' . $m->enrolled . '</td>';
                    $table_rows_html .= '<td>' . $m->completed . '</td>';
                    $table_rows_html .= '<td>' . ($score > 0 ? $score . '%' : 'N/A') . '</td>';
                    $table_rows_html .= '<td>' . $time_str . '</td>';
                    $table_rows_html .= '<td>' . $risk_badge . '</td>';
                    $table_rows_html .= '</tr>';
                }
                
                // Render Risk Distribution Chart
                $total_assessed = array_sum($risk_counts);
                if ($total_assessed > 0) {
                    $pct_g = round(($risk_counts['green'] / $total_assessed) * 100);
                    $pct_y = round(($risk_counts['yellow'] / $total_assessed) * 100);
                    $pct_r = round(($risk_counts['red'] / $total_assessed) * 100);
                    
                    $html .= '<div class="css-chart-wrapper">';
                    $html .= '<h4 style="margin-top:0; color:#2c3e50;">Team Health Distribution</h4>';
                    
                    $html .= '<div class="css-chart-row">';
                    $html .= '<div class="css-chart-label">On Track</div>';
                    $html .= '<div class="css-chart-bar-container"><div class="progress-bg"><div class="progress-bar bg-success" style="width: '.$pct_g.'%;"></div></div></div>';
                    $html .= '<div class="css-chart-value">'.$risk_counts['green'].' ('.$pct_g.'%)</div>';
                    $html .= '</div>';
                    
                    $html .= '<div class="css-chart-row">';
                    $html .= '<div class="css-chart-label">Needs Attention</div>';
                    $html .= '<div class="css-chart-bar-container"><div class="progress-bg"><div class="progress-bar bg-warning" style="width: '.$pct_y.'%;"></div></div></div>';
                    $html .= '<div class="css-chart-value">'.$risk_counts['yellow'].' ('.$pct_y.'%)</div>';
                    $html .= '</div>';
                    
                    $html .= '<div class="css-chart-row">';
                    $html .= '<div class="css-chart-label">At Risk</div>';
                    $html .= '<div class="css-chart-bar-container"><div class="progress-bg"><div class="progress-bar bg-danger" style="width: '.$pct_r.'%;"></div></div></div>';
                    $html .= '<div class="css-chart-value">'.$risk_counts['red'].' ('.$pct_r.'%)</div>';
                    $html .= '</div>';
                    
                    $html .= '</div>'; // End Chart
                }

                // Render Table
                $html .= '<h4 style="margin-top:30px; color:#2c3e50;">Detailed Roster</h4>';
                $html .= '<table><thead><tr><th>Name</th><th>Last Active</th><th>Enrolled</th><th>Completed</th><th>Avg Score</th><th>Time Spent</th><th>Risk</th></tr></thead><tbody>';
                $html .= $table_rows_html;
                $html .= '</tbody></table>';
            }
        }

        // ==========================================
        // PAGE 2: LEARNER SPECIFIC DATA
        // ==========================================
        if ($role === 'learner') {
            
            // 2A. Course Progress
            $html .= '<div class="page-break"></div>';
            $html .= '<h2 class="section-title">My Active Course Progress</h2>';
            
            $courses_sql = "
                SELECT c.id, c.fullname,
                       COALESCE((gg.finalgrade / NULLIF(gi.grademax, 0)) * 100, -1) AS grade_pct,
                       COALESCE(ts.timespent, 0) AS timespent,
                       cc.timecompleted
                FROM {user_enrolments} ue
                JOIN {enrol} e ON ue.enrolid = e.id
                JOIN {course} c ON e.courseid = c.id
                LEFT JOIN {grade_items} gi ON gi.courseid = c.id AND gi.itemtype = 'course'
                LEFT JOIN {grade_grades} gg ON gg.itemid = gi.id AND gg.userid = ue.userid
                LEFT JOIN {course_completions} cc ON cc.course = c.id AND cc.userid = ue.userid
                LEFT JOIN {local_adv_time_spent} ts ON ts.courseid = c.id AND ts.userid = ue.userid
                WHERE ue.userid = ? AND ue.status = 0
                ORDER BY ue.timecreated DESC
            ";
            $my_courses = $DB->get_records_sql($courses_sql, [$userid]);
            
            if (empty($my_courses)) {
                $html .= '<p>You are not currently enrolled in any courses.</p>';
            } else {
                
                // Pure CSS Chart for Course Grades
                $html .= '<div class="css-chart-wrapper">';
                $html .= '<h4 style="margin-top:0; color:#2c3e50;">Grade Distribution</h4>';
                $has_grades = false;
                foreach ($my_courses as $mc) {
                    if ($mc->grade_pct >= 0) {
                        $has_grades = true;
                        $prog_val = round($mc->grade_pct);
                        $bar_color = $prog_val >= 50 ? 'bg-success' : 'bg-danger';
                        
                        $html .= '<div class="css-chart-row">';
                        $html .= '<div class="css-chart-label" style="width: 35%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">' . s($mc->fullname) . '</div>';
                        $html .= '<div class="css-chart-bar-container" style="width: 55%;"><div class="progress-bg"><div class="progress-bar '.$bar_color.'" style="width: '.$prog_val.'%;"></div></div></div>';
                        $html .= '<div class="css-chart-value">'.$prog_val.'%</div>';
                        $html .= '</div>';
                    }
                }
                if (!$has_grades) {
                    $html .= '<p style="font-size: 13px; color: #7f8c8d; margin: 0;">No graded courses available yet.</p>';
                }
                $html .= '</div>'; // End Chart

                $html .= '<h4 style="margin-top:30px; color:#2c3e50;">Enrollment Details</h4>';
                $html .= '<table><thead><tr><th style="width: 40%;">Course</th><th>Status</th><th>Grade</th><th>Time Invested</th></tr></thead><tbody>';
                foreach ($my_courses as $mc) {
                    $grade_str = $mc->grade_pct >= 0 ? round($mc->grade_pct, 1) . '%' : 'Ungraded';
                    $status = $mc->timecompleted ? '<span class="badge bg-success">Completed</span>' : '<span class="badge bg-info">In Progress</span>';
                    $time_str = \local_advancedanalytics\ui_helper::format_time_readable((int)$mc->timespent);

                    $html .= '<tr>';
                    $html .= '<td><strong>' . s($mc->fullname) . '</strong></td>';
                    $html .= '<td>' . $status . '</td>';
                    $html .= '<td><strong>' . $grade_str . '</strong></td>';
                    $html .= '<td>' . $time_str . '</td>';
                    $html .= '</tr>';
                }
                $html .= '</tbody></table>';
            }

            // 2B. Quiz History
            $html .= '<h2 class="section-title avoid-break" style="margin-top:40px;">Recent Quiz Activity</h2>';
            $quiz_sql = "
                SELECT qa.id, q.name as quizname, c.fullname as coursename,
                       qa.state, qa.sumgrades, q.sumgrades as maxgrade, qa.timefinish, qa.attempt
                FROM {quiz_attempts} qa
                JOIN {quiz} q ON qa.quiz = q.id
                JOIN {course} c ON q.course = c.id
                WHERE qa.userid = ?
                ORDER BY qa.timemodified DESC LIMIT 15
            ";
            $recent_quiz = $DB->get_records_sql($quiz_sql, [$userid]);
            if (empty($recent_quiz)) {
                $html .= '<p>No recent quiz attempts found.</p>';
            } else {
                $html .= '<table><thead><tr><th>Quiz</th><th>Course</th><th>Attempt</th><th>Score</th><th>Status</th><th>Date</th></tr></thead><tbody>';
                foreach ($recent_quiz as $qa) {
                    $score = ($qa->state === 'finished' && $qa->maxgrade > 0) ? round(($qa->sumgrades / $qa->maxgrade) * 100, 1) . '%' : 'N/A';
                    $status_cls = $qa->state === 'finished' ? 'bg-success' : 'bg-secondary';
                    $date = $qa->timefinish ? userdate($qa->timefinish, '%Y-%m-%d') : '—';
                    
                    $html .= '<tr>';
                    $html .= '<td><strong>' . s($qa->quizname) . '</strong></td>';
                    $html .= '<td><span style="font-size:11px;color:#7f8c8d;">' . s($qa->coursename) . '</span></td>';
                    $html .= '<td>#' . $qa->attempt . '</td>';
                    $html .= '<td><strong>' . $score . '</strong></td>';
                    $html .= '<td><span class="badge ' . $status_cls . '">' . ucfirst($qa->state) . '</span></td>';
                    $html .= '<td>' . $date . '</td>';
                    $html .= '</tr>';
                }
                $html .= '</tbody></table>';
            }
        }

        // ==========================================
        // FINAL PAGE: COMPLIANCE LOG (All Roles)
        // ==========================================
        $html .= '<div class="page-break"></div>';
        $html .= '<h2 class="section-title">Mandatory Training Register</h2>';
        
        if (empty($comp_records)) {
            $html .= '<p>No mandatory training assignments found for this scope.</p>';
        } else {
            $html .= '<table><thead><tr><th>Learner</th><th>Course</th><th>Due Date</th><th>Progress</th><th>Status</th></tr></thead><tbody>';
            foreach ($comp_records as $rec) {
                $due = $rec->required_by_date ? userdate($rec->required_by_date, '%Y-%m-%d') : 'N/A';
                
                if ($rec->live_status === 'completed' || $rec->live_status === 'pending') $badge = '<span class="badge bg-success">On Track</span>';
                elseif ($rec->live_status === 'overdue') $badge = '<span class="badge bg-danger">Overdue</span>';
                else $badge = '<span class="badge bg-warning">Due Soon</span>';

                $prog_val = round($rec->progress_pct);
                $prog_bar = '<div class="progress-bg" style="margin-top: 5px; height: 8px;"><div class="progress-bar bg-info" style="width: '.$prog_val.'%;"></div></div>';

                $html .= '<tr>';
                $html .= '<td><strong>' . s($rec->firstname . ' ' . $rec->lastname) . '</strong><br><span style="font-size:11px;color:#7f8c8d;">' . s($rec->email) . '</span></td>';
                $html .= '<td>' . s($rec->coursename) . '</td>';
                $html .= '<td>' . $due . '</td>';
                $html .= '<td>' . $rec->progress_pct . '%' . $prog_bar . '</td>';
                $html .= '<td>' . $badge . '</td>';
                $html .= '</tr>';
            }
            $html .= '</tbody></table>';
        }

        $html .= '</div>'; 
        return $html;
    }
}