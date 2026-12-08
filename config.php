<?php
declare(strict_types=1);

return [
    'database_url' => getenv('DATABASE_URL') ?: '',
    'db_host' => getenv('ASSET_DB_HOST') ?: '127.0.0.1',
    'db_port' => getenv('ASSET_DB_PORT') ?: '3306',
    'db_name' => getenv('ASSET_DB_NAME') ?: 'asset_tracking',
    'db_user' => getenv('ASSET_DB_USER') ?: 'root',
    'db_password' => getenv('ASSET_DB_PASSWORD') ?: '',
    'app_url' => getenv('ASSET_APP_URL') ?: '',
    'query_encryption_key' => getenv('ASSET_QUERY_ENCRYPTION_KEY') ?: '1101b5e2d86b31d9f23cd413f4a764f75e6f72f69cb9dd49f9b9e586793140a7',
];
