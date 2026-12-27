<?php

return [
    'dashboard' => [
        'path' => '/anslet/dashboard',
    ],

    'roles' => [
        'driver' => 'custom', // custom or spatie

        // Reserve additional Spatie role names against changes and assignments.
        'protected_spatie_roles' => [],
    ],

    'knowledge_base' => [
        // Relative to the host repository. Use '/blah' to read that folder directly.
        'path' => '/docs/knowledgebase/{slug}',

        // Optional paths keyed by section slug, e.g. ['billing' => '/help/invoices'].
        'section_paths' => [],

        'scout' => [
            // Set null to follow the driver in the host's config/scout.php.
            'driver' => env('ANSLET_SCOUT_DRIVER', env('SCOUT_DRIVER', 'database')),

            // Article settings for Scout's sync-index-settings command. The host can
            // override these in config/scout.php. Scout reads its own credentials.
            'index_settings' => [
                'algolia' => [
                    'searchableAttributes' => ['title', 'path', 'body'],
                    'attributesForFaceting' => ['filterOnly(section_id)'],
                ],
                'meilisearch' => [
                    'searchableAttributes' => ['title', 'path', 'body'],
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
