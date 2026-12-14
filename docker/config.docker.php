<?php
/**
 * Local Docker test configuration (mounted over /var/www/html/config.php in docker-compose).
 */
return [
    'db' => [
        'host'     => 'db',
        'port'     => 3306,
        'database' => 'ssp_up',
        'username' => 'ssp_up',
        'password' => 'ssp_up_local_pass',
        'charset'  => 'utf8mb4',
    ],
    'auth' => [
        'cookie_secret' => 'local_docker_test_secret_64_chars_0123456789abcdef0123456789abcd',
        'cookie_name'   => 'ssp_up_auth',
        'cookie_ttl'    => 60 * 60 * 24 * 7,
        'cookie_secure' => 'auto',
    ],
    'enable_projection' => true,
];
