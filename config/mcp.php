<?php

// laravel/mcp: the assistant connection (Settings → Assistants). Off unless MCP_ENABLED is set.
return [
    'enabled' => (bool) env('MCP_ENABLED', false),

    // Where an assistant may send someone back to after they approve it. Anyone can register a
    // client, so this list is what stops a look-alike consent page sending a code elsewhere.
    // Localhost is for desktop clients. Each entry is a prefix: Claude's is narrowed to its
    // callback's folder. shortcut: ChatGPT's callback sits at the root of chatgpt.com
    // (/connector_platform_oauth_redirect or /connector/oauth/{id}), and laravel/mcp adds a
    // slash to every entry, so it can't be pinned narrower without our own check.
    'redirect_domains' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) (env('MCP_REDIRECT_DOMAINS') ?: 'https://claude.ai/api/mcp/,https://claude.com/api/mcp/,https://chatgpt.com/,http://localhost')),
    ))),

    'custom_schemes' => [],

    'authorization_server' => null,
];
