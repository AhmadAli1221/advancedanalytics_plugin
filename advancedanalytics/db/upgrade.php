<?php
defined('MOODLE_INTERNAL') || die();

function xmldb_local_advancedanalytics_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    // Set this to your current $plugin->version in version.php
    if ($oldversion < 2026061102) { 
        
        // Table: local_adv_summary_cache
        $table = new xmldb_table('local_adv_summary_cache');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('completion_pct', XMLDB_TYPE_NUMBER, '5, 2', null, null, null, '0.00');
        $table->add_field('avg_score', XMLDB_TYPE_NUMBER, '5, 2', null, null, null, '0.00');
        $table->add_field('total_time_seconds', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('quiz_attempts', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('quiz_avg_score', XMLDB_TYPE_NUMBER, '5, 2', null, null, null, '0.00');
        $table->add_field('last_updated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('userid_courseid', XMLDB_INDEX_UNIQUE, ['userid', 'courseid']);
        if (!$dbman->table_exists($table)) { $dbman->create_table($table); }

        // Table: local_adv_dept_stats
        $table = new xmldb_table('local_adv_dept_stats');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('department', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timeframe_days', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('total_users', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('active_users', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('avg_completion', XMLDB_TYPE_NUMBER, '5, 2', null, null, null, '0.00');
        $table->add_field('avg_score', XMLDB_TYPE_NUMBER, '5, 2', null, null, null, '0.00');
        $table->add_field('compliance_rate', XMLDB_TYPE_NUMBER, '5, 2', null, null, null, '0.00');
        $table->add_field('last_updated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('dept_timeframe', XMLDB_INDEX_UNIQUE, ['department', 'timeframe_days']);
        if (!$dbman->table_exists($table)) { $dbman->create_table($table); }

        // Table: local_adv_compliance
        $table = new xmldb_table('local_adv_compliance');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('required_by_date', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('completed_date', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('status', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, 'pending');
        $table->add_field('certification_expiry_date', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('last_checked', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('userid_courseid', XMLDB_INDEX_UNIQUE, ['userid', 'courseid']);
        if (!$dbman->table_exists($table)) { $dbman->create_table($table); }

        // Table: local_adv_mandatory_courses
        $table = new xmldb_table('local_adv_mandatory_courses');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('recertification_period_days', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('grace_period_days', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '7');
        $table->add_field('created_by', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('courseid', XMLDB_INDEX_UNIQUE, ['courseid']);
        if (!$dbman->table_exists($table)) { $dbman->create_table($table); }

        // Table: local_adv_insights
        $table = new xmldb_table('local_adv_insights');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('insight_type', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
        $table->add_field('insight_data', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('severity', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'info');
        $table->add_field('generated_at', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('dismissed_at', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('dismissed_by', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('userid_type', XMLDB_INDEX_NOTUNIQUE, ['userid', 'insight_type']);
        if (!$dbman->table_exists($table)) { $dbman->create_table($table); }

        upgrade_plugin_savepoint(true, 2026061102, 'local', 'advancedanalytics');
    }



    // NEW PHASE 3 AUTOMATION UPGRADE BLOCK
    if ($oldversion < 2026061700) {
        
        // 1. Create Schedules Table
        $table1 = new xmldb_table('local_adv_schedules');
        $table1->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table1->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table1->add_field('creatorid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table1->add_field('report_type', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
        $table1->add_field('audience', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
        $table1->add_field('department', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table1->add_field('frequency', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
        $table1->add_field('lastrun', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table1->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table1->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        
        if (!$dbman->table_exists($table1)) {
            $dbman->create_table($table1);
        }

        // 2. Create Email Logs Table
        $table2 = new xmldb_table('local_adv_email_logs');
        $table2->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table2->add_field('scheduleid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table2->add_field('recipientid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table2->add_field('subject', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table2->add_field('status', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
        $table2->add_field('errormessage', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table2->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table2->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

        if (!$dbman->table_exists($table2)) {
            $dbman->create_table($table2);
        }

        // Save upgrade point
        upgrade_plugin_savepoint(true, 2026061700, 'local', 'advancedanalytics');
    }



    return true;
}