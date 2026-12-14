<?php
/**
 * SSP_UP PHP Backend Configuration (Template)
 * Copy this file to config.php and fill in your MariaDB credentials & cookie secret.
 * NEVER commit config.php with production secrets to version control.
 */
return [
    'db' => [
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'database' => 'ssp_up',
        'username' => 'ssp_up',
        'password' => 'CHANGE_ME_DB_PASSWORD',
        'charset'  => 'utf8mb4',
    ],
    'auth' => [
        // Generate a random 64-char hex secret, e.g.:
        // PowerShell: -join ((1..32) | % { '{0:x2}' -f (Get-Random -Max 256) })
        'cookie_secret' => 'CHANGE_ME_TO_A_RANDOM_64_HEX_CHARACTER_SECRET_BEFORE_DEPLOY',
        'cookie_name'   => 'ssp_up_auth',
        'cookie_ttl'    => 60 * 60 * 24 * 7, // 7 days
        // Set true when served over HTTPS (recommended in production); 'auto' detects HTTPS automatically.
        'cookie_secure' => 'auto',
    ],
    // Rebuild the 18 normalized relational tables after every AppDoc write (for SQL reports).
    // Set false if you only use the web UI and want faster writes.
    'enable_projection' => true,
];
