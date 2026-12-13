<?php
declare(strict_types=1);

return [
    'dsn' => getenv('IMS_DB_DSN') ?: 'mysql:host=127.0.0.1;dbname=stockroom_ims;charset=utf8mb4',
    'db_user' => getenv('IMS_DB_USER') ?: 'root',
    'db_password' => getenv('IMS_DB_PASSWORD') ?: '',
    'session_name' => 'stockroom_ims',
    'session_timeout' => 1800,
    'base_path' => rtrim((string)(getenv('IMS_BASE_PATH') ?: ''), '/'),
    'app_key' => getenv('IMS_APP_KEY') ?: '',
];
