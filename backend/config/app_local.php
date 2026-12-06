<?php
return [
    'debug' => filter_var(getenv('DEBUG') ?: 'false', FILTER_VALIDATE_BOOLEAN),
    'Security' => [
        'salt' => getenv('SECURITY_SALT') ?: '',
    ],
    'Datasources' => [
        'default' => [
            'host' => getenv('DB_HOST') ?: 'db',
            'username' => getenv('DB_USER') ?: 'cake_user',
            'password' => getenv('DB_PASS') ?: 'secret',
            'database' => getenv('DB_NAME') ?: 'meal_order_db',
        ],
    ],
];
