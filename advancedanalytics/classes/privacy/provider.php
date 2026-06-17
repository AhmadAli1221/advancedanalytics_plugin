<?php
namespace local_advancedanalytics\privacy;

defined('MOODLE_INTERNAL') || die();

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\writer;

class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\plugin\provider {

    /**
     * Declares what data this plugin stores.
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_adv_time_spent', [
            'userid' => 'privacy:metadata:userid',
            'courseid' => 'privacy:metadata:courseid',
            'timespent' => 'privacy:metadata:timespent',
            'lastping' => 'privacy:metadata:lastping',
        ], 'privacy:metadata:timespent_summary');

        $collection->add_database_table('local_adv_compliance', [
            'userid' => 'privacy:metadata:userid',
            'courseid' => 'privacy:metadata:courseid',
            'status' => 'privacy:metadata:status',
            'completed_date' => 'privacy:metadata:completed_date',
        ], 'privacy:metadata:compliance_summary');

        return $collection;
    }

    /**
     * Gets the context for the user (always the User Context for this plugin).
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $sql = "SELECT c.id
                  FROM {context} c
                 WHERE c.contextlevel = :contextlevel
                   AND c.instanceid = :userid";
        $contextlist->add_from_sql($sql, ['contextlevel' => CONTEXT_USER, 'userid' => $userid]);
        return $contextlist;
    }

    /**
     * Exports all time-tracking and compliance data for a specific user.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        if (empty($contextlist->count())) {
            return;
        }
        $userid = $contextlist->get_user()->id;
        $context = \context_user::instance($userid);

        // Export Time Spent Data
        $time_records = $DB->get_records('local_adv_time_spent', ['userid' => $userid]);
        if (!empty($time_records)) {
            $data = [];
            foreach ($time_records as $rec) {
                $data[] = (object)[
                    'courseid' => $rec->courseid,
                    'timespent_seconds' => $rec->timespent,
                    'lastping' => transform::datetime($rec->lastping),
                ];
            }
            writer::with_context($context)->export_data(
                [get_string('pluginname', 'local_advancedanalytics'), 'Time Spent Tracker'], 
                (object)['records' => $data]
            );
        }

        // Export Compliance Data
        $comp_records = $DB->get_records('local_adv_compliance', ['userid' => $userid]);
        if (!empty($comp_records)) {
            $data = [];
            foreach ($comp_records as $rec) {
                $data[] = (object)[
                    'courseid' => $rec->courseid,
                    'status' => $rec->status,
                    'completed_date' => $rec->completed_date ? transform::datetime($rec->completed_date) : null,
                    'required_by_date' => $rec->required_by_date ? transform::datetime($rec->required_by_date) : null,
                ];
            }
            writer::with_context($context)->export_data(
                [get_string('pluginname', 'local_advancedanalytics'), 'Mandatory Compliance'], 
                (object)['records' => $data]
            );
        }
    }

    /**
     * Deletes all data for all users in a specific context.
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context->contextlevel == CONTEXT_USER) {
            $userid = $context->instanceid;
            $DB->delete_records('local_adv_time_spent', ['userid' => $userid]);
            $DB->delete_records('local_adv_compliance', ['userid' => $userid]);
            $DB->delete_records('local_adv_summary_cache', ['userid' => $userid]);
            $DB->delete_records('local_adv_insights', ['userid' => $userid]);
        }
    }

    /**
     * Deletes all data for a specific user.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        if (empty($contextlist->count())) {
            return;
        }
        $userid = $contextlist->get_user()->id;
        $DB->delete_records('local_adv_time_spent', ['userid' => $userid]);
        $DB->delete_records('local_adv_compliance', ['userid' => $userid]);
        $DB->delete_records('local_adv_summary_cache', ['userid' => $userid]);
        $DB->delete_records('local_adv_insights', ['userid' => $userid]);
    }
}