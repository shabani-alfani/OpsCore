<?php

return [
    'queue' => env('FILE_MANAGER_QUEUE', 'file-manager'),
    'max_active_transfers' => (int) env('FILE_MANAGER_MAX_ACTIVE_TRANSFERS', 3),
    'max_active_transfers_per_server' => (int) env('FILE_MANAGER_MAX_TRANSFERS_PER_SERVER', 2),
    'max_directory_entries' => (int) env('FILE_MANAGER_MAX_DIRECTORY_ENTRIES', 10000),
    'max_preview_bytes' => (int) env('FILE_MANAGER_MAX_PREVIEW_BYTES', 262144),
    'chunk_bytes' => (int) env('FILE_MANAGER_CHUNK_BYTES', 8388608),
    'max_staging_bytes' => (int) env('FILE_MANAGER_MAX_STAGING_BYTES', 107374182400),
    'staging_path' => storage_path('app/private/file-manager/staging'),
    'upload_path' => storage_path('app/private/file-manager/uploads'),
    'trash_directory' => '.opscore-trash',
    'retry_seconds' => [30, 120, 300],
    'ssh_binary' => env('FILE_MANAGER_SSH_BINARY', '/usr/bin/ssh'),
    'sftp_binary' => env('FILE_MANAGER_SFTP_BINARY', '/usr/bin/sftp'),
    'ssh_keyscan_binary' => env('FILE_MANAGER_SSH_KEYSCAN_BINARY', '/usr/bin/ssh-keyscan'),
    'connection_timeout_seconds' => (int) env('FILE_MANAGER_CONNECTION_TIMEOUT', 15),
    'operation_timeout_seconds' => (int) env('FILE_MANAGER_OPERATION_TIMEOUT', 300),
    'sensitive_patterns' => ['.env', 'id_rsa', 'id_dsa', 'id_ecdsa', 'id_ed25519', '*.key', '*.pem', 'credentials*'],
];
