<?php

return [
    'default' => env('DB_CONNECTION', 'sqlite'),

    'connections' => [
        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DB_URL'),
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
            // Веб-сервер мен worker бір уақытта жазғанда "database is locked" болмас үшін.
            'busy_timeout' => 15000,
            'journal_mode' => 'wal',
            'synchronous' => 'normal',
            'transaction_mode' => 'DEFERRED',
        ],
    ],

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],
];
