<?php
namespace local_advancedanalytics;

defined('MOODLE_INTERNAL') || die();

class ui_helper {
    /**
     * Generates the role-aware tab navigation for the plugin.
     */
    public static function render_tabs(string $active_tab): string {
        $context = \context_system::instance();

        $is_admin   = has_capability('local/advancedanalytics:viewall', $context) || is_siteadmin();
        $is_manager = has_capability('local/advancedanalytics:viewdepartment', $context);

        $tabs = [];

        if ($is_admin) {
            $tabs = [
                'executive'  => ['text' => get_string('page_executive', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/executive.php'],
                'department' => ['text' => get_string('page_department', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/department.php'],
                'automation' => ['text' => 'Automation', 'url' => '/local/advancedanalytics/pages/automation.php'],
                'compliance' => ['text' => get_string('page_compliance', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/compliance.php'],
                'quiz'       => ['text' => get_string('page_quiz', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/quiz.php'],
                'timespent'  => ['text' => get_string('page_timespent', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/timespent.php'],
                // Debug Room is now permanently forced ON for admins
                'debug'      => ['text' => 'Debug Room', 'url' => '/local/advancedanalytics/pages/debug.php']
            ];
        } elseif ($is_manager) {
            $tabs = [
                'department' => ['text' => get_string('page_department', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/department.php'],
                'compliance' => ['text' => get_string('page_compliance', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/compliance.php'],
                'quiz'       => ['text' => get_string('page_quiz', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/quiz.php'],
                'timespent'  => ['text' => get_string('page_timespent', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/timespent.php']
            ];
        } else {
            $tabs = [
                'learner'    => ['text' => get_string('page_learner', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/learner.php'],
                'compliance' => ['text' => get_string('page_compliance', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/compliance.php'],
                'timespent'  => ['text' => get_string('page_timespent', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/timespent.php']
            ];
        }

        $html = \html_writer::start_tag('ul', ['class' => 'nav nav-tabs mb-4']);
        foreach ($tabs as $id => $tab) {
            $active = ($id === $active_tab) ? 'active font-weight-bold' : '';
            $url = new \moodle_url($tab['url']);
            $html .= \html_writer::start_tag('li', ['class' => 'nav-item']);
            $html .= \html_writer::link($url, $tab['text'], ['class' => "nav-link $active"]);
            $html .= \html_writer::end_tag('li');
        }
        $html .= \html_writer::end_tag('ul');

        return $html;
    }

    /**
     * HELPER: Converts raw seconds into human-readable strings (e.g., "2d 4h 15m")
     */
    public static function format_time_readable(int $seconds): string {
        if ($seconds <= 0) return '0s';
        if ($seconds < 60) return $seconds . 's';
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;
        $parts = [];
        if ($h > 0) $parts[] = $h . 'h';
        if ($m > 0) $parts[] = $m . 'm';
        if ($s > 0 && $h === 0) $parts[] = $s . 's';
        return implode(' ', $parts);
    }
}