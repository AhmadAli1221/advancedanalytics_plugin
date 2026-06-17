<?php
namespace local_advancedanalytics;

defined('MOODLE_INTERNAL') || die();

class automation_engine {
    
    /**
     * Loops through all schedules, checks if they are due, and dispatches emails.
     * @param bool $force_all If true, ignores timers and sends everything immediately (for testing).
     * @return int The total number of successful emails sent.
     */
    public static function dispatch_due_reports(bool $force_all = false): int {
        global $DB, $SITE;

        $schedules = $DB->get_records('local_adv_schedules');
        $now = time();
        $sent_count = 0;

        if (empty($schedules)) {
            return 0;
        }

        $admin_user = get_admin(); // The email will appear to come from the primary site admin
        $syscontext = \context_system::instance();

        foreach ($schedules as $sched) {
            $is_due = $force_all;
            $lastrun = (int)$sched->lastrun;

            // Timer logic (skipped if $force_all is triggered via the UI test button)
            if (!$force_all) {
                if ($sched->frequency === 'daily' && ($now - $lastrun >= DAYSECS)) $is_due = true;
                if ($sched->frequency === 'weekly' && ($now - $lastrun >= WEEKSECS)) $is_due = true;
                if ($sched->frequency === 'monthly' && ($now - $lastrun >= 30 * DAYSECS)) $is_due = true;
            }

            if (!$is_due && $lastrun > 0) continue;

            // Fetch eligible users
            $sql = "SELECT u.* FROM {user} u WHERE u.deleted = 0 AND u.suspended = 0 AND u.email != ''";
            $params = [];
            if (!empty($sched->department)) {
                $sql .= " AND u.department = ?";
                $params[] = $sched->department;
            }
            $users = $DB->get_records_sql($sql, $params);

            foreach ($users as $u) {
                $should_send = false;
                
                // Moodle capability checks to strictly match the requested audience
                if ($sched->audience === 'admin' && (is_siteadmin($u) || has_capability('local/advancedanalytics:viewall', $syscontext, $u))) {
                    $should_send = true;
                } elseif ($sched->audience === 'manager' && has_capability('local/advancedanalytics:viewdepartment', $syscontext, $u)) {
                    $should_send = true;
                } elseif ($sched->audience === 'learner') {
                    $should_send = true; // Learners are the baseline
                }

                if ($should_send) {
                    try {
                        $dept = ($sched->audience === 'admin' || $sched->audience === 'learner') ? null : $u->department;
                        
                        // Generate the exact same HTML the PDF uses
                        $html_report = \local_advancedanalytics\report_builder::generate_comprehensive_report($u->id, $sched->audience, $dept);

                        $subject = $SITE->fullname . ' - ' . s($sched->name);
                        $text_fallback = "Your automated analytics report is ready. Please view this email in a modern email client that supports HTML.";

                        // Trigger Moodle's native core mailer
                        $result = email_to_user($u, $admin_user, $subject, $text_fallback, $html_report);

                        // Log the receipt
                        $log = new \stdClass();
                        $log->scheduleid = $sched->id;
                        $log->recipientid = $u->id;
                        $log->subject = $subject;
                        $log->status = $result ? 'sent' : 'failed';
                        $log->errormessage = $result ? '' : 'Moodle core mailer (email_to_user) rejected the dispatch.';
                        $log->timecreated = $now;
                        $DB->insert_record('local_adv_email_logs', $log);

                        if ($result) {
                            $sent_count++;
                        }

                    } catch (\Exception $e) {
                        $log = new \stdClass();
                        $log->scheduleid = $sched->id;
                        $log->recipientid = $u->id;
                        $log->subject = $SITE->fullname . ' - ' . s($sched->name);
                        $log->status = 'failed';
                        $log->errormessage = substr($e->getMessage(), 0, 250);
                        $log->timecreated = $now;
                        $DB->insert_record('local_adv_email_logs', $log);
                    }
                }
            }

            // Lock the timer so it doesn't send again until the next cycle
            $sched->lastrun = $now;
            $DB->update_record('local_adv_schedules', $sched);
        }

        return $sent_count;
    }
}