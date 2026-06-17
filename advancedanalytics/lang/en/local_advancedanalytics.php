<?php
// Plugin
$string['pluginname']                    = 'Advanced Analytics';
$string['pluginname_desc']               = 'Multi-role learning analytics platform for Moodle.';

// Capabilities
$string['advancedanalytics:viewall']         = 'View all analytics (global)';
$string['advancedanalytics:viewdepartment']  = 'View department analytics';
$string['advancedanalytics:viewown']         = 'View own analytics';

// Page titles
$string['page_executive']   = 'Executive Dashboard';
$string['page_department']  = 'Department Analytics';
$string['page_learner']     = 'My Learning Dashboard';
$string['page_compliance']  = 'Compliance Tracker';
$string['page_quiz']        = 'Quiz Performance';
$string['page_timespent']   = 'Time Spent';
$string['page_debug']       = 'Debug Control Room';
$string['page_profile']     = 'Learner Profile';

// Settings
$string['settings_rolesetup']           = 'Role Setup Guide';
$string['settings_rolesetup_desc']      = 'Before this plugin is usable, you must configure roles. See instructions below.';
$string['settings_ping_interval']       = 'Ping Interval (seconds)';
$string['settings_ping_interval_desc']  = 'How often the time tracker sends activity pings. Default: 10 seconds. Min: 5, Max: 60.';
$string['settings_max_idle']            = 'Idle Timeout (seconds)';
$string['settings_max_idle_desc']       = 'Seconds of inactivity before tracking pauses. Default: 300 (5 minutes).';
$string['settings_data_retention']      = 'Data Retention (days)';
$string['settings_debug_mode']          = 'Enable Debug Control Room';
$string['settings_debug_mode_desc']     = 'Makes /pages/debug.php accessible to admins and viewall users. Disable on production.';
$string['settings_live_queries']        = 'Force Live Queries (bypass cache)';
$string['settings_live_queries_desc']   = 'Disables caching. Use only for development/testing.';

// KPI tooltips
$string['tooltip_total_users']         = 'All confirmed, non-deleted user accounts on this site.';
$string['tooltip_active_users']        = 'Users who accessed the platform at least once in the selected time range.';
$string['tooltip_completion_rate']     = 'Percentage of course enrollments that have a completion timestamp set.';
$string['tooltip_avg_score']           = 'Mean grade across all finished quiz attempts in the selected period.';
$string['tooltip_compliance_rate']     = 'Percentage of mandatory course deadlines that have been met by enrolled users.';
$string['tooltip_time_spent']          = 'Accumulated active time (requires mouse/keyboard/scroll activity). Pauses after idle timeout.';

// Empty states
$string['nodata_for_range']            = 'No data available for the selected filters. Try extending the date range.';
$string['nodata_compliance']           = 'No compliance records found. Configure mandatory courses in Settings.';
$string['nodata_quiz']                 = 'No quiz activity found for the current scope and time range.';
$string['nodata_timespent']            = 'No time tracking data found. The tracker activates once you browse course pages.';
$string['nodata_insights']             = 'No insights generated yet. Analytics cron must run first.';
$string['cron_not_run']                = 'Analytics are still being calculated. Check back in a few minutes, or run the aggregation task now.';

// Department errors
$string['nodeptassigned']              = 'Your user profile does not have a department set. You need a department assignment to view team analytics.';
$string['viewmyprofile']               = 'Go to my profile';

// Compliance statuses
$string['status_compliant']            = 'Compliant';
$string['status_pending']              = 'Pending';
$string['status_due_soon']             = 'Due Soon';
$string['status_overdue']              = 'Overdue';
$string['status_expiring_soon']        = 'Expiring Soon';
$string['status_completed']            = 'Completed';

// Profile additions
$string['profile_courses']             = 'Course Progress';
$string['profile_quizzes']             = 'Quiz History';

// Scheduled task
$string['task_aggregate']              = 'Aggregate Analytics Data';

// Debug
$string['debug_disabled']              = 'The Debug Control Room is disabled. Enable it in Settings.';
$string['debug_section_health']        = 'Plugin Health';
$string['debug_section_simulator']     = 'Role Simulator';
$string['debug_section_database']      = 'Database Inspector';
$string['debug_section_actions']       = 'Quick Actions';
$string['debug_section_insights']      = 'Insight Tester';
$string['debug_section_guide']         = 'Component Guide';
$string['debug_flush_cache']           = 'Flush Plugin Caches';
$string['debug_run_cron']              = 'Run Aggregation Now';
$string['debug_reset_timedata']        = 'Reset My Time Tracking Data';
$string['debug_seed_data']             = 'Seed Demo Data';
$string['debug_validate_caps']         = 'Validate Capability Setup';

// Risk levels
$string['risk_green']                  = 'On Track';
$string['risk_yellow']                 = 'Needs Attention';
$string['risk_red']                    = 'At Risk';

// Cache Definitions
$string['cachedef_analytics_kpis']     = 'Analytics KPIs Cache';
$string['cachedef_dept_stats']         = 'Department Statistics Cache';

// Privacy API Metadata
$string['privacy:metadata:userid'] = 'The ID of the user.';
$string['privacy:metadata:courseid'] = 'The ID of the course.';
$string['privacy:metadata:timespent'] = 'The amount of time spent in seconds.';
$string['privacy:metadata:lastping'] = 'The timestamp of the last activity ping.';
$string['privacy:metadata:timespent_summary'] = 'Stores the total active time a user has spent in courses and on the platform.';
$string['privacy:metadata:status'] = 'The current compliance status of the user for a course.';
$string['privacy:metadata:completed_date'] = 'The date the mandatory course was completed.';
$string['privacy:metadata:compliance_summary'] = 'Stores the mandatory training assignments and deadlines for users.';