<?php

return [
    'manager_interval_seconds' => 5,
    'backoff_seconds' => [5, 15, 30, 60, 120],
    'temporary_client_access' => [
        'enabled' => false,
        'reason' => 'No approved management interface and source-restricting firewall helper is configured. Use Produce Command for Workbench, pgAdmin, DBeaver, or SSH client access.',
    ],
];
