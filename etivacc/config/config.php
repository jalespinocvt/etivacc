<?php
// Central configuration. Change credentials to match your local MySQL setup.
return [
    'app_name' => 'EtiVacc',
    'base_url' => '/etivacc/public', // Change if your folder or virtual host differs.
    'timezone' => 'Asia/Manila',
    'session_timeout' => 900, // 15 minutes of inactivity
    'max_login_attempts' => 5,
    'lockout_minutes' => 15,
    'db' => [
        'host' => '127.0.0.1',
        'name' => 'etivacc',
        'user' => 'root',
        'pass' => '',
        'charset' => 'utf8mb4',
    ],
];
