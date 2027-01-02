<?php

return [
    // Support root and default URL prefix for sections without a custom prefix.
    'base_url' => '/anslet',

    'desktop' => [
        'enabled' => env('ANSLET_DESKTOP_ENABLED', false),
        // Map a host's session version key to the matching attribute on its user.
        'session_versions' => [],
        // Optional controller action serving the signed-in user's private host avatar.
        'avatar_action' => null,
    ],

    'dashboard' => [
        'path' => '/anslet/dashboard',
    ],

    // Blade components for Documentation, Knowledge base and FAQ reader pages.
    // Use the component name without "x-". The component receives $title and $slot.
    'layouts' => [
        // 'website' => ['name' => 'Main website', 'component' => 'layouts.website'],
        // 'application' => ['name' => 'Application', 'component' => 'layouts.app'],
    ],

    // Allow agents to request per-section access through OAuth.
    'mcp' => [
        'enabled' => env('ANSLET_MCP_ENABLED', false),
    ],

    // Section admins must also opt in. Only the HTTP receiver needs a webhook secret.
    'ticket_email' => [
        'enabled' => env('ANSLET_TICKET_EMAIL_ENABLED', false),
        'mailer' => env('ANSLET_TICKET_EMAIL_MAILER'),
        'from' => env('ANSLET_TICKET_EMAIL_FROM'),
        'reply_to' => env('ANSLET_TICKET_EMAIL_REPLY_TO'),
        'webhook_secret' => env('ANSLET_TICKET_EMAIL_WEBHOOK_SECRET'),
    ],

    // Use the host's default Laravel broadcast connection for channels and direct messages.
    'realtime' => [
        'enabled' => env('ANSLET_REALTIME_ENABLED', false),
        'typing' => env('ANSLET_REALTIME_TYPING', true),
        'presence' => env('ANSLET_REALTIME_PRESENCE', false),
    ],

    // Host application paths or absolute URLs for the account menu.
    'header' => [
        'profile_url' => '/profile',
        'back_url' => '/',
    ],

    'profile' => [
        // Use 'host' to keep the site's own profile fields and editor at header.profile_url.
        'driver' => 'anslet',

        // When false, users can dismiss the forum and channel setup prompt.
        'required' => true,

        // Fields on the authenticated user. Dot notation can follow a relationship.
        'host' => [
            'display_name' => 'name',
            'handle' => 'handle',
            'avatar' => null, // Auto-detect the user's avatar URL.
        ],

        // Private Laravel disk for avatars uploaded through the Anslet editor.
        'avatar_disk' => 'local',
    ],

    'roles' => [
        'driver' => 'custom', // custom or spatie

        // Reserve additional Spatie role names against changes and assignments.
        'protected_spatie_roles' => [],
    ],

    'authors' => [
        // Null follows the active guard's user table and primary key.
        'users_table' => null,
        'id_column' => null,
        'email_column' => 'email',

        // Use a column on the users table or a related field such as profiles.display_name.
        'name_column' => 'name',
        'name_user_column' => 'user_id',

        // Null uses the user model's avatar URL. A separate table joins by avatar_user_column.
        'avatar_table' => null,
        'avatar_column' => null,
        'avatar_user_column' => 'user_id',

        // Set a disk for private image paths instead of URLs.
        'avatar_disk' => null,
        'avatar_directory' => 'avatars',
    ],

    'knowledge-base' => [
        'storage' => [
            'driver' => env('ANSLET_KNOWLEDGE_BASE_DRIVER', 'database'), // database or disk
            'disk' => env('ANSLET_KNOWLEDGE_BASE_DISK', 'local'), // Private disk in config/filesystems.php
        ],

        'scout' => [
            // Disk storage only. Set null to follow the host's Scout driver.
            // Database storage always uses Scout's database engine.
            'driver' => env('ANSLET_SCOUT_DRIVER', env('SCOUT_DRIVER', 'database')),

            // Article settings for Scout's sync-index-settings command. The host can
            // override these in config/scout.php. Scout reads its own credentials.
            'index_settings' => [
                'algolia' => [
                    'searchableAttributes' => ['title', 'path', 'body', 'category', 'tags', 'intro'],
                    'attributesForFaceting' => ['filterOnly(section_id)'],
                ],
                'meilisearch' => [
                    'searchableAttributes' => ['title', 'path', 'body', 'category', 'tags', 'intro'],
                    'filterableAttributes' => ['section_id'],
                ],
            ],
        ],
    ],

    // A matching email or Spatie role grants access. Both lists default to no access.
    // Defining the anslet.admin gate overrides the admins settings.
    'admins' => [
        'emails' => [],

        // Spatie role on the host's auth guard, independent of roles.driver.
        // Set role_id instead of role to keep access across name changes.
        'role' => null,
        'role_id' => null,
    ],

    // Only admins can manage roles. The anslet.manage-roles gate overrides this rule.
    // Anslet protects the configured Spatie role from edits and membership changes.
    'role_managers' => [
        'emails' => [],
        'role' => null,
        'role_id' => null,
    ],
];
