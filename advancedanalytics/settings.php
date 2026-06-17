<?php
defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_advancedanalytics', get_string('pluginname', 'local_advancedanalytics'));
    $ADMIN->add('localplugins', $settings);

    // 1. Role Setup Guide (Yellow Alert Card)
    // Replace the old $setup_html and admin_setting_heading with this cleaner approach:
    $settings->add(new admin_setting_heading('local_advancedanalytics/rolesetup', 'Role Setup Guide', ''));

    $settings->add(new admin_setting_description(
        'local_advancedanalytics/rolesetup_desc',
        '',
        'Before this plugin is usable, you must configure roles. Create an "Analytics Executive" role (Base: Manager) and assign local/advancedanalytics:viewall, viewdepartment, and viewown. Create a "Department Analytics Manager" role (Base: Teacher) and assign viewdepartment and viewown. Assign these at the System context.'
    ));

    // 2. Tracking Settings
    $settings->add(new admin_setting_heading('local_advancedanalytics/trackingsettings', 'Tracking Settings', ''));
    $settings->add(new admin_setting_configtext('local_advancedanalytics/analytics_ping_interval', get_string('settings_ping_interval', 'local_advancedanalytics'), get_string('settings_ping_interval_desc', 'local_advancedanalytics'), 10, PARAM_INT));
    $settings->add(new admin_setting_configtext('local_advancedanalytics/analytics_max_idle', get_string('settings_max_idle', 'local_advancedanalytics'), get_string('settings_max_idle_desc', 'local_advancedanalytics'), 300, PARAM_INT));
    $settings->add(new admin_setting_configtext('local_advancedanalytics/analytics_data_retention_days', get_string('settings_data_retention', 'local_advancedanalytics'), '', 365, PARAM_INT));

    // 3. Compliance Settings
    $settings->add(new admin_setting_heading('local_advancedanalytics/compliancesettings', 'Compliance Settings', ''));
    $settings->add(new admin_setting_configtext('local_advancedanalytics/analytics_compliance_grace_days', 'Compliance Grace Days', 'Global grace period (default 7)', 7, PARAM_INT));
    $settings->add(new admin_setting_configtext('local_advancedanalytics/analytics_compliance_expiry_warning_days', 'Expiry Warning Days', 'Alert N days before cert expiry (default 30)', 30, PARAM_INT));

    // 4. Debug Settings
    $settings->add(new admin_setting_heading('local_advancedanalytics/debugsettings', 'Debug Settings', ''));
    $settings->add(new admin_setting_configcheckbox('local_advancedanalytics/analytics_debug_mode', get_string('settings_debug_mode', 'local_advancedanalytics'), get_string('settings_debug_mode_desc', 'local_advancedanalytics'), 0));
    $settings->add(new admin_setting_configcheckbox('local_advancedanalytics/analytics_live_queries', get_string('settings_live_queries', 'local_advancedanalytics'), get_string('settings_live_queries_desc', 'local_advancedanalytics'), 0));
}