<?php

declare(strict_types=1);

return [
    'base_url' => env('REDMINE_BASE_URL', ''),
    'api_key' => env('REDMINE_API_KEY', ''),
    'username' => env('REDMINE_USERNAME', ''),
    'password' => env('REDMINE_PASSWORD', ''),
    'default_user_id' => env('REDMINE_DEFAULT_USER_ID'),

    /*
     * Deployment-specific guidance appended to the MCP server's instructions
     * (e.g. ticket templates or team conventions). Kept in .env so local rules
     * never need to be committed.
     */
    'extra_instructions' => env('REDMINE_MCP_EXTRA_INSTRUCTIONS', ''),

    /*
     * Optional database log of every request this server sends to Redmine.
     * Off by default. Point "connection" at a shared database (and give each
     * server its own "instance" name) to collect logs from several servers.
     */
    'request_log' => [
        'enabled' => (bool) env('REDMINE_REQUEST_LOG_ENABLED', false),
        'connection' => env('REDMINE_REQUEST_LOG_CONNECTION', 'redmine_request_log'),
        'instance' => env('REDMINE_REQUEST_LOG_INSTANCE') ?: gethostname(),
        'retention_days' => (int) env('REDMINE_REQUEST_LOG_RETENTION_DAYS', 90),
    ],
];
