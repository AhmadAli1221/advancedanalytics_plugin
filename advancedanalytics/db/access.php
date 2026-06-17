<?php
defined('MOODLE_INTERNAL') || die();

$capabilities = [
    'local/advancedanalytics:viewall' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => [
            'manager' => CAP_ALLOW,
            'editingteacher' => CAP_PREVENT,
            'student' => CAP_PREVENT,
        ]
    ],

    'local/advancedanalytics:viewdepartment' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => [
            'editingteacher' => CAP_ALLOW,
            'student' => CAP_PREVENT,
        ]
    ],

    'local/advancedanalytics:viewown' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => [
            'student' => CAP_ALLOW,
            'user' => CAP_ALLOW,
            'authenticateduser' => CAP_ALLOW, // Ensures all logged-in learners get personal access
        ]
    ],
];