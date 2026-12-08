<?php
declare(strict_types=1);

/**
 * Configuration locale de l'application ConnectCom.
 * Adapter les identifiants MySQL ou les origines autorisées si besoin.
 */
return [
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => getenv('DB_PORT') ?: '3306',
        'name' => getenv('DB_NAME') ?: 'connectcom',
        'user' => getenv('DB_USER') ?: 'root',
        'pass' => getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
    ],
    'cors' => [
        'allowed_origins' => [
            'http://localhost',
            'http://localhost:80',
            'http://localhost:8000',
            'http://localhost:3000',
            'http://localhost:5173',
            'http://127.0.0.1',
            'http://127.0.0.1:8000',
            'http://127.0.0.1:5500',
        ],
    ],
    'session_idle_timeout' => 7200, // 2 heures d'inactivité
    'storage_path' => __DIR__ . '/../storage/uploads',
];
