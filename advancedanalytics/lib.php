<?php
defined('MOODLE_INTERNAL') || die();

/**
 * Injects the plugin into the global navigation tree for all authorized roles.
 */
function local_advancedanalytics_extend_navigation(global_navigation $navigation) {
    global $USER;
    
    if (!isloggedin() || isguestuser()) {
        return;
    }

    $context = context_system::instance();
    
    $can_view = (
        is_siteadmin() ||
        has_capability('local/advancedanalytics:viewall', $context) ||
        has_capability('local/advancedanalytics:viewdepartment', $context) ||
        has_capability('local/advancedanalytics:viewown', $context)
    );

    if ($can_view) {
        $navigation->add(
            get_string('pluginname', 'local_advancedanalytics'),
            new moodle_url('/local/advancedanalytics/index.php'),
            navigation_node::TYPE_CUSTOM,
            null,
            'local_advancedanalytics_nav',
            new pix_icon('i/report', '')
        );
    }
}
// Legacy before_footer function removed from here!