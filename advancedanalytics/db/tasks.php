<?php
defined('MOODLE_INTERNAL') || die();

$tasks = [
    [
        'classname' => 'local_advancedanalytics\task\aggregate_analytics',
        'blocking' => 0,
        'minute' => '0',
        'hour' => '2', // Runs at 2:00 AM daily
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
];