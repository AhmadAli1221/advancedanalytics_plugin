<?php
namespace local_advancedanalytics;

defined('MOODLE_INTERNAL') || die();

class hooks {
    
    /**
     * Hook listener for before_footer_html_generation
     * Auto-injects the time tracking AMD module onto every valid course page.
     *
     * @param \core\hook\output\before_footer_html_generation $hook
     */
    public static function before_footer(\core\hook\output\before_footer_html_generation $hook): void {
        global $PAGE, $COURSE;
        
        // Track everywhere as long as the user is logged in
        if (isloggedin() && !isguestuser()) {
            // If they aren't in a specific course, fallback to 0 (Site-wide context)
            $track_id = (!empty($COURSE->id) && $COURSE->id > 1) ? $COURSE->id : 0;
            
            $PAGE->requires->js_call_amd(
                'local_advancedanalytics/timespent',
                'init',
                [$track_id]
            );
        }
    }
}