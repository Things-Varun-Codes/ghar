<?php

// laravel/mcp: the assistant connection (Settings → Assistants). Off unless MCP_ENABLED is set.
return [
    'enabled' => (bool) env('MCP_ENABLED', false),

    // Where an assistant may send someone back to after they approve it. Anyone can register a
    // client, so this list is what stops a look-alike consent page sending a code elsewhere.
    // Localhost is for desktop clients.
    'redirect_domains' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) (env('MCP_REDIRECT_DOMAINS') ?: 'https://claude.ai,https://claude.com,https://chatgpt.com,http://localhost')),
    ))),

    'custom_schemes' => [],

    'authorization_server' => null,
];
