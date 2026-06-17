<?php
defined('MOODLE_INTERNAL') || die();

$definitions = [
    'analytics_kpis' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'ttl' => 3600, // 1 hour
    ],
    'dept_stats' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'ttl' => 1800, // 30 mins (slightly faster refresh for managers)
    ],
];