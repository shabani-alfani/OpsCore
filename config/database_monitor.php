<?php

return [
    'ssh_binary' => env('OPSCORE_SSH_BINARY', '/usr/bin/ssh'),
    'ssh_keyscan_binary' => env('OPSCORE_SSH_KEYSCAN_BINARY', '/usr/bin/ssh-keyscan'),
    'ssh_keygen_binary' => env('OPSCORE_SSH_KEYGEN_BINARY', '/usr/bin/ssh-keygen'),
    'tunnel_manager_interval_seconds' => (int) env('OPSCORE_TUNNEL_MANAGER_INTERVAL', 5),
    'tunnel_backoff_seconds' => [5, 15, 30, 60],
];
