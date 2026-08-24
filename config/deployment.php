<?php

return [
    'allowed_roots' => array_values(array_filter(array_map('trim', explode(',', env('DEPLOYMENT_ALLOWED_ROOTS', '/var/www,/srv/apps'))))),
    'queue' => env('DEPLOYMENT_QUEUE', 'deployments'),
    'git_binary' => env('DEPLOYMENT_GIT_BINARY', '/usr/bin/git'),
    'php_binary' => env('DEPLOYMENT_PHP_BINARY', PHP_BINARY),
    'composer_binary' => env('DEPLOYMENT_COMPOSER_BINARY', '/usr/local/bin/composer'),
    'npm_binary' => env('DEPLOYMENT_NPM_BINARY', '/usr/local/bin/npm'),
    'pm2_binary' => env('DEPLOYMENT_PM2_BINARY', '/usr/local/bin/pm2'),
    'lock_seconds' => 3600,
    'max_log_bytes' => 200000,
];
